<?php

namespace App\Services;

use setasign\Fpdi\Fpdi;
use Illuminate\Support\Facades\Log;
use Carbon\Carbon;
use chillerlan\QRCode\Common\EccLevel;
use chillerlan\QRCode\Output\QRGdImagePNG;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use RuntimeException;

class WatermarkPdfInternal extends Fpdi
{
    protected $extgstates = [];
    protected $angle = 0;

    public function SetAlpha($alpha, $bm = 'Normal')
    {
        $gs = $this->AddExtGState(['ca' => $alpha, 'CA' => $alpha, 'BM' => '/' . $bm]);
        $this->SetExtGState($gs);
    }

    public function AddExtGState($parms)
    {
        $n = count($this->extgstates) + 1;
        $this->extgstates[$n]['parms'] = $parms;
        return $n;
    }

    public function SetExtGState($gs)
    {
        $this->_out(sprintf('/GS%d gs', $gs));
    }

    public function _enddoc()
    {
        if (!empty($this->extgstates) && $this->PDFVersion < '1.4') {
            $this->PDFVersion = '1.4';
        }
        parent::_enddoc();
    }

    protected function _putresources()
    {
        $this->_putextgstates();
        parent::_putresources();
    }

    protected function _putextgstates()
    {
        for ($i = 1; $i <= count($this->extgstates); $i++) {
            $this->_newobj();
            $this->extgstates[$i]['n'] = $this->n;
            $this->_put('<</Type /ExtGState');
            $parms = $this->extgstates[$i]['parms'];
            $this->_put(sprintf('/ca %.3F', $parms['ca']));
            $this->_put(sprintf('/CA %.3F', $parms['CA']));
            $this->_put(sprintf('/BM %s', $parms['BM']));
            $this->_put('>>');
            $this->_put('endobj');
        }
    }

    protected function _putresourcedict()
    {
        parent::_putresourcedict();
        if (!empty($this->extgstates)) {
            $this->_put('/ExtGState <<');
            foreach ($this->extgstates as $k => $extgstate) {
                $this->_put('/GS' . $k . ' ' . $extgstate['n'] . ' 0 R');
            }
            $this->_put('>>');
        }
    }

    public function Rotate($angle, $x = -1, $y = -1)
    {
        if ($x == -1) $x = $this->x;
        if ($y == -1) $y = $this->y;
        if ($this->angle != 0) $this->_out('Q');
        $this->angle = $angle;
        if ($angle != 0) {
            $angle *= M_PI / 180;
            $c = cos($angle);
            $s = sin($angle);
            $cx = $x * $this->k;
            $cy = ($this->h - $y) * $this->k;
            $this->_out(sprintf('q %.5F %.5F %.5F %.5F %.2F %.2F cm 1 0 0 1 %.2F %.2F cm', $c, $s, -$s, $c, $cx, $cy, -$cx, -$cy));
        }
    }

    public function _endpage()
    {
        if ($this->angle != 0) {
            $this->angle = 0;
            $this->_out('Q');
        }
        parent::_endpage();
    }
}

