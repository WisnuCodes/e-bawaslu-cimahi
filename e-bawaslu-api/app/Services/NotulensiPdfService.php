<?php

namespace App\Services;

use App\Models\AgendaRapat;
use App\Models\NotulensiRapat;
use App\Models\PesertaRapat;
use App\Models\RapatActionItem;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;

/**
 * Layanan pembangkit dokumen PDF Resmi Notulensi & Daftar Hadir Rapat Bawaslu Kota Cimahi (DomPDF).
 * Mendukung mode pratinjau [DRAFT] maupun mode resmi siap segel QR-Code Kriptografis SHA-256.
 */
class NotulensiPdfService
{
    /**
     * Merender pratinjau PDF draft Notulensi & Daftar Hadir (ber-watermark [DRAFT]).
     */
    public function renderDraftPreviewPdf(AgendaRapat $rapat, ?NotulensiRapat $notulensi = null): string
    {
        $rapat->loadMissing([
            'divisi',
            'pembuat.divisi',
            'pimpinanRapat.divisi',
            'notulis.divisi',
            'peserta.user.divisi',
            'actionItems.pic.divisi',
            'disposisi.arsip',
            'suratUndangan',
        ]);

        return $this->renderTemplate($rapat, $notulensi, [
            'isDraft' => true,
            'nomorNotulensiDisplay' => $rapat->nomor_undangan
                ? ($rapat->nomor_undangan . ' [DRAFT NOTULENSI]')
                : '[DRAFT NOTULENSI - BELUM TERVERIFIKASI]',
            'finalizedAtIndo' => null,
            'finalizerName' => null,
            'finalizerRole' => null,
        ]);
    }

    /**
     * Merender dokumen PDF resmi Notulensi & Daftar Hadir (tanpa watermark draft) untuk stamping QR SHA-256.
     */
    public function renderOfficialPdf(
        AgendaRapat $rapat,
        NotulensiRapat $notulensi,
        string $nomorNotulensi,
        User $finalizer,
        Carbon $finalizedAt
    ): string {
        $rapat->loadMissing([
            'divisi',
            'pembuat.divisi',
            'pimpinanRapat.divisi',
            'notulis.divisi',
            'peserta.user.divisi',
            'actionItems.pic.divisi',
            'disposisi.arsip',
            'suratUndangan',
        ]);

        return $this->renderTemplate($rapat, $notulensi, [
            'isDraft' => false,
            'nomorNotulensiDisplay' => $nomorNotulensi,
            'finalizedAtIndo' => $this->formatTanggalIndo($finalizedAt) . ', ' . $finalizedAt->copy()->timezone('Asia/Jakarta')->format('H:i') . ' WIB',
            'finalizerName' => $finalizer->getDisplayName(),
            'finalizerRole' => (string) $finalizer->role,
        ]);
    }

