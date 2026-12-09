<?php

namespace Database\Seeders;

use App\Models\Arsip;
use App\Models\AuditLog;
use App\Models\DisposisiSurat;
use App\Models\QrVerifikasiDokumen;
use App\Models\RiwayatDisposisi;
use App\Models\User;
use App\Services\WatermarkService;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Seeder data dummy realistis Bawaslu Kota Cimahi untuk keperluan demo sidang & UAT Capstone Project
 * (Modul E-Disposisi Persuratan Berjenjang & Verifikasi Dokumen QR-Code Kriptografis SHA-256).
 *
 * Bersifat IDEMPOTENT: aman dijalankan berulang kali tanpa menimbulkan duplikasi data.
 * Jalankan: php artisan db:seed --class=CapstoneDemoSeeder
 */
class CapstoneDemoSeeder extends Seeder
{
    // Token verifikasi publik deterministik untuk Surat Keluar terverifikasi demo agar mudah diuji/didemokan
    public const DEMO_SIGNED_QR_TOKEN = '11111111-2222-4333-8444-555555555551';

    public function run(): void
    {
        // 1. Pastikan master divisi, wilayah TPS, dan seluruh akun peran standar sudah tersedia
        $this->call(DatabaseSeeder::class);

        $now = Carbon::now();

        // 2. Pastikan akun kunci tiap peran memiliki nomor WhatsApp dummy unik & nama tampilan lengkap
        $demoContacts = [
            'superadmin@cimahi.bawaslu.go.id' => ['wa' => '081290000001', 'name' => 'Super Admin IT Bawaslu'],
            'ketua@cimahi.bawaslu.go.id' => ['wa' => '081290000002', 'name' => 'Fathir Rizka Latif, S.H.'],
            'kasek@cimahi.bawaslu.go.id' => ['wa' => '081290000003', 'name' => 'Seta Dewa Nugroho, S.STP., M.Si.'],
            'zaenal.ghazali@cimahi.bawaslu.go.id' => ['wa' => '081290000004', 'name' => 'Zaenal Ginan, S.Pd.I., M.I.Pol.'],
            'jusapuandy@cimahi.bawaslu.go.id' => ['wa' => '081290000005', 'name' => 'Jusapuandy, S.I.P.'],
            'jauhari@cimahi.bawaslu.go.id' => ['wa' => '081290000006', 'name' => 'Jauhari, S.Kom., M.M.'],
            'nugraha.wahyu@cimahi.bawaslu.go.id' => ['wa' => '081290000007', 'name' => 'Nugraha Wahyu Wardhana, S.H.'],
        ];

        $hasNameColumn = Schema::hasColumn('users', 'name');
        $hasWaColumn = Schema::hasColumn('users', 'whatsapp_number');

        foreach ($demoContacts as $email => $info) {
            $user = User::where('email', $email)->first();
            if (!$user) {
                continue;
            }

            $updates = [];
            if ($hasNameColumn && empty($user->name)) {
                $updates['name'] = $info['name'];
            }
            if ($hasWaColumn && empty($user->whatsapp_number)) {
                $taken = User::where('whatsapp_number', $info['wa'])
                    ->where('user_id', '!=', $user->user_id)
                    ->exists();
                if (!$taken) {
                    $updates['whatsapp_number'] = $info['wa'];
                }
            }

            if (!empty($updates)) {
                DB::table('users')->where('user_id', $user->user_id)->update($updates);
            }
        }

        // Ambil aktor utama demo
        $ketua = User::where('email', 'ketua@cimahi.bawaslu.go.id')->firstOrFail();
        $kordivDatin = User::where('email', 'zaenal.ghazali@cimahi.bawaslu.go.id')->firstOrFail();
        $stafDatin = User::where('email', 'jauhari@cimahi.bawaslu.go.id')->firstOrFail();
        $divisiDatinId = $kordivDatin->divisi_id;
        $divisiPlenoId = $ketua->divisi_id;

        // 3. Buat berkas Surat Masuk & Surat Keluar berformat PDF valid secara idempotent
        $sm1 = $this->ensureArsipPdf([
            'no_surat' => '001/SM/BAWASLU-CMH/2026',
            'tgl_surat' => $now->copy()->subDays(5)->toDateString(),
            'perihal' => 'Undangan Rapat Koordinasi Pengelolaan Data dan Sistem Informasi Pengawasan',
            'kategori' => 'Surat Masuk',
            'klasifikasi' => 'Penting',
            'pengirim' => 'Bawaslu Provinsi Jawa Barat',
            'divisi_id' => $divisiDatinId,
            'divisi_tujuan' => $divisiDatinId,
            'created_by' => $ketua->user_id,
            'file_path' => 'arsip/demo/001_SM_BAWASLU_CMH_2026.pdf',
        ]);

        $sm2 = $this->ensureArsipPdf([
            'no_surat' => '002/SM/BAWASLU-CMH/2026',
            'tgl_surat' => $now->copy()->subDays(2)->toDateString(),
            'perihal' => 'Permintaan Data Evaluasi Publikasi dan Kehumasan Triwulan IV',
            'kategori' => 'Surat Masuk',
            'klasifikasi' => 'Penting',
            'pengirim' => 'Sekretariat Jenderal Bawaslu RI',
            'divisi_id' => $divisiDatinId,
            'divisi_tujuan' => $divisiDatinId,
            'created_by' => $ketua->user_id,
            'file_path' => 'arsip/demo/002_SM_BAWASLU_CMH_2026.pdf',
        ]);

        $sm3 = $this->ensureArsipPdf([
            'no_surat' => '003/SM/BAWASLU-CMH/2026',
            'tgl_surat' => $now->copy()->subDays(6)->toDateString(),
            'perihal' => 'Klarifikasi Administrasi Laporan Pengawasan Pemutakhiran Data Pemilih',
            'kategori' => 'Surat Masuk',
            'klasifikasi' => 'Biasa',
            'pengirim' => 'KPU Kota Cimahi',
            'divisi_id' => $divisiDatinId,
            'divisi_tujuan' => $divisiDatinId,
            'created_by' => $ketua->user_id,
            'file_path' => 'arsip/demo/003_SM_BAWASLU_CMH_2026.pdf',
        ]);

        $sm4Rahasia = $this->ensureArsipPdf([
            'no_surat' => '004/RHS/BAWASLU-CMH/2026',
            'tgl_surat' => $now->copy()->subDay()->toDateString(),
            'perihal' => 'Laporan Dugaan Pelanggaran Administratif Khusus Wilayah Cimahi Tengah',
            'kategori' => 'Surat Masuk',
            'klasifikasi' => 'Rahasia',
            'pengirim' => 'Tim Investigasi Internal Bawaslu',
            'divisi_id' => $divisiDatinId,
            'divisi_tujuan' => $divisiDatinId,
            'created_by' => $ketua->user_id,
            'file_path' => 'arsip/demo/004_RHS_BAWASLU_CMH_2026.pdf',
        ]);

        // Surat Masuk #5 sengaja belum didisposisi agar siap dipakai demo "Buat Disposisi" secara langsung
        $this->ensureArsipPdf([
            'no_surat' => '005/SM/BAWASLU-CMH/2026',
            'tgl_surat' => $now->toDateString(),
            'perihal' => 'Permohonan Narasumber Sosialisasi Pengawasan Partisipatif Pemilih Pemula',
            'kategori' => 'Surat Masuk',
            'klasifikasi' => 'Biasa',
            'pengirim' => 'Pemerintah Kota Cimahi - Kesbangpol',
            'divisi_id' => $divisiPlenoId,
            'divisi_tujuan' => $divisiDatinId,
            'created_by' => $ketua->user_id,
            'file_path' => 'arsip/demo/005_SM_BAWASLU_CMH_2026.pdf',
        ]);

        // Surat Keluar #1: akan distamping QR-Code Kriptografis SHA-256 secara nyata
        $sklSigned = $this->ensureArsipPdf([
            'no_surat' => '010/SKL/BAWASLU-CMH/2026',
            'tgl_surat' => $now->copy()->subDays(3)->toDateString(),
            'perihal' => 'Surat Pemberitahuan Hasil Pengawasan Pemutakhiran Data Pemilih Kota Cimahi',
            'kategori' => 'Surat Keluar',
            'klasifikasi' => 'Penting',
            'pengirim' => 'Bawaslu Kota Cimahi',
            'divisi_id' => $divisiPlenoId,
            'divisi_tujuan' => null,
            'created_by' => $ketua->user_id,
            'file_path' => 'arsip/demo/010_SKL_BAWASLU_CMH_2026.pdf',
        ]);

        // Surat Keluar #2 & SK #1: belum disahkan QR, siap dipakai demo live "Generate QR Sign & Stamp PDF"
        $this->ensureArsipPdf([
            'no_surat' => '011/SKL/BAWASLU-CMH/2026',
            'tgl_surat' => $now->toDateString(),
            'perihal' => 'Undangan Rapat Pleno Evaluasi Kinerja Sekretariat dan Divisi Pengawasan',
            'kategori' => 'Surat Keluar',
            'klasifikasi' => 'Penting',
            'pengirim' => 'Bawaslu Kota Cimahi',
            'divisi_id' => $divisiPlenoId,
            'divisi_tujuan' => null,
            'created_by' => $ketua->user_id,
            'file_path' => 'arsip/demo/011_SKL_BAWASLU_CMH_2026.pdf',
        ]);

        $this->ensureArsipPdf([
            'no_surat' => '012/SK/BAWASLU-CMH/2026',
            'tgl_surat' => $now->toDateString(),
            'perihal' => 'Surat Keputusan Pembentukan Tim Pengelolaan Data & Verifikasi Digital Bawaslu Cimahi',
            'kategori' => 'Surat Keputusan',
            'klasifikasi' => 'Penting',
            'pengirim' => 'Ketua Bawaslu Kota Cimahi',
            'divisi_id' => $divisiPlenoId,
            'divisi_tujuan' => null,
            'created_by' => $ketua->user_id,
            'file_path' => 'arsip/demo/012_SK_BAWASLU_CMH_2026.pdf',
        ]);

        // 4. Seed Rantai Disposisi Berjenjang (Contoh Lengkap: Ketua -> Kordiv Datin -> Staf Datin [COMPLETED])
        if (!DisposisiSurat::where('arsip_id', $sm1->id)->exists()) {
            $t0 = $now->copy()->subDays(4);
            $t1 = $t0->copy()->addHours(2);
            $t2 = $t0->copy()->addHours(3);
            $t3 = $t0->copy()->addHours(5);
            $t4 = $t0->copy()->addDay();

            $dispUtama = DisposisiSurat::create([
                'id' => (string) Str::uuid(),
                'arsip_id' => $sm1->id,
                'parent_id' => null,
                'pengirim_id' => $ketua->user_id,
                'penerima_id' => $kordivDatin->user_id,
                'instruksi' => 'Mohon telaah undangan Rakor Datin dan tugaskan staf teknis untuk hadir serta menyusun notulensi resmi.',
                'catatan_pimpinan' => 'Pastikan membawa data rekapitulasi pengawasan terbaru.',
                'sifat' => DisposisiSurat::SIFAT_SEGERA,
                'status' => DisposisiSurat::STATUS_COMPLETED,
                'batas_waktu' => $t0->copy()->addDays(3),
                'read_at' => $t1,
                'completed_at' => $t4,
                'laporan_tindak_lanjut' => 'Telah diteruskan dan ditindaklanjuti sepenuhnya oleh Staf PP Datin dengan bukti notulensi terlampir.',
                'created_at' => $t0,
                'updated_at' => $t4,
            ]);

            $buktiPath = 'disposisi/bukti/demo_bukti_001_notulensi.pdf';
            Storage::disk('public')->put(
                $buktiPath,
                $this->generateRealPdfBinary(
                    'BUKTI TINDAK LANJUT DISPOSISI',
                    'Notulensi Rapat Koordinasi Pengelolaan Data & Sistem Informasi Pengawasan Bawaslu Provinsi Jawa Barat.'
                )
            );

            $subDisp = DisposisiSurat::create([
                'id' => (string) Str::uuid(),
                'arsip_id' => $sm1->id,
                'parent_id' => $dispUtama->id,
                'pengirim_id' => $kordivDatin->user_id,
                'penerima_id' => $stafDatin->user_id,
                'instruksi' => 'Hadir mewakili Divisi PP Datin, dokumentasikan materi paparan, dan unggah laporan notulensi.',
                'catatan_pimpinan' => 'Koordinasikan hasil sinkronisasi data bersama tim IT.',
                'sifat' => DisposisiSurat::SIFAT_SEGERA,
                'status' => DisposisiSurat::STATUS_COMPLETED,
                'batas_waktu' => $t0->copy()->addDays(2),
                'read_at' => $t3,
                'completed_at' => $t4,
                'laporan_tindak_lanjut' => 'Rapat koordinasi telah dihadiri dengan lancar. Rekapitulasi data pengawasan Kota Cimahi telah disinkronisasi ke portal provinsi dan notulensi lengkap terlampir.',
                'file_bukti_url' => $buktiPath,
                'created_at' => $t2,
                'updated_at' => $t4,
            ]);

            // Rekam jejak kronologis append-only pada riwayat_disposisi
            $this->insertRiwayat($dispUtama->id, $ketua->user_id, null, 'PENDING', 'Disposisi awal dibuat oleh Ketua Bawaslu kepada Kordiv PP Datin (Sifat: SEGERA).', $t0);
            $this->insertRiwayat($dispUtama->id, $kordivDatin->user_id, 'PENDING', 'READ', 'Disposisi dibuka dan dibaca oleh Kordiv PP Datin.', $t1);
            $this->insertRiwayat($dispUtama->id, $kordivDatin->user_id, 'READ', 'READ', 'Instruksi diteruskan (sub-disposisi) kepada Staf PP Datin.', $t2);

            $this->insertRiwayat($subDisp->id, $kordivDatin->user_id, null, 'PENDING', 'Sub-disposisi diteruskan oleh Kordiv PP Datin kepada Staf PP Datin (Sifat: SEGERA).', $t2);
            $this->insertRiwayat($subDisp->id, $stafDatin->user_id, 'PENDING', 'READ', 'Sub-disposisi dibuka dan dibaca oleh Staf PP Datin.', $t3);
            $this->insertRiwayat($subDisp->id, $stafDatin->user_id, 'READ', 'IN_PROGRESS', 'Disposisi mulai dikerjakan oleh Staf PP Datin.', $t3->copy()->addMinutes(20));
            $this->insertRiwayat($subDisp->id, $stafDatin->user_id, 'IN_PROGRESS', 'COMPLETED', 'Tindak lanjut diselesaikan oleh Staf PP Datin dengan lampiran notulensi resmi.', $t4);

            $this->ensureAuditLog($ketua->user_id, 'CREATE_DISPOSISI', 'disposisi:' . $dispUtama->id, 'Pembuatan disposisi surat 001/SM/BAWASLU-CMH/2026 (Sifat: SEGERA)', $t0);
            $this->ensureAuditLog($kordivDatin->user_id, 'FORWARD_DISPOSISI', 'disposisi:' . $subDisp->id, 'Penerusan sub-disposisi surat 001/SM/BAWASLU-CMH/2026 kepada Staf PP Datin', $t2);
            $this->ensureAuditLog($stafDatin->user_id, 'COMPLETE_DISPOSISI', 'disposisi:' . $subDisp->id, 'Status disposisi diubah IN_PROGRESS -> COMPLETED (Surat: 001/SM/BAWASLU-CMH/2026)', $t4);
        }

        // 5. Seed Disposisi H-1 Segera Jatuh Tempo (PENDING untuk Kordiv PP Datin -> memicu badge unread + indikator H-1)
        if (!DisposisiSurat::where('arsip_id', $sm2->id)->exists()) {
            $dDueSoon = DisposisiSurat::create([
                'id' => (string) Str::uuid(),
                'arsip_id' => $sm2->id,
                'parent_id' => null,
                'pengirim_id' => $ketua->user_id,
                'penerima_id' => $kordivDatin->user_id,
                'instruksi' => 'Segera kompilasi data evaluasi publikasi dan kehumasan Triwulan IV sebelum batas pengiriman ke Bawaslu RI.',
                'catatan_pimpinan' => 'Prioritas tinggi — tenggat dalam 24 jam.',
                'sifat' => DisposisiSurat::SIFAT_SANGAT_SEGERA,
                'status' => DisposisiSurat::STATUS_PENDING,
                'batas_waktu' => $now->copy()->addHours(10),
                'created_at' => $now->copy()->subHours(6),
                'updated_at' => $now->copy()->subHours(6),
            ]);

            $this->insertRiwayat($dDueSoon->id, $ketua->user_id, null, 'PENDING', 'Disposisi dibuat oleh Ketua Bawaslu kepada Kordiv PP Datin (Sifat: SANGAT_SEGERA).', $now->copy()->subHours(6));
            $this->ensureAuditLog($ketua->user_id, 'CREATE_DISPOSISI', 'disposisi:' . $dDueSoon->id, 'Pembuatan disposisi surat 002/SM/BAWASLU-CMH/2026 (Sifat: SANGAT_SEGERA)', $now->copy()->subHours(6));
        }

        // 6. Seed Disposisi Terlambat / Overdue (IN_PROGRESS pada Staf PP Datin -> indikator merah Overdue)
        if (!DisposisiSurat::where('arsip_id', $sm3->id)->exists()) {
            $tCreated = $now->copy()->subDays(5);
            $dOverdue = DisposisiSurat::create([
                'id' => (string) Str::uuid(),
                'arsip_id' => $sm3->id,
                'parent_id' => null,
                'pengirim_id' => $ketua->user_id,
                'penerima_id' => $stafDatin->user_id,
                'instruksi' => 'Lakukan verifikasi berkas klarifikasi administrasi pemutakhiran data pemilih dan unggah berita acara hasil cek.',
                'catatan_pimpinan' => 'Segera laporkan apabila ditemukan kendala lapangan.',
                'sifat' => DisposisiSurat::SIFAT_PENTING,
                'status' => DisposisiSurat::STATUS_IN_PROGRESS,
                'batas_waktu' => $now->copy()->subDays(2),
                'read_at' => $tCreated->copy()->addHours(4),
                'created_at' => $tCreated,
                'updated_at' => $tCreated->copy()->addHours(6),
            ]);

            $this->insertRiwayat($dOverdue->id, $ketua->user_id, null, 'PENDING', 'Disposisi dibuat oleh Ketua Bawaslu kepada Staf PP Datin (Sifat: PENTING).', $tCreated);
            $this->insertRiwayat($dOverdue->id, $stafDatin->user_id, 'PENDING', 'READ', 'Disposisi dibuka dan dibaca oleh Staf PP Datin.', $tCreated->copy()->addHours(4));
            $this->insertRiwayat($dOverdue->id, $stafDatin->user_id, 'READ', 'IN_PROGRESS', 'Disposisi mulai dikerjakan (IN_PROGRESS) oleh Staf PP Datin.', $tCreated->copy()->addHours(6));
            $this->ensureAuditLog($stafDatin->user_id, 'UPDATE_DISPOSISI_STATUS', 'disposisi:' . $dOverdue->id, 'Status disposisi diubah READ -> IN_PROGRESS (Surat: 003/SM/BAWASLU-CMH/2026)', $tCreated->copy()->addHours(6));
        }

        // 7. Seed Disposisi RAHASIA (Ketua -> Kordiv PP Datin, terisolasi penuh dari Kordiv/Staf divisi lain)
        if (!DisposisiSurat::where('arsip_id', $sm4Rahasia->id)->exists()) {
            $dRahasia = DisposisiSurat::create([
                'id' => (string) Str::uuid(),
                'arsip_id' => $sm4Rahasia->id,
                'parent_id' => null,
                'pengirim_id' => $ketua->user_id,
                'penerima_id' => $kordivDatin->user_id,
                'instruksi' => 'Lakukan penelusuran awal secara tertutup dan laporkan langsung dalam rapat pleno terbatas.',
                'catatan_pimpinan' => 'DOKUMEN RAHASIA — Hanya untuk pejabat terkait.',
                'sifat' => DisposisiSurat::SIFAT_RAHASIA,
                'status' => DisposisiSurat::STATUS_PENDING,
                'batas_waktu' => $now->copy()->addDays(3),
                'created_at' => $now->copy()->subHours(3),
                'updated_at' => $now->copy()->subHours(3),
            ]);

            $this->insertRiwayat($dRahasia->id, $ketua->user_id, null, 'PENDING', 'Disposisi RAHASIA dibuat oleh Ketua Bawaslu kepada Kordiv PP Datin.', $now->copy()->subHours(3));
            $this->ensureAuditLog($ketua->user_id, 'CREATE_DISPOSISI', 'disposisi:' . $dRahasia->id, 'Pembuatan disposisi surat 004/RHS/BAWASLU-CMH/2026 (Sifat: RAHASIA)', $now->copy()->subHours(3));
        }

        // 8. Lakukan Stamping QR-Code Kriptografis SHA-256 nyata pada Surat Keluar #1 secara idempotent
        $signedPath = 'arsip/signed/demo_010_SKL_signed.pdf';
        if (empty($sklSigned->qr_verification_token) || !Storage::disk('public')->exists((string) $sklSigned->signed_file_url)) {
            $watermarkService = app(WatermarkService::class);
            $qrToken = self::DEMO_SIGNED_QR_TOKEN;
            $frontendBase = rtrim((string) config('app.frontend_url', 'http://localhost:4200'), '/');
            $verifyUrl = $frontendBase . '/verify-doc/' . $qrToken;
            $signedAt = $now->copy()->subDays(2);
            $signedAtWib = $signedAt->copy()->timezone('Asia/Jakarta')->format('d/m/Y H:i:s') . ' WIB';

            $stampResult = $watermarkService->applyCryptographicQrStamp(
                Storage::disk('public')->path($sklSigned->file_path),
                $verifyUrl,
                [
                    'no_surat' => $sklSigned->no_surat,
                    'kategori' => $sklSigned->kategori,
                    'signed_by_name' => $ketua->getDisplayName(),
                    'signed_by_role' => $ketua->role,
                    'signed_at_wib' => $signedAtWib,
                    'token' => $qrToken,
                ]
            );

            Storage::disk('public')->put($signedPath, $stampResult['pdf_binary']);

            $sklSigned->update([
                'document_hash' => $stampResult['document_hash'],
                'qr_verification_token' => $qrToken,
                'signed_at' => $signedAt,
                'signed_by_id' => $ketua->user_id,
                'signed_file_url' => $signedPath,
                'is_locked' => true,
            ]);

            QrVerifikasiDokumen::updateOrCreate(
                ['qr_verification_token' => $qrToken],
                [
                    'id' => (string) Str::uuid(),
                    'arsip_id' => $sklSigned->id,
                    'jenis_dokumen' => 'Surat Keluar',
                    'document_hash' => $stampResult['document_hash'],
                    'signed_file_path' => $signedPath,
                    'signed_by_id' => $ketua->user_id,
                    'signed_at' => $signedAt,
                    'verified_count' => 0,
                    'is_active' => true,
                    'metadata' => [
                        'no_surat' => $sklSigned->no_surat,
                        'perihal' => $sklSigned->perihal,
                        'tgl_surat' => $sklSigned->tgl_surat,
                        'kategori' => $sklSigned->kategori,
                        'klasifikasi' => $sklSigned->klasifikasi,
                        'pengirim' => $sklSigned->pengirim,
                        'divisi' => 'Pimpinan & Anggota Komisioner',
                    ],
                ]
            );

            $this->ensureAuditLog(
                $ketua->user_id,
                'SIGN_QR_ARSIP',
                'arsip:' . $sklSigned->id,
                sprintf(
                    'Pengesahan elektronik QR-Code & SHA-256 pada dokumen %s (Token: %s, Hash: %s...)',
                    $sklSigned->no_surat,
                    $qrToken,
                    substr($stampResult['document_hash'], 0, 16)
                ),
                $signedAt
            );
        }

        if ($this->command) {
            $this->command->info('CapstoneDemoSeeder selesai (idempotent) — data demo E-Disposisi & QR Verifikasi SHA-256 siap digunakan!');
            $this->command->line(' -> Token QR Demo Publik : ' . self::DEMO_SIGNED_QR_TOKEN);
            $this->command->line(' -> URL Verifikasi Publik: ' . rtrim((string) config('app.frontend_url', 'http://localhost:4200'), '/') . '/verify-doc/' . self::DEMO_SIGNED_QR_TOKEN);
        }
    }

