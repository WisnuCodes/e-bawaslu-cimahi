<?php

namespace App\Services;

use App\Models\Arsip;
use App\Models\KodeKlasifikasiSurat;
use App\Models\NomorSuratCounter;
use App\Models\SuratKeluarDraft;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Layanan Penomoran Surat Otomatis Resmi Bawaslu Kota Cimahi sesuai Perbawaslu No. 11 Tahun 2020.
 * Menggunakan mekanisme sequence atomik dengan lockForUpdate() di dalam DB::transaction()
 * agar penomoran tidak pernah duplikat meskipun terjadi concurrent request.
 */
class NomorSuratService
{
    // Kode satuan kerja resmi Bawaslu Kota Cimahi (Jawa Barat - Kota Cimahi)
    public const KODE_SATKER = 'K.JB-24';

    /**
     * Memetakan jenis naskah ke bucket counter agar nomor urut tidak pernah bertabrakan
     * pada format penomoran yang identik (Surat Balasan & Surat Undangan berbagi deret SURAT_DINAS).
     */
    public function resolveCounterBucket(string $jenisNaskah): string
    {
        $jenis = strtoupper(trim($jenisNaskah));

        return match ($jenis) {
            SuratKeluarDraft::JENIS_SURAT_TUGAS => 'SURAT_TUGAS',
            SuratKeluarDraft::JENIS_NOTA_DINAS => 'NOTA_DINAS',
            default => 'SURAT_DINAS',
        };
    }

    /**
     * Menyusun string Nomor Surat resmi sesuai Perbawaslu No. 11/2020:
     * - Surat Balasan / Undangan : {NNN}/{KODE_KLASIFIKASI}/K.JB-24/{MM}/{YYYY}
     * - Surat Tugas              : {NNN}/ST/{KODE_KLASIFIKASI}/K.JB-24/{MM}/{YYYY}
     * - Nota Dinas               : {NNN}/ND/{KODE_KLASIFIKASI}/K.JB-24/{MM}/{YYYY}
     */
    public function formatNomorSurat(
        int $sequence,
        string $kodeKlasifikasi,
        string $jenisNaskah,
        Carbon $tanggal
    ): string {
        $seqStr = str_pad((string) $sequence, 3, '0', STR_PAD_LEFT);
        $kodeClean = strtoupper(trim($kodeKlasifikasi));
        $bulan = $tanggal->format('m');
        $tahun = $tanggal->format('Y');
        $jenis = strtoupper(trim($jenisNaskah));

        if ($jenis === SuratKeluarDraft::JENIS_SURAT_TUGAS) {
            return sprintf('%s/ST/%s/%s/%s/%s', $seqStr, $kodeClean, self::KODE_SATKER, $bulan, $tahun);
        }

        if ($jenis === SuratKeluarDraft::JENIS_NOTA_DINAS) {
            return sprintf('%s/ND/%s/%s/%s/%s', $seqStr, $kodeClean, self::KODE_SATKER, $bulan, $tahun);
        }

        return sprintf('%s/%s/%s/%s/%s', $seqStr, $kodeClean, self::KODE_SATKER, $bulan, $tahun);
    }