    /**
     * Mengeksekusi rendering Blade view ke biner PDF A4 portrait.
     *
     * @param array<string, mixed> $context
     */
    protected function renderTemplate(AgendaRapat $rapat, ?NotulensiRapat $notulensi, array $context): string
    {
        $logoSrc = $this->loadLogoDataUri();
        $tanggalCarbon = $rapat->tanggal_rapat
            ? Carbon::parse($rapat->tanggal_rapat)
            : Carbon::now();

        $hariTanggalIndo = $this->formatHariIndo($tanggalCarbon) . ', ' . $this->formatTanggalIndo($tanggalCarbon);
        $waktuLabel = $rapat->waktu_mulai . ($rapat->waktu_selesai ? (' s.d. ' . $rapat->waktu_selesai) : '') . ' WIB';

        // Format daftar peserta untuk tabel presensi resmi
        $pesertaRows = $rapat->peserta->map(function (PesertaRapat $p) {
            return [
                'nama' => $p->getDisplayName(),
                'instansi' => $p->getInstansiLabel(),
                'jabatan' => $p->jabatan_peserta ?: ($p->user?->role ?? '-'),
                'peran' => $this->formatPeranLabel($p->peran_rapat),
                'status' => $this->formatKehadiranLabel($p->status_kehadiran),
                'status_code' => $p->status_kehadiran,
                'waktu_hadir' => $p->waktu_hadir
                    ? $p->waktu_hadir->copy()->timezone('Asia/Jakarta')->format('d/m/Y H:i') . ' WIB'
                    : '-',
            ];
        })->values()->all();

        $hadirCount = $rapat->peserta->where('status_kehadiran', PesertaRapat::STATUS_HADIR)->count();
        $totalPeserta = $rapat->peserta->count();

        // Format action items untuk tabel tindak lanjut
        $actionRows = $rapat->actionItems->map(function (RapatActionItem $item) {
            return [
                'uraian' => $item->uraian_tugas,
                'pic' => $item->pic?->getDisplayName() ?? '-',
                'pic_role' => $item->pic?->role ?? '-',
                'batas_waktu' => $item->batas_waktu
                    ? $this->formatTanggalIndo(Carbon::parse($item->batas_waktu))
                    : '-',
                'status' => $this->formatActionStatusLabel($item->status),
                'catatan' => $item->catatan_hasil ?: '-',
            ];
        })->values()->all();

        // Pisahkan paragraf pembahasan dan keputusan agar rapi di PDF
        $ringkasanParagraf = $this->splitLines($notulensi?->ringkasan_pembahasan ?? 'Belum ada ringkasan pembahasan yang ditulis.');
        $keputusanParagraf = $this->splitLines($notulensi?->keputusan_rapat ?? 'Belum ada keputusan rapat yang ditulis.');

        $pimpinanNama = $rapat->pimpinanRapat?->getDisplayName() ?? 'Pimpinan Rapat';
        $pimpinanJabatan = $rapat->pimpinanRapat?->role ?? 'Pimpinan Rapat Bawaslu Kota Cimahi';
        $notulisNama = $notulensi?->notulis?->getDisplayName()
            ?? $rapat->notulis?->getDisplayName()
            ?? $rapat->pembuat?->getDisplayName()
            ?? 'Notulis Rapat';
        $notulisJabatan = $notulensi?->notulis?->role
            ?? $rapat->notulis?->role
            ?? 'Notulis Bawaslu Kota Cimahi';

        $pdf = Pdf::loadView('pdf.notulensi-rapat', array_merge([
            'rapat' => $rapat,
            'notulensi' => $notulensi,
            'logoSrc' => $logoSrc,
            'hariTanggalIndo' => $hariTanggalIndo,
            'tanggalCetakIndo' => $this->formatTanggalIndo(Carbon::now()),
            'waktuLabel' => $waktuLabel,
            'pesertaRows' => $pesertaRows,
            'hadirCount' => $hadirCount,
            'totalPeserta' => $totalPeserta,
            'actionRows' => $actionRows,
            'ringkasanParagraf' => $ringkasanParagraf,
            'keputusanParagraf' => $keputusanParagraf,
            'pimpinanNama' => $pimpinanNama,
            'pimpinanJabatan' => $pimpinanJabatan,
            'notulisNama' => $notulisNama,
            'notulisJabatan' => $notulisJabatan,
        ], $context))->setPaper('a4', 'portrait');

        return $pdf->output();
    }

    /**
     * Memecah teks multiline menjadi array baris bersih.
     *
     * @return array<int, string>
     */
    protected function splitLines(string $text): array
    {
        return array_values(array_filter(
            preg_split("/\r\n|\n|\r/", $text) ?: [],
            fn (string $line) => trim($line) !== ''
        ));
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

    protected function formatTanggalIndo(Carbon $date): string
    {
        $bulan = [
            1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
            'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember',
        ];
        $local = $date->copy()->timezone('Asia/Jakarta');

        return $local->format('d') . ' ' . $bulan[(int) $local->format('m')] . ' ' . $local->format('Y');
    }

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

    protected function formatPeranLabel(string $peran): string
    {
        return match ($peran) {
            PesertaRapat::PERAN_PIMPINAN => 'Pimpinan Rapat',
            PesertaRapat::PERAN_NOTULIS => 'Notulis',
            PesertaRapat::PERAN_NARASUMBER => 'Narasumber',
            default => 'Peserta',
        };
    }

    protected function formatKehadiranLabel(string $status): string
    {
        return match ($status) {
            PesertaRapat::STATUS_HADIR => 'Hadir',
            PesertaRapat::STATUS_IZIN => 'Izin',
            PesertaRapat::STATUS_TIDAK_HADIR => 'Tidak Hadir',
            default => 'Belum Konfirmasi',
        };
    }

    protected function formatActionStatusLabel(string $status): string
    {
        return match ($status) {
            RapatActionItem::STATUS_IN_PROGRESS => 'Dikerjakan',
            RapatActionItem::STATUS_DONE => 'Selesai',
            default => 'Belum Mulai',
        };
    }
}