    /**
     * Membuat atau mengambil arsip demo berdasarkan nomor surat sekaligus memastikan file PDF fisiknya tersedia.
     */
    protected function ensureArsipPdf(array $attrs): Arsip
    {
        $filePath = $attrs['file_path'];
        if (!Storage::disk('public')->exists($filePath)) {
            Storage::disk('public')->put(
                $filePath,
                $this->generateRealPdfBinary(
                    $attrs['kategori'] . ' - ' . $attrs['no_surat'],
                    "Perihal: {$attrs['perihal']}\nPengirim: {$attrs['pengirim']}\nTanggal Surat: {$attrs['tgl_surat']}"
                )
            );
        }

        $existing = Arsip::where('no_surat', $attrs['no_surat'])->first();
        if ($existing) {
            return $existing;
        }

        $payload = [
            'id' => (string) Str::uuid(),
            'divisi_id' => $attrs['divisi_id'],
            'created_by' => $attrs['created_by'],
            'no_surat' => $attrs['no_surat'],
            'tgl_surat' => $attrs['tgl_surat'],
            'perihal' => $attrs['perihal'],
            'kategori' => $attrs['kategori'],
            'klasifikasi' => $attrs['klasifikasi'],
            'file_path' => $filePath,
            'version' => 'v1.0',
            'is_locked' => false,
            'is_deleted' => false,
            'created_at' => Carbon::now(),
        ];

        if (Schema::hasColumn('arsip_dokumen', 'pengirim')) {
            $payload['pengirim'] = $attrs['pengirim'];
        }
        if (Schema::hasColumn('arsip_dokumen', 'divisi_tujuan')) {
            $payload['divisi_tujuan'] = $attrs['divisi_tujuan'];
        }

        return Arsip::create($payload);
    }