class WatermarkService
{
    /**
     * Terapkan cap air dinamis semi-transparan pada berkas PDF
     * Berisi: nama akun pengakses, alamat IP, dan waktu unduh.
     *
     * @param string $filePath Path lengkap berkas asli di server
     * @param string $username Nama akun pengakses (misal: staf_persuratan)
     * @param string $ipAddress Alamat IP pengunduh
     * @param Carbon|null $timestamp Waktu unduh
     * @return string Konten biner PDF yang telah diberi watermark
     */
    public function applyDynamicWatermark(string $filePath, string $username, string $ipAddress, ?Carbon $timestamp = null): string
    {
        $timeStr = ($timestamp ?? Carbon::now())->format('d/m/Y H:i:s') . ' WIB';

        try {
            $pdf = new WatermarkPdfInternal();
            $pageCount = $pdf->setSourceFile($filePath);

            for ($pageNo = 1; $pageNo <= $pageCount; $pageNo++) {
                $tplIdx = $pdf->importPage($pageNo);
                $size = $pdf->getTemplateSize($tplIdx);
                
                $pdf->AddPage($size['orientation'], [$size['width'], $size['height']]);
                $pdf->useTemplate($tplIdx);

                $w = $size['width'];
                $h = $size['height'];
                $centerX = $w / 2;
                $centerY = $h / 2;

                // 1. Cap Air Dinamis Diagonal di Tengah Halaman
                $pdf->SetAlpha(0.30);
                $pdf->SetFont('Arial', 'B', 15);
                $pdf->SetTextColor(170, 30, 30);

                $title = "BAWASLU KOTA CIMAHI - NASKAH DINAS";
                $account = "AKUN PENGAKSES: " . strtoupper($username);
                $ipLine = "ALAMAT IP: {$ipAddress}";
                $timeLine = "WAKTU UNDUH: {$timeStr}";

                $pdf->Rotate(45, $centerX, $centerY);
                
                // Blok Tengah Utama
                $pdf->Text($centerX - ($pdf->GetStringWidth($title) / 2), $centerY - 16, $title);
                $pdf->SetFont('Arial', 'B', 13);
                $pdf->Text($centerX - ($pdf->GetStringWidth($account) / 2), $centerY - 3, $account);
                $pdf->SetFont('Arial', 'B', 11);
                $pdf->Text($centerX - ($pdf->GetStringWidth($ipLine) / 2), $centerY + 9, $ipLine);
                $pdf->Text($centerX - ($pdf->GetStringWidth($timeLine) / 2), $centerY + 20, $timeLine);

                // Pola Diagonal Tambahan Atas & Bawah
                $pdf->SetAlpha(0.18);
                $pdf->SetFont('Arial', 'B', 10);
                $subStamp = "DYNAMIC WATERMARK - {$username} - {$ipAddress} - {$timeStr}";
                $pdf->Text($centerX - ($pdf->GetStringWidth($subStamp) / 2), $centerY - 70, $subStamp);
                $pdf->Text($centerX - ($pdf->GetStringWidth($subStamp) / 2), $centerY + 70, $subStamp);

                $pdf->Rotate(0);

                // 2. Cap Air Identitas Header & Footer
                $pdf->SetAlpha(0.60);
                $pdf->SetFont('Arial', 'B', 8);
                $pdf->SetTextColor(70, 70, 70);

                $bannerTop = "RAHASIA & TERBATAS | Cap Air Dinamis: {$username} | IP: {$ipAddress} | {$timeStr}";
                $bannerBottom = "Dynamic Watermark Bawaslu Kota Cimahi - Akun Pengakses: [{$username}] - IP: [{$ipAddress}] - Unduh: [{$timeStr}]";

                $pdf->Text(10, 8, $bannerTop);
                $pdf->Text(10, $h - 6, $bannerBottom);

                // Reset Alpha ke 1.0 (Normal)
                $pdf->SetAlpha(1.0);
            }

            return $pdf->Output('S');
        } catch (\Throwable $e) {
            Log::warning("Gagal menerapkan dynamic watermark via FPDI: " . $e->getMessage() . ". Mengembalikan berkas asli.");
            return file_get_contents($filePath);
        }
    }

    /**
     * Membangkitkan citra QR-Code biner berformat PNG menggunakan chillerlan/php-qrcode + GD.
     *
     * @param string $url Tautan publik verifikasi dokumen
     * @param int $scale Skala ukuran piksel per modul QR
     * @return string Konten biner PNG
     */
    public function generateQrPng(string $url, int $scale = 6): string
    {
        $options = new QROptions([
            'outputInterface' => QRGdImagePNG::class,
            'outputBase64' => false,
            'eccLevel' => EccLevel::M,
            'scale' => $scale,
            'quietzoneSize' => 2,
            'imageTransparent' => false,
        ]);

        return (new QRCode($options))->render($url);
    }

