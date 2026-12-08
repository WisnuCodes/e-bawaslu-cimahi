<?php

namespace App\Services;

use App\Models\Arsip;
use App\Models\AuditLog;
use App\Models\DisposisiSurat;
use App\Models\QrVerifikasiDokumen;
use App\Models\RiwayatDisposisi;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use chillerlan\QRCode\Common\EccLevel;
use chillerlan\QRCode\Output\QRGdImagePNG;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

class LembarDisposisiPdfService
{
    protected DisposisiService $disposisiService;

    public function __construct(DisposisiService $disposisiService)
    {
        $this->disposisiService = $disposisiService;
    }

    /**
     * Menghasilkan biner PDF Lembar Disposisi Resmi berdasarkan ID disposisi tertentu.
     *
     * @return array{pdf_binary: string, filename: string, token: string, document_hash: string}
     */
    public function generateFromDisposisi(User $user, string $disposisiId, string $ip): array
    {
        $disposisi = DisposisiSurat::findOrFail($disposisiId);

        // Proteksi dokumen disposisi bersifat RAHASIA sebelum mencetak
        if (!$this->disposisiService->canViewDisposisi($user, $disposisi)) {
            throw new AccessDeniedHttpException(
                'Akses ditolak: Anda tidak memiliki kewenangan mencetak lembar disposisi bersifat RAHASIA ini.'
            );
        }

        return $this->generateFromDokumen($user, $disposisi->arsip_id, $ip);
    }

    /**
     * Menghasilkan biner PDF Lembar Disposisi Resmi Bawaslu Kota Cimahi untuk satu dokumen Surat Masuk,
     * lengkap dengan kop dinas, rantai disposisi berjenjang, audit trail, QR-Code verifikasi, dan hash SHA-256.
     *
     * @return array{pdf_binary: string, filename: string, token: string, document_hash: string}
     */
    public function generateFromDokumen(User $user, string $arsipId, string $ip): array
    {
        $dokumen = Arsip::with(['divisi', 'divisiTujuan', 'creator'])->findOrFail($arsipId);

        $allDisposisi = DisposisiSurat::with([
            'pengirim.divisi',
            'penerima.divisi',
            'riwayat.actor',
        ])
            ->where('arsip_id', $dokumen->id)
            ->orderBy('created_at', 'asc')
            ->get();

        // Saring disposisi sesuai otorisasi (sembunyikan RAHASIA bagi user tidak berwenang)
        $visibleDisposisi = $allDisposisi->filter(
            fn (DisposisiSurat $d) => $this->disposisiService->canViewDisposisi($user, $d)
        )->values();

        if ($allDisposisi->isNotEmpty() && $visibleDisposisi->isEmpty()) {
            throw new AccessDeniedHttpException(
                'Akses ditolak: Seluruh instruksi disposisi pada surat ini bersifat RAHASIA.'
            );
        }

        // Susun timeline audit trail gabungan secara kronologis
        $timeline = $visibleDisposisi
            ->flatMap(function (DisposisiSurat $d) {
                return $d->riwayat->map(function (RiwayatDisposisi $r) {
                    return [
                        'waktu_sort' => $r->created_at?->timestamp ?? 0,
                        'waktu' => $r->created_at
                            ? $r->created_at->copy()->timezone('Asia/Jakarta')->format('d/m/Y H:i:s')
                            : '-',
                        'actor_name' => $r->actor?->getDisplayName() ?? '-',
                        'actor_role' => $r->actor?->role ?? '-',
                        'status_lama' => $r->status_lama,
                        'status_baru' => $r->status_baru,
                        'keterangan' => $r->keterangan,
                    ];
                });
            })
            ->sortBy('waktu_sort')
            ->values()
            ->all();

        $activeSifatList = $visibleDisposisi->pluck('sifat')->unique()->values()->all();

        // Bangkitkan token verifikasi UUID v4 & gambar QR-Code PNG base64 untuk Lembar Disposisi
        $qrToken = (string) Str::uuid();
        $frontendBase = rtrim((string) config('app.frontend_url', 'http://localhost:4200'), '/');
        $verifyUrl = $frontendBase . '/verify-doc/' . $qrToken;
        $qrImageSrc = $this->generateQrDataUri($verifyUrl);

        // Muat logo resmi Bawaslu Kota Cimahi dalam format Base64
        $logoSrc = $this->loadLogoDataUri();

        $now = Carbon::now();
        $printedAt = $this->formatTanggalIndo($now) . ', ' . $now->copy()->timezone('Asia/Jakarta')->format('H:i:s') . ' WIB';

        $pdf = Pdf::loadView('pdf.lembar-disposisi', [
            'dokumen' => $dokumen,
            'disposisiList' => $visibleDisposisi,
            'timeline' => $timeline,
            'activeSifatList' => $activeSifatList,
            'logoSrc' => $logoSrc,
            'qrImageSrc' => $qrImageSrc,
            'qrToken' => $qrToken,
            'verifyUrl' => $verifyUrl,
            'printedAt' => $printedAt,
            'printedByName' => $user->getDisplayName(),
            'printedByRole' => $user->role,
            'tglSuratIndo' => $dokumen->tgl_surat ? $this->formatTanggalIndo(Carbon::parse($dokumen->tgl_surat)) : '-',
            'tglArsipIndo' => $dokumen->created_at ? $this->formatTanggalIndo($dokumen->created_at) : '-',
        ])->setPaper('a4', 'portrait');

        $pdfBinary = $pdf->output();
        $documentHash = hash('sha256', $pdfBinary);

        // Simpan registrasi QR-Code & hash SHA-256 Lembar Disposisi pada qr_verifikasi_dokumen
        try {
            QrVerifikasiDokumen::create([
                'id' => (string) Str::uuid(),
                'arsip_id' => $dokumen->id,
                'jenis_dokumen' => 'Lembar Disposisi',
                'qr_verification_token' => $qrToken,
                'document_hash' => $documentHash,
                'signed_file_path' => null,
                'signed_by_id' => $user->user_id,
                'signed_at' => $now,
                'verified_count' => 0,
                'is_active' => true,
                'metadata' => [
                    'no_surat' => $dokumen->no_surat,
                    'perihal' => $dokumen->perihal,
                    'tgl_surat' => $dokumen->tgl_surat,
                    'kategori' => 'Lembar Disposisi',
                    'klasifikasi' => $dokumen->klasifikasi,
                    'pengirim' => $dokumen->pengirim,
                    'divisi' => $dokumen->divisi?->nama_divisi,
                    'jumlah_disposisi' => $visibleDisposisi->count(),
                ],
            ]);

            AuditLog::create([
                'log_id' => (string) Str::uuid(),
                'actor_id' => $user->user_id,
                'action' => 'PRINT_LEMBAR_DISPOSISI',
                'target_entity' => 'arsip:' . $dokumen->id,
                'ip_address' => $ip,
                'reason' => sprintf(
                    'Cetak PDF Lembar Disposisi resmi untuk surat %s (Token QR: %s)',
                    $dokumen->no_surat,
                    $qrToken
                ),
                'timestamp' => $now,
            ]);
        } catch (\Throwable $e) {
            Log::warning('Gagal menyimpan registri QR / audit trail lembar disposisi: ' . $e->getMessage());
        }

        $safeNo = preg_replace('/[^A-Za-z0-9_-]/', '_', (string) ($dokumen->no_surat ?: $dokumen->id));

        return [
            'pdf_binary' => $pdfBinary,
            'filename' => "Lembar_Disposisi_{$safeNo}.pdf",
            'token' => $qrToken,
            'document_hash' => $documentHash,
        ];
    }