    /**
     * Menghasilkan berkas PDF 1.4 valid nyata menggunakan FPDF agar siap diproses FPDI/preview/stamping.
     */
    protected function generateRealPdfBinary(string $title, string $body): string
    {
        $pdf = new \FPDF();
        $pdf->AddPage();
        $pdf->SetFont('Arial', 'B', 13);
        $pdf->Cell(0, 8, 'BADAN PENGAWAS PEMILIHAN UMUM KOTA CIMAHI', 0, 1, 'C');
        $pdf->SetFont('Arial', '', 9);
        $pdf->Cell(0, 5, 'Jl. Babakan No. 37, Kel. Cimahi, Kec. Cimahi Tengah, Kota Cimahi 40525', 0, 1, 'C');
        $pdf->Line(15, 26, 195, 26);
        $pdf->Ln(8);

        $pdf->SetFont('Arial', 'B', 11);
        $pdf->MultiCell(0, 7, $this->toIso($title), 0, 'L');
        $pdf->Ln(3);

        $pdf->SetFont('Arial', '', 10);
        $pdf->MultiCell(0, 6, $this->toIso($body), 0, 'L');
        $pdf->Ln(6);

        $pdf->SetFont('Arial', '', 9.5);
        $pdf->MultiCell(
            0,
            6,
            'Naskah dinas digital ini disediakan sebagai dokumen percontohan resmi untuk demonstrasi dan User Acceptance Testing (UAT) Modul E-Disposisi Persuratan Berjenjang serta Verifikasi Dokumen Berbasis QR-Code Kriptografis (SHA-256) pada Sistem Bawaslu e-Office Kota Cimahi.',
            0,
            'J'
        );

        return $pdf->Output('S');
    }

