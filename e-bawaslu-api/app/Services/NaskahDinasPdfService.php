<?php

namespace App\Services;

use App\Models\RiwayatParafSurat;
use App\Models\SuratKeluarDraft;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;

/**
 * Layanan pembuat dokumen PDF Naskah Dinas Resmi Bawaslu Kota Cimahi via DomPDF.
 * Mendukung 4 jenis template Perbawaslu No. 11/2020:
 * SURAT_BALASAN, SURAT_TUGAS, SURAT_UNDANGAN, dan NOTA_DINAS.
 */
class NaskahDinasPdfService
{
    /**
     * Merender pratinjau PDF draft sebelum terbit resmi (dilengkapi watermark & penanda [DRAFT - BELUM BERNOMOR RESMI]).
     */
    public function renderDraftPreviewPdf(SuratKeluarDraft $draft): string
    {
        $draft->loadMissing(['klasifikasi', 'divisi', 'pembuat.divisi', 'riwayatParaf.actor']);

        $ketua = User::where('status_aktif', true)->get()->first(fn (User $u) => $u->isKetuaBawaslu());

        return $this->renderTemplate($draft, [
            'isDraft' => true,
            'nomorSuratDisplay' => '[DRAFT - BELUM BERNOMOR RESMI]',
            'penandatanganNama' => $ketua?->getDisplayName() ?? 'Ketua Bawaslu Kota Cimahi',
            'penandatanganJabatan' => $ketua?->role ?? 'Ketua Bawaslu Kota Cimahi',
            'publishedAtIndo' => null,
        ]);
    }

    /**
     * Merender berkas PDF Naskah Dinas resmi (tanpa watermark draft) untuk segera dibubuhi segel QR-Code SHA-256.
     */
    public function renderOfficialPdf(
        SuratKeluarDraft $draft,
        string $nomorResmi,
        User $ketua,
        Carbon $publishedAt
    ): string {
        $draft->loadMissing(['klasifikasi', 'divisi', 'pembuat.divisi', 'riwayatParaf.actor']);

        return $this->renderTemplate($draft, [
            'isDraft' => false,
            'nomorSuratDisplay' => $nomorResmi,
            'penandatanganNama' => $ketua->getDisplayName(),
            'penandatanganJabatan' => $ketua->isKetuaBawaslu() ? 'Ketua Bawaslu Kota Cimahi' : $ketua->role,
            'publishedAtIndo' => $this->formatTanggalIndo($publishedAt) . ', ' . $publishedAt->copy()->timezone('Asia/Jakarta')->format('H:i') . ' WIB',
        ]);
    }