    /**
     * Menghasilkan Data URI PNG QR-Code menggunakan chillerlan/php-qrcode + GD.
     */
    protected function generateQrDataUri(string $url): string
    {
        $options = new QROptions([
            'outputInterface' => QRGdImagePNG::class,
            'outputBase64' => false,
            'eccLevel' => EccLevel::M,
            'scale' => 5,
            'quietzoneSize' => 2,
            'imageTransparent' => false,
        ]);

        $pngBinary = (new QRCode($options))->render($url);

        return 'data:image/png;base64,' . base64_encode($pngBinary);
    }

    /**
     * Memuat gambar logo resmi Bawaslu Kota Cimahi sebagai Data URI Base64.
     */
    protected function loadLogoDataUri(): string
    {
        $logoPath = resource_path('images/logo-bawaslu-cimahi.png');
        if (!file_exists($logoPath)) {
            $logoPath = resource_path('images/icon_bawaslu.jpg');
        }
        if (!file_exists($logoPath)) {
            return '';
        }

        $mime = str_ends_with($logoPath, '.png') ? 'image/png' : 'image/jpeg';
        return 'data:' . $mime . ';base64,' . base64_encode((string) file_get_contents($logoPath));
    }

    /**
     * Format tanggal ke format resmi Bahasa Indonesia (contoh: 08 Desember 2026).
     */
    protected function formatTanggalIndo(Carbon $date): string
    {
        $bulan = [
            1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
            'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember',
        ];
        $local = $date->copy()->timezone('Asia/Jakarta');

        return $local->format('d') . ' ' . $bulan[(int) $local->format('m')] . ' ' . $local->format('Y');
    }
}