    /**
     * Membersihkan string UTF-8 agar aman untuk FPDF core font Arial.
     */
    protected function toIso(string $text): string
    {
        $replaced = str_replace(['—', '–', '•'], ['-', '-', '|'], $text);
        $converted = @iconv('UTF-8', 'ISO-8859-1//TRANSLIT//IGNORE', $replaced);

        return $converted !== false ? $converted : preg_replace('/[^\x20-\x7E\r\n]/', '', $replaced);
    }

    /**
     * Helper menyisipkan entri riwayat disposisi secara langsung.
     */
    protected function insertRiwayat(
        string $disposisiId,
        string $actorId,
        ?string $statusLama,
        string $statusBaru,
        string $keterangan,
        Carbon $timestamp
    ): void {
        RiwayatDisposisi::create([
            'id' => (string) Str::uuid(),
            'disposisi_id' => $disposisiId,
            'actor_id' => $actorId,
            'status_lama' => $statusLama,
            'status_baru' => $statusBaru,
            'keterangan' => $keterangan,
            'created_at' => $timestamp,
        ]);
    }

    /**
     * Helper mencatat audit log demo tanpa duplikasi saat seeder dijalankan ulang.
     */
    protected function ensureAuditLog(?string $actorId, string $action, string $targetEntity, string $reason, Carbon $timestamp): void
    {
        $exists = AuditLog::where('action', $action)
            ->where('target_entity', $targetEntity)
            ->exists();

        if (!$exists) {
            AuditLog::create([
                'log_id' => (string) Str::uuid(),
                'actor_id' => $actorId,
                'action' => $action,
                'target_entity' => substr($targetEntity, 0, 100),
                'ip_address' => '127.0.0.1',
                'reason' => $reason,
                'timestamp' => $timestamp,
            ]);
        }
    }
}