    /**
     * Mengeksekusi rendering Blade view ke biner PDF A4 portrait.
     *
     * @param array<string, mixed> $context
     */
    protected function renderTemplate(SuratKeluarDraft $draft, array $context): string
    {
        $logoSrc = $this->loadLogoDataUri();
        $tanggalSurat = $draft->tanggal_surat
            ? Carbon::parse($draft->tanggal_surat)
            : Carbon::now();

        $meta = is_array($draft->meta_surat) ? $draft->meta_surat : [];

        // Ekstrak jejak paraf Kordiv & Koordinator Sekretariat untuk ditampilkan pada ringkasan paraf hierarki
        $riwayat = $draft->relationLoaded('riwayatParaf') ? $draft->riwayatParaf : collect();
        $parafKadiv = $riwayat->where('aksi', RiwayatParafSurat::AKSI_PARAF_KADIV)->last();
        $parafKoorsek = $riwayat->where('aksi', RiwayatParafSurat::AKSI_PARAF_KOORSEK)->last();

        $parafSummary = [];
        if ($parafKadiv) {
            $parafSummary[] = [
                'tahap' => 'Paraf Kepala Divisi / Kordiv',
                'nama' => $parafKadiv->actor?->getDisplayName() ?? '-',
                'role' => $parafKadiv->actor?->role ?? 'Kordiv',
                'waktu' => $parafKadiv->created_at
                    ? $parafKadiv->created_at->copy()->timezone('Asia/Jakarta')->format('d/m/Y H:i') . ' WIB'
                    : '-',
            ];
        }
        if ($parafKoorsek) {
            $parafSummary[] = [
                'tahap' => 'Paraf Koordinator Sekretariat',
                'nama' => $parafKoorsek->actor?->getDisplayName() ?? '-',
                'role' => $parafKoorsek->actor?->role ?? 'Koordinator Sekretariat',
                'waktu' => $parafKoorsek->created_at
                    ? $parafKoorsek->created_at->copy()->timezone('Asia/Jakarta')->format('d/m/Y H:i') . ' WIB'
                    : '-',
            ];
        }

        // Format tanggal-tanggal dalam meta_surat menjadi format Bahasa Indonesia yang rapi
        $metaFormatted = $meta;
        foreach (['hari_tanggal', 'tanggal_mulai', 'tanggal_selesai', 'tanggal_surat_rujukan'] as $dateKey) {
            if (!empty($meta[$dateKey]) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $meta[$dateKey])) {
                $c = Carbon::parse($meta[$dateKey]);
                $metaFormatted[$dateKey . '_indo'] = $dateKey === 'hari_tanggal'
                    ? ($this->formatHariIndo($c) . ', ' . $this->formatTanggalIndo($c))
                    : $this->formatTanggalIndo($c);
            } elseif (!empty($meta[$dateKey])) {
                $metaFormatted[$dateKey . '_indo'] = (string) $meta[$dateKey];
            }
        }

        // Pisahkan paragraf isi surat dan baris tembusan agar rapi saat dicetak
        $paragrafList = array_values(array_filter(
            preg_split("/\r\n|\n|\r/", (string) $draft->isi_surat) ?: [],
            fn (string $line) => trim($line) !== ''
        ));

        $tembusanList = array_values(array_filter(
            preg_split("/\r\n|\n|\r/", (string) ($draft->tembusan ?? '')) ?: [],
            fn (string $line) => trim($line) !== ''
        ));

        $pdf = Pdf::loadView('pdf.naskah-dinas', array_merge([
            'draft' => $draft,
            'logoSrc' => $logoSrc,
            'tanggalSuratIndo' => $this->formatTanggalIndo($tanggalSurat),
            'meta' => $metaFormatted,
            'paragrafList' => $paragrafList,
            'tembusanList' => $tembusanList,
            'parafSummary' => $parafSummary,
            'sifatLabel' => $this->formatSifatLabel($draft->sifat),
        ], $context))->setPaper('a4', 'portrait');

        return $pdf->output();
    }

    /**
     * Memuat logo resmi Bawaslu Kota Cimahi sebagai Data URI Base64.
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
     * Format tanggal ke format resmi Bahasa Indonesia (contoh: 09 Desember 2026).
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

    /**
     * Nama hari resmi Bahasa Indonesia.
     */
    protected function formatHariIndo(Carbon $date): string
    {
        $hari = [
            'Sunday' => 'Minggu',
            'Monday' => 'Senin',
            'Tuesday' => 'Selasa',
            'Wednesday' => 'Rabu',
            'Thursday' => 'Kamis',
            'Friday' => 'Jumat',
            'Saturday' => 'Sabtu',
        ];

        return $hari[$date->copy()->timezone('Asia/Jakarta')->format('l')] ?? '';
    }

    /**
     * Label sifat surat ramah baca untuk naskah dinas resmi.
     */
    protected function formatSifatLabel(string $sifat): string
    {
        return match (strtoupper($sifat)) {
            SuratKeluarDraft::SIFAT_PENTING => 'Penting',
            SuratKeluarDraft::SIFAT_SEGERA => 'Segera',
            SuratKeluarDraft::SIFAT_RAHASIA => 'Rahasia',
            default => 'Biasa',
        };
    }
}