    /**
     * Membubuhkan segel QR-Code kriptografis dan footer pengesahan elektronik resmi Bawaslu Kota Cimahi
     * pada bagian bawah halaman terakhir berkas PDF, lalu menghitung sidik jari SHA-256 (64 karakter hex).
     *
     * @param string $sourcePdfPath Path lengkap berkas PDF asli di server
     * @param string $verifyUrl Tautan halaman verifikasi publik (/verify-doc/{token})
     * @param array<string, string> $meta Metadata pengesahan (no_surat, kategori, signed_by_name, signed_by_role, signed_at_wib, token)
     * @return array{pdf_binary: string, document_hash: string, page_count: int}
     */
    public function applyCryptographicQrStamp(string $sourcePdfPath, string $verifyUrl, array $meta): array
    {
        if (!file_exists($sourcePdfPath) || !is_readable($sourcePdfPath)) {
            throw new RuntimeException('Berkas PDF sumber tidak ditemukan atau tidak dapat dibaca.');
        }

        // Bangkitkan citra QR PNG sementara untuk disematkan ke FPDI/FPDF
        $qrBinary = $this->generateQrPng($verifyUrl, 6);
        $tempQrPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'bawaslu_qr_' . uniqid('', true) . '.png';
        file_put_contents($tempQrPath, $qrBinary);

        try {
            $pdf = new WatermarkPdfInternal();
            $pdf->SetAutoPageBreak(false);
            $pageCount = $pdf->setSourceFile($sourcePdfPath);

            for ($pageNo = 1; $pageNo <= $pageCount; $pageNo++) {
                $tplIdx = $pdf->importPage($pageNo);
                $size = $pdf->getTemplateSize($tplIdx);

                $pdf->AddPage($size['orientation'], [$size['width'], $size['height']]);
                $pdf->useTemplate($tplIdx);

                // Sematkan blok segel QR-Code & keterangan pengesahan elektronik pada halaman terakhir
                if ($pageNo === $pageCount) {
                    $w = (float) $size['width'];
                    $h = (float) $size['height'];

                    $marginX = 10.0;
                    $boxW = max(120.0, $w - ($marginX * 2));
                    $boxH = 26.0;
                    $boxX = $marginX;
                    $boxY = max(10.0, $h - $boxH - 8.0);

                    // Latar belakang panel segel dan garis bingkai elegan
                    $pdf->SetAlpha(0.96);
                    $pdf->SetFillColor(248, 250, 252);
                    $pdf->SetDrawColor(30, 58, 95);
                    $pdf->SetLineWidth(0.35);
                    $pdf->Rect($boxX, $boxY, $boxW, $boxH, 'DF');

                    // Strip aksen merah khas Bawaslu di sisi kiri kotak pengesahan
                    $pdf->SetFillColor(231, 25, 37);
                    $pdf->Rect($boxX, $boxY, 2.2, $boxH, 'F');
                    $pdf->SetAlpha(1.0);

                    // Letakkan gambar QR-Code pada sisi kanan kotak segel
                    $qrSize = 22.0;
                    $qrX = $boxX + $boxW - $qrSize - 2.5;
                    $qrY = $boxY + 2.0;
                    $pdf->Image($tempQrPath, $qrX, $qrY, $qrSize, $qrSize, 'PNG');

                    // Teks informasi pengesahan elektronik di sisi kiri QR-Code
                    $textX = $boxX + 5.0;
                    $textMaxW = max(60.0, $qrX - $textX - 3.0);

                    $noSurat = $this->sanitizePdfText($meta['no_surat'] ?? '-');
                    $kategori = $this->sanitizePdfText($meta['kategori'] ?? 'Dokumen Resmi');
                    $signedBy = $this->sanitizePdfText($meta['signed_by_name'] ?? 'Pejabat Bawaslu');
                    $signedRole = $this->sanitizePdfText($meta['signed_by_role'] ?? 'Pimpinan');
                    $signedAtWib = $this->sanitizePdfText($meta['signed_at_wib'] ?? Carbon::now()->timezone('Asia/Jakarta')->format('d/m/Y H:i:s') . ' WIB');
                    $token = $this->sanitizePdfText($meta['token'] ?? '-');
                    $cleanUrl = $this->sanitizePdfText($verifyUrl);

                    $pdf->SetTextColor(15, 23, 42);
                    $pdf->SetFont('Arial', 'B', 7.8);
                    $pdf->SetXY($textX, $boxY + 2.4);
                    $pdf->Cell($textMaxW, 3.8, 'DOKUMEN DISAHKAN SECARA ELEKTRONIK - BAWASLU KOTA CIMAHI', 0, 1, 'L');

                    $pdf->SetTextColor(30, 41, 59);
                    $pdf->SetFont('Arial', '', 7.0);
                    $pdf->SetXY($textX, $boxY + 6.6);
                    $pdf->Cell($textMaxW, 3.5, "Nomor Surat: {$noSurat}  |  Kategori: {$kategori}", 0, 1, 'L');

                    $pdf->SetXY($textX, $boxY + 10.3);
                    $pdf->Cell($textMaxW, 3.5, "Pengesah: {$signedBy} ({$signedRole})  |  Waktu: {$signedAtWib}", 0, 1, 'L');

                    $pdf->SetTextColor(71, 85, 105);
                    $pdf->SetFont('Arial', '', 6.5);
                    $pdf->SetXY($textX, $boxY + 14.3);
                    $pdf->Cell($textMaxW, 3.4, "Token QR: {$token} (Proteksi Integritas Kriptografis SHA-256)", 0, 1, 'L');

                    $pdf->SetTextColor(100, 116, 139);
                    $pdf->SetFont('Arial', 'I', 6.2);
                    $pdf->SetXY($textX, $boxY + 18.2);
                    $pdf->Cell($textMaxW, 3.4, "Verifikasi keaslian: {$cleanUrl}", 0, 1, 'L');

                    $pdf->SetXY($textX, $boxY + 21.4);
                    $pdf->Cell($textMaxW, 3.0, 'Pindai QR-Code di samping atau unggah PDF ini pada portal verifikasi untuk uji keutuhan berkas.', 0, 1, 'L');
                }
            }

            $signedPdfBinary = $pdf->Output('S');
            $documentHash = hash('sha256', $signedPdfBinary);

            return [
                'pdf_binary' => $signedPdfBinary,
                'document_hash' => $documentHash,
                'page_count' => $pageCount,
            ];
        } catch (\Throwable $e) {
            Log::error('Gagal membubuhkan segel QR-Code pada PDF via FPDI: ' . $e->getMessage());
            throw new RuntimeException(
                'Gagal memproses berkas PDF untuk stamping QR-Code. Pastikan berkas PDF valid dan tidak terenkripsi password. Detail: ' . $e->getMessage(),
                0,
                $e
            );
        } finally {
            if (file_exists($tempQrPath)) {
                @unlink($tempQrPath);
            }
        }
    }

    /**
     * Membersihkan karakter UTF-8 non-ISO-8859-1 agar aman dirender oleh FPDF core font Arial.
     */
    protected function sanitizePdfText(string $text): string
    {
        $replaced = str_replace(['—', '–', '•', '“', '”', '‘', '’'], ['-', '-', '|', '"', '"', "'", "'"], $text);
        $converted = @iconv('UTF-8', 'ISO-8859-1//TRANSLIT//IGNORE', $replaced);

        return $converted !== false ? $converted : preg_replace('/[^\x20-\x7E]/', '', $replaced);
    }
}
