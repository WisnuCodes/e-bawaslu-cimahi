<?php

namespace Database\Seeders;

use App\Models\KodeKlasifikasiSurat;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Seeder Master Kode Klasifikasi Tata Naskah Dinas Bawaslu sesuai Perbawaslu No. 11 Tahun 2020.
 * Bersifat idempotent sehingga aman dijalankan berulang kali.
 */
class KodeKlasifikasiSeeder extends Seeder
{
    public function run(): void
    {
        if (!Schema::hasTable('kode_klasifikasi_surat')) {
            return;
        }

        $klasifikasiList = [
            [
                'kode' => 'PM.00.02',
                'nama_klasifikasi' => 'Pengawasan Pemilu (Tingkat Kabupaten/Kota)',
                'deskripsi' => 'Pencegahan, pengawasan tahapan pemilu/pemilihan, imbauan resmi, dan koordinasi pengawasan tingkat Kota Cimahi.',
            ],
            [
                'kode' => 'PP.00.02',
                'nama_klasifikasi' => 'Penanganan Pelanggaran Pemilu',
                'deskripsi' => 'Temuan, laporan dugaan pelanggaran, klarifikasi, kajian awal, dan penerusan rekomendasi pelanggaran.',
            ],
            [
                'kode' => 'PS.00.02',
                'nama_klasifikasi' => 'Penyelesaian Sengketa Proses Pemilu',
                'deskripsi' => 'Registrasi permohonan, mediasi, ajudikasi, dan putusan penyelesaian sengketa proses tingkat Kota.',
            ],
            [
                'kode' => 'HK.00.02',
                'nama_klasifikasi' => 'Hukum dan Advokasi',
                'deskripsi' => 'Analisis produk hukum, pendampingan hukum, harmonisasi regulasi, dan dokumentasi jaringan informasi hukum.',
            ],
            [
                'kode' => 'HM.00.02',
                'nama_klasifikasi' => 'Hubungan Masyarakat dan Antar Lembaga',
                'deskripsi' => 'Publikasi, siaran pers, kerja sama lembaga, sosialisasi pengawasan partisipatif, dan kehumasan.',
            ],
            [
                'kode' => 'TI.00.00',
                'nama_klasifikasi' => 'Data, Informasi, dan Sistem TI',
                'deskripsi' => 'Pengelolaan data pengawasan, keterbukaan informasi publik (PPID), dan tata kelola sistem informasi.',
            ],
            [
                'kode' => 'KP.01.00',
                'nama_klasifikasi' => 'Kepegawaian dan Penugasan SDM',
                'deskripsi' => 'Pembinaan aparatur, surat tugas pegawai/pengawas ad-hoc, pengembangan kompetensi, dan administrasi SDM.',
            ],
            [
                'kode' => 'KU.01.00',
                'nama_klasifikasi' => 'Keuangan dan Perbendaharaan',
                'deskripsi' => 'Perencanaan anggaran, pencairan dana, pertanggungjawaban keuangan, dan pelaporan perbendaharaan.',
            ],
            [
                'kode' => 'OT.00.00',
                'nama_klasifikasi' => 'Organisasi dan Tata Laksana',
                'deskripsi' => 'Penataan kelembagaan, standar operasional prosedur (SOP), rapat pleno, dan nota dinas internal.',
            ],
            [
                'kode' => 'UM.00.00',
                'nama_klasifikasi' => 'Umum dan Ketatausahaan',
                'deskripsi' => 'Persuratan umum, undangan dinas, kerumahtanggaan, perlengkapan, dan pengelolaan kearsipan.',
            ],
        ];

        foreach ($klasifikasiList as $item) {
            $existing = KodeKlasifikasiSurat::where('kode', $item['kode'])->first();
            if ($existing) {
                $existing->update([
                    'nama_klasifikasi' => $item['nama_klasifikasi'],
                    'deskripsi' => $item['deskripsi'],
                    'is_active' => true,
                ]);
            } else {
                KodeKlasifikasiSurat::create([
                    'id' => (string) Str::uuid(),
                    'kode' => $item['kode'],
                    'nama_klasifikasi' => $item['nama_klasifikasi'],
                    'deskripsi' => $item['deskripsi'],
                    'is_active' => true,
                ]);
            }
        }
    }
}