    /**
     * Menghasilkan pratinjau format nomor surat untuk ditampilkan pada form E-Drafting frontend
     * tanpa mengubah counter di database.
     *
     * @return array<string, mixed>
     */
    public function previewFormat(
        KodeKlasifikasiSurat $klasifikasi,
        string $jenisNaskah,
        ?string $tanggalSurat = null
    ): array {
        $tanggal = $tanggalSurat
            ? Carbon::parse($tanggalSurat)->timezone((string) config('app.timezone', 'Asia/Jakarta'))
            : Carbon::now((string) config('app.timezone', 'Asia/Jakarta'));

        $tahun = (int) $tanggal->format('Y');
        $bucket = $this->resolveCounterBucket($jenisNaskah);

        $counter = NomorSuratCounter::where('tahun', $tahun)
            ->where('jenis_naskah', $bucket)
            ->first();

        $nextSeq = ($counter?->last_number ?? 0) + 1;
        $estimatedNomor = $this->formatNomorSurat($nextSeq, $klasifikasi->kode, $jenisNaskah, $tanggal);
        $patternNomor = str_replace(
            str_pad((string) $nextSeq, 3, '0', STR_PAD_LEFT),
            'XXX',
            $estimatedNomor
        );

        return [
            'kode_klasifikasi' => $klasifikasi->kode,
            'nama_klasifikasi' => $klasifikasi->nama_klasifikasi,
            'kode_satker' => self::KODE_SATKER,
            'jenis_naskah' => strtoupper($jenisNaskah),
            'counter_bucket' => $bucket,
            'tahun' => $tahun,
            'bulan' => $tanggal->format('m'),
            'estimasi_urutan' => $nextSeq,
            'estimasi_nomor' => $estimatedNomor,
            'pola_nomor' => $patternNomor,
        ];
    }

    /**
     * Menghasilkan Nomor Surat Resmi baru secara atomik anti-duplikat menggunakan lockForUpdate().
     * Wajib dipanggil di dalam transaksi database (atau otomatis dibungkus transaksi).
     *
     * @return array{nomor_surat: string, sequence: int, tahun: int, bucket: string}
     */
    public function generateNextNumber(
        KodeKlasifikasiSurat $klasifikasi,
        string $jenisNaskah,
        Carbon|string $tanggalSurat
    ): array {
        $tanggal = $tanggalSurat instanceof Carbon
            ? $tanggalSurat->copy()->timezone((string) config('app.timezone', 'Asia/Jakarta'))
            : Carbon::parse($tanggalSurat)->timezone((string) config('app.timezone', 'Asia/Jakarta'));

        $tahun = (int) $tanggal->format('Y');
        $bucket = $this->resolveCounterBucket($jenisNaskah);

        $executor = function () use ($klasifikasi, $jenisNaskah, $tanggal, $tahun, $bucket) {
            // Kunci baris counter (SELECT ... FOR UPDATE) untuk mencegah race condition
            $counter = NomorSuratCounter::where('tahun', $tahun)
                ->where('jenis_naskah', $bucket)
                ->lockForUpdate()
                ->first();

            if (!$counter) {
                try {
                    $counter = NomorSuratCounter::create([
                        'id' => (string) Str::uuid(),
                        'tahun' => $tahun,
                        'jenis_naskah' => $bucket,
                        'last_number' => 0,
                    ]);
                    // Kunci ulang baris yang baru tercipta
                    $counter = NomorSuratCounter::where('id', $counter->id)->lockForUpdate()->firstOrFail();
                } catch (QueryException $e) {
                    // Tangani kemungkinan concurrent insert pada saat bersamaan dengan mengunci baris eksisting
                    $counter = NomorSuratCounter::where('tahun', $tahun)
                        ->where('jenis_naskah', $bucket)
                        ->lockForUpdate()
                        ->firstOrFail();
                }
            }

            // Naikkan urutan dan pastikan tidak bertabrakan dengan nomor eksisting di draft maupun arsip
            $nextSeq = (int) $counter->last_number;
            do {
                $nextSeq++;
                $candidate = $this->formatNomorSurat($nextSeq, $klasifikasi->kode, $jenisNaskah, $tanggal);
                $existsInDraft = SuratKeluarDraft::where('nomor_surat_resmi', $candidate)->exists();
                $existsInArsip = Arsip::where('no_surat', $candidate)->exists();
            } while ($existsInDraft || $existsInArsip);

            $counter->update(['last_number' => $nextSeq]);

            return [
                'nomor_surat' => $candidate,
                'sequence' => $nextSeq,
                'tahun' => $tahun,
                'bucket' => $bucket,
            ];
        };

        if (DB::transactionLevel() > 0) {
            return $executor();
        }

        return DB::transaction($executor);
    }
}
