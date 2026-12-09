<?php

namespace Database\Seeders;

use App\Models\Arsip;
use App\Models\AuditLog;
use App\Models\DisposisiSurat;
use App\Models\KodeKlasifikasiSurat;
use App\Models\NomorSuratCounter;
use App\Models\QrVerifikasiDokumen;
use App\Models\RiwayatDisposisi;
use App\Models\RiwayatParafSurat;
use App\Models\SuratKeluarDraft;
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
    // Token verifikasi publik deterministik untuk Surat Balasan hasil E-Drafting & Paraf Berjenjang
    public const DEMO_SURAT_KELUAR_QR_TOKEN = '11111111-2222-4333-8444-555555555552';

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

        // 9. Seed Modul Opsi 1: Master Kode Klasifikasi Perbawaslu 11/2020 & Draft Surat Keluar Paraf Berjenjang
        if (Schema::hasTable('kode_klasifikasi_surat')) {
            (new KodeKlasifikasiSeeder())->run();
        }
        if (Schema::hasTable('surat_keluar_draft') && Schema::hasTable('riwayat_paraf_surat')) {
            $this->seedDemoSuratKeluar($now, $sm1);
        }

        if ($this->command) {
            $this->command->info('CapstoneDemoSeeder selesai (idempotent) — data demo E-Disposisi, E-Surat Keluar & QR Verifikasi SHA-256 siap digunakan!');
            $this->command->line(' -> Token QR Demo Publik (Arsip)        : ' . self::DEMO_SIGNED_QR_TOKEN);
            $this->command->line(' -> Token QR Demo Publik (E-Drafting)   : ' . self::DEMO_SURAT_KELUAR_QR_TOKEN);
            $this->command->line(' -> URL Verifikasi Publik               : ' . rtrim((string) config('app.frontend_url', 'http://localhost:4200'), '/') . '/verify-doc/' . self::DEMO_SURAT_KELUAR_QR_TOKEN);
        }
    }

    /**
     * Men-seed 4 data demo realistis untuk Modul E-Drafting, Penomoran Otomatis, & Paraf Berjenjang secara idempotent.
     */
    protected function seedDemoSuratKeluar(Carbon $now, Arsip $sm1): void
    {
        $ketua = User::where('email', 'ketua@cimahi.bawaslu.go.id')->first();
        $koorsek = User::where('email', 'kasek@cimahi.bawaslu.go.id')->first();
        $kordivDatin = User::where('email', 'zaenal.ghazali@cimahi.bawaslu.go.id')->first();
        $kordivHps = User::where('email', 'jusapuandy@cimahi.bawaslu.go.id')->first();
        $stafDatin = User::where('email', 'jauhari@cimahi.bawaslu.go.id')->first();
        $stafHps = User::where('email', 'nugraha.wahyu@cimahi.bawaslu.go.id')->first();

        if (!$ketua || !$koorsek || !$kordivDatin || !$stafDatin) {
            return;
        }

        $klPm = KodeKlasifikasiSurat::where('kode', 'PM.00.02')->first();
        $klTi = KodeKlasifikasiSurat::where('kode', 'TI.00.00')->first();
        $klKp = KodeKlasifikasiSurat::where('kode', 'KP.01.00')->first();
        $klHk = KodeKlasifikasiSurat::where('kode', 'HK.00.02')->first();

        if (!$klPm || !$klTi || !$klKp || !$klHk) {
            return;
        }

        // Demo 1: Surat Undangan menunggu Paraf Kordiv PP Datin (siap didemokan oleh Kordiv)
        $perihalUndangan = 'Undangan Bimbingan Teknis Sinkronisasi Data Pengawasan & Pelaporan Digital';
        if (!SuratKeluarDraft::where('perihal', $perihalUndangan)->exists()) {
            $t1 = $now->copy()->subHours(8);
            $draftUndangan = SuratKeluarDraft::create([
                'draft_id' => (string) Str::uuid(),
                'disposisi_id' => null,
                'klasifikasi_id' => $klTi->id,
                'divisi_id' => $stafDatin->divisi_id,
                'pembuat_id' => $stafDatin->user_id,
                'jenis_naskah' => SuratKeluarDraft::JENIS_SURAT_UNDANGAN,
                'sifat' => SuratKeluarDraft::SIFAT_PENTING,
                'tujuan_penerima' => 'Ketua dan Koordinator Divisi Data Panwascam Se-Kota Cimahi',
                'alamat_tujuan' => 'Di Wilayah Kecamatan Cimahi Utara, Cimahi Tengah, dan Cimahi Selatan',
                'perihal' => $perihalUndangan,
                'lampiran' => '1 (satu) berkas susunan acara',
                'tanggal_surat' => $now->toDateString(),
                'isi_surat' => "Dalam rangka meningkatkan kualitas pengelolaan data hasil pengawasan pemilu serta kesiapan implementasi sistem pelaporan terintegrasi Bawaslu e-Office Kota Cimahi, dengan ini kami mengundang Bapak/Ibu untuk hadir pada kegiatan Bimbingan Teknis dimaksud.\n\nMengingat pentingnya agenda tersebut, dimohon kehadiran tepat waktu dengan membawa rekapitulasi laporan pengawasan kecamatan terkini. Atas perhatian dan kerja samanya kami ucapkan terima kasih.",
                'tembusan' => "1. Ketua Bawaslu Provinsi Jawa Barat\n2. Arsip Sekretariat Bawaslu Kota Cimahi",
                'meta_surat' => [
                    'hari_tanggal' => $now->copy()->addDays(4)->toDateString(),
                    'waktu_mulai' => '09:00',
                    'waktu_selesai' => '12:30',
                    'tempat' => 'Ruang Rapat Pleno Lt. 2 Kantor Bawaslu Kota Cimahi',
                    'acara' => 'Bimbingan Teknis Sinkronisasi Data Pengawasan & Pelaporan Digital e-Office',
                ],
                'status' => SuratKeluarDraft::STATUS_MENUNGGU_PARAF_KADIV,
                'versi_revisi' => 1,
                'current_reviewer_id' => $kordivDatin->user_id,
                'created_at' => $t1,
                'updated_at' => $t1->copy()->addMinutes(20),
            ]);

            $this->insertRiwayatParaf($draftUndangan->draft_id, $stafDatin->user_id, RiwayatParafSurat::AKSI_BUAT_DRAFT, null, SuratKeluarDraft::STATUS_DRAFT, 1, 'Draft Surat Undangan dibuat oleh Staf PP Datin.', $t1);
            $this->insertRiwayatParaf($draftUndangan->draft_id, $stafDatin->user_id, RiwayatParafSurat::AKSI_AJUKAN_PARAF, SuratKeluarDraft::STATUS_DRAFT, SuratKeluarDraft::STATUS_MENUNGGU_PARAF_KADIV, 1, 'Diajukan untuk pemeriksaan dan paraf Kordiv PP Datin.', $t1->copy()->addMinutes(20));
        }

        // Demo 2: Surat Tugas berstatus PERLU_REVISI (siap didemokan oleh Staf untuk revisi & ajukan ulang)
        $perihalTugas = 'Surat Tugas Monitoring Pemutakhiran Data Pemilih Kecamatan Cimahi Utara';
        if (!SuratKeluarDraft::where('perihal', $perihalTugas)->exists()) {
            $t2 = $now->copy()->subDay();
            $catatanRevisi = 'Mohon lengkapi dasar hukum surat tugas dengan mencantumkan nomor surat edaran Bawaslu Provinsi terbaru dan tambahkan 1 orang staf pendamping lapangan.';
            $draftRevisi = SuratKeluarDraft::create([
                'draft_id' => (string) Str::uuid(),
                'disposisi_id' => null,
                'klasifikasi_id' => $klKp->id,
                'divisi_id' => $stafDatin->divisi_id,
                'pembuat_id' => $stafDatin->user_id,
                'jenis_naskah' => SuratKeluarDraft::JENIS_SURAT_TUGAS,
                'sifat' => SuratKeluarDraft::SIFAT_SEGERA,
                'tujuan_penerima' => 'Tim Pengawas Lapangan Divisi PP & Datin Bawaslu Kota Cimahi',
                'alamat_tujuan' => 'Wilayah Kecamatan Cimahi Utara, Kota Cimahi',
                'perihal' => $perihalTugas,
                'lampiran' => '-',
                'tanggal_surat' => $now->toDateString(),
                'isi_surat' => 'Melaksanakan monitoring langsung uji petik pemutakhiran daftar pemilih berkelanjutan di Kelurahan Cipageran, Citeureup, dan Cibabat, serta menyusun berita acara hasil pengawasan lapangan untuk dilaporkan kepada Ketua Bawaslu Kota Cimahi.',
                'tembusan' => 'Arsip Sekretariat Bawaslu Kota Cimahi',
                'meta_surat' => [
                    'dasar_tugas' => 'Undang-Undang Nomor 7 Tahun 2017 tentang Pemilihan Umum dan Program Kerja Pengawasan Bawaslu Kota Cimahi Tahun 2026.',
                    'daftar_pegawai_ditugaskan' => [
                        ['nama' => 'Jauhari, S.Kom., M.M.', 'jabatan' => 'Staf PP Datin'],
                    ],
                    'tanggal_mulai' => $now->copy()->addDays(2)->toDateString(),
                    'tanggal_selesai' => $now->copy()->addDays(3)->toDateString(),
                    'lokasi_tugas' => 'Kelurahan Cipageran, Citeureup, dan Cibabat — Kecamatan Cimahi Utara',
                ],
                'status' => SuratKeluarDraft::STATUS_PERLU_REVISI,
                'versi_revisi' => 1,
                'current_reviewer_id' => $stafDatin->user_id,
                'catatan_revisi_terakhir' => $catatanRevisi,
                'created_at' => $t2,
                'updated_at' => $t2->copy()->addHours(3),
            ]);

            $this->insertRiwayatParaf($draftRevisi->draft_id, $stafDatin->user_id, RiwayatParafSurat::AKSI_BUAT_DRAFT, null, SuratKeluarDraft::STATUS_DRAFT, 1, 'Draft Surat Tugas dibuat oleh Staf PP Datin.', $t2);
            $this->insertRiwayatParaf($draftRevisi->draft_id, $stafDatin->user_id, RiwayatParafSurat::AKSI_AJUKAN_PARAF, SuratKeluarDraft::STATUS_DRAFT, SuratKeluarDraft::STATUS_MENUNGGU_PARAF_KADIV, 1, 'Diajukan ke Kordiv PP Datin.', $t2->copy()->addHour());
            $this->insertRiwayatParaf($draftRevisi->draft_id, $kordivDatin->user_id, RiwayatParafSurat::AKSI_KEMBALIKAN_REVISI, SuratKeluarDraft::STATUS_MENUNGGU_PARAF_KADIV, SuratKeluarDraft::STATUS_PERLU_REVISI, 1, $catatanRevisi, $t2->copy()->addHours(3));
        }

        // Demo 3: Nota Dinas menunggu Paraf Koordinator Sekretariat (siap didemokan oleh Koorsek)
        $perihalNota = 'Usulan Fasilitasi Rapat Harmonisasi Kajian Hukum Pengawasan Pemilu';
        if ($stafHps && $kordivHps && !SuratKeluarDraft::where('perihal', $perihalNota)->exists()) {
            $t3 = $now->copy()->subHours(18);
            $draftNota = SuratKeluarDraft::create([
                'draft_id' => (string) Str::uuid(),
                'disposisi_id' => null,
                'klasifikasi_id' => $klHk->id,
                'divisi_id' => $stafHps->divisi_id,
                'pembuat_id' => $stafHps->user_id,
                'jenis_naskah' => SuratKeluarDraft::JENIS_NOTA_DINAS,
                'sifat' => SuratKeluarDraft::SIFAT_BIASA,
                'tujuan_penerima' => 'Ketua Bawaslu Kota Cimahi',
                'alamat_tujuan' => 'Kantor Bawaslu Kota Cimahi',
                'perihal' => $perihalNota,
                'lampiran' => '1 (satu) berkas kerangka acuan kerja',
                'tanggal_surat' => $now->toDateString(),
                'isi_surat' => "Sehubungan dengan persiapan penyusunan telaah hukum atas regulasi teknis pengawasan tahun berjalan, Divisi Hukum dan Penyelesaian Sengketa mengusulkan fasilitasi rapat harmonisasi kajian hukum lintas divisi.\n\nMohon kiranya arahan dan persetujuan Bapak Ketua Bawaslu Kota Cimahi serta dukungan fasilitas kesekretariatan untuk pelaksanaan kegiatan dimaksud.",
                'tembusan' => 'Koordinator Sekretariat Bawaslu Kota Cimahi',
                'meta_surat' => null,
                'status' => SuratKeluarDraft::STATUS_MENUNGGU_PARAF_KOORSEK,
                'versi_revisi' => 1,
                'current_reviewer_id' => $koorsek->user_id,
                'created_at' => $t3,
                'updated_at' => $t3->copy()->addHours(2),
            ]);

            $this->insertRiwayatParaf($draftNota->draft_id, $stafHps->user_id, RiwayatParafSurat::AKSI_BUAT_DRAFT, null, SuratKeluarDraft::STATUS_DRAFT, 1, 'Draft Nota Dinas dibuat oleh Staf HPS.', $t3);
            $this->insertRiwayatParaf($draftNota->draft_id, $stafHps->user_id, RiwayatParafSurat::AKSI_AJUKAN_PARAF, SuratKeluarDraft::STATUS_DRAFT, SuratKeluarDraft::STATUS_MENUNGGU_PARAF_KADIV, 1, 'Diajukan kepada Kordiv HPS.', $t3->copy()->addMinutes(30));
            $this->insertRiwayatParaf($draftNota->draft_id, $kordivHps->user_id, RiwayatParafSurat::AKSI_PARAF_KADIV, SuratKeluarDraft::STATUS_MENUNGGU_PARAF_KADIV, SuratKeluarDraft::STATUS_MENUNGGU_PARAF_KOORSEK, 1, 'Substansi kajian hukum telah diperiksa dan disetujui. Diteruskan untuk paraf Koordinator Sekretariat.', $t3->copy()->addHours(2));
        }

        // Demo 4: Surat Balasan TERBIT_TERVERIFIKASI terhubung ke Disposisi sm1 & E-Arsip ber-QR SHA-256
        $demoNomorResmi = '001/PM.00.02/K.JB-24/12/2026';
        $existingPublished = SuratKeluarDraft::where('nomor_surat_resmi', $demoNomorResmi)->first();
        if (!$existingPublished) {
            $dispTerkait = DisposisiSurat::where('arsip_id', $sm1->id)
                ->whereNotNull('parent_id')
                ->first() ?? DisposisiSurat::where('arsip_id', $sm1->id)->first();

            $tPubBase = $now->copy()->subDays(2);
            $publishedAt = $now->copy()->subDay();
            $qrToken = self::DEMO_SURAT_KELUAR_QR_TOKEN;

            // Buat berkas PDF sumber dan lakukan stamping QR-Code Kriptografis SHA-256 secara nyata
            $rawRelPath = 'arsip/surat-keluar/demo_001_PM_00_02_raw.pdf';
            $signedRelPath = 'arsip/signed/demo_001_PM_00_02_signed.pdf';
            $perihalBalasan = 'Penyampaian Laporan Kehadiran dan Rekapitulasi Sinkronisasi Data Pengawasan Kota Cimahi';

            Storage::disk('public')->put(
                $rawRelPath,
                $this->generateRealPdfBinary(
                    'SURAT BALASAN RESMI — ' . $demoNomorResmi,
                    "Perihal: {$perihalBalasan}\nKepada Yth: Bawaslu Provinsi Jawa Barat\nRujukan Surat: {$sm1->no_surat}\n\nMenindaklanjuti surat Bawaslu Provinsi Jawa Barat nomor {$sm1->no_surat}, bersama ini kami sampaikan bahwa Bawaslu Kota Cimahi telah menghadiri rapat koordinasi dan menyelesaikan sinkronisasi data pengawasan pemilu tingkat Kota Cimahi."
                )
            );

            $arsipBalasan = Arsip::where('no_surat', $demoNomorResmi)->first();
            if (!$arsipBalasan) {
                $arsipPayload = [
                    'id' => (string) Str::uuid(),
                    'divisi_id' => $stafDatin->divisi_id,
                    'created_by' => $stafDatin->user_id,
                    'no_surat' => $demoNomorResmi,
                    'tgl_surat' => $publishedAt->toDateString(),
                    'perihal' => $perihalBalasan,
                    'kategori' => 'Surat Keluar',
                    'klasifikasi' => 'Penting',
                    'file_path' => $rawRelPath,
                    'version' => 'v1.0',
                    'is_locked' => true,
                    'is_deleted' => false,
                    'created_at' => $publishedAt,
                ];
                if (Schema::hasColumn('arsip_dokumen', 'pengirim')) {
                    $arsipPayload['pengirim'] = 'Bawaslu Kota Cimahi';
                }
                $arsipBalasan = Arsip::create($arsipPayload);
            }

            $frontendBase = rtrim((string) config('app.frontend_url', 'http://localhost:4200'), '/');
            $verifyUrl = $frontendBase . '/verify-doc/' . $qrToken;
            $signedAtWib = $publishedAt->copy()->timezone('Asia/Jakarta')->format('d/m/Y H:i:s') . ' WIB';

            $stampResult = app(WatermarkService::class)->applyCryptographicQrStamp(
                Storage::disk('public')->path($rawRelPath),
                $verifyUrl,
                [
                    'no_surat' => $demoNomorResmi,
                    'kategori' => 'Surat Keluar',
                    'signed_by_name' => $ketua->getDisplayName(),
                    'signed_by_role' => $ketua->role,
                    'signed_at_wib' => $signedAtWib,
                    'token' => $qrToken,
                ]
            );

            Storage::disk('public')->put($signedRelPath, $stampResult['pdf_binary']);

            $arsipBalasan->update([
                'document_hash' => $stampResult['document_hash'],
                'qr_verification_token' => $qrToken,
                'signed_at' => $publishedAt,
                'signed_by_id' => $ketua->user_id,
                'signed_file_url' => $signedRelPath,
                'is_locked' => true,
            ]);

            QrVerifikasiDokumen::updateOrCreate(
                ['qr_verification_token' => $qrToken],
                [
                    'id' => (string) Str::uuid(),
                    'arsip_id' => $arsipBalasan->id,
                    'jenis_dokumen' => 'Surat Keluar',
                    'document_hash' => $stampResult['document_hash'],
                    'signed_file_path' => $signedRelPath,
                    'signed_by_id' => $ketua->user_id,
                    'signed_at' => $publishedAt,
                    'verified_count' => 0,
                    'is_active' => true,
                    'metadata' => [
                        'no_surat' => $demoNomorResmi,
                        'perihal' => $perihalBalasan,
                        'tgl_surat' => $publishedAt->toDateString(),
                        'kategori' => 'Surat Keluar',
                        'klasifikasi' => 'Penting',
                        'pengirim' => 'Bawaslu Kota Cimahi',
                        'divisi' => 'Divisi Penanganan Pelanggaran & Data Informasi',
                    ],
                ]
            );

            $draftPublished = SuratKeluarDraft::create([
                'draft_id' => (string) Str::uuid(),
                'disposisi_id' => $dispTerkait?->id,
                'klasifikasi_id' => $klPm->id,
                'divisi_id' => $stafDatin->divisi_id,
                'pembuat_id' => $stafDatin->user_id,
                'jenis_naskah' => SuratKeluarDraft::JENIS_SURAT_BALASAN,
                'sifat' => SuratKeluarDraft::SIFAT_PENTING,
                'tujuan_penerima' => 'Ketua Bawaslu Provinsi Jawa Barat',
                'alamat_tujuan' => 'Jl. Turangga No. 25, Lengkong, Kota Bandung, Jawa Barat',
                'perihal' => $perihalBalasan,
                'lampiran' => '1 (satu) berkas notulensi & rekapitulasi data',
                'tanggal_surat' => $publishedAt->toDateString(),
                'isi_surat' => "Menindaklanjuti surat Bawaslu Provinsi Jawa Barat nomor {$sm1->no_surat} perihal {$sm1->perihal}, dengan hormat kami sampaikan bahwa jajaran Bawaslu Kota Cimahi telah mengikuti rapat koordinasi dimaksud dan menyelesaikan sinkronisasi rekapitulasi data pengawasan tingkat Kota Cimahi.\n\nBersama surat ini kami lampirkan laporan ringkas dan berita acara sinkronisasi data dimaksud sebagai bahan evaluasi tingkat provinsi. Demikian disampaikan, atas perhatiannya diucapkan terima kasih.",
                'tembusan' => "1. Koordinator Divisi Data dan Informasi Bawaslu Provinsi Jawa Barat\n2. Arsip Bawaslu Kota Cimahi",
                'meta_surat' => [
                    'nomor_surat_rujukan' => $sm1->no_surat,
                    'tanggal_surat_rujukan' => $sm1->tgl_surat,
                ],
                'status' => SuratKeluarDraft::STATUS_TERBIT_TERVERIFIKASI,
                'versi_revisi' => 1,
                'current_reviewer_id' => null,
                'nomor_surat_resmi' => $demoNomorResmi,
                'arsip_id' => $arsipBalasan->id,
                'signed_file_path' => $signedRelPath,
                'published_at' => $publishedAt,
                'created_at' => $tPubBase,
                'updated_at' => $publishedAt,
            ]);

            $this->insertRiwayatParaf($draftPublished->draft_id, $stafDatin->user_id, RiwayatParafSurat::AKSI_BUAT_DRAFT, null, SuratKeluarDraft::STATUS_DRAFT, 1, 'Draft surat balasan dibuat berdasarkan disposisi surat ' . $sm1->no_surat . '.', $tPubBase);
            $this->insertRiwayatParaf($draftPublished->draft_id, $stafDatin->user_id, RiwayatParafSurat::AKSI_AJUKAN_PARAF, SuratKeluarDraft::STATUS_DRAFT, SuratKeluarDraft::STATUS_MENUNGGU_PARAF_KADIV, 1, 'Diajukan untuk paraf Kordiv PP Datin.', $tPubBase->copy()->addHour());
            $this->insertRiwayatParaf($draftPublished->draft_id, $kordivDatin->user_id, RiwayatParafSurat::AKSI_PARAF_KADIV, SuratKeluarDraft::STATUS_MENUNGGU_PARAF_KADIV, SuratKeluarDraft::STATUS_MENUNGGU_PARAF_KOORSEK, 1, 'Paraf Kordiv PP Datin — isi teknis dan data sinkronisasi sudah sesuai.', $tPubBase->copy()->addHours(4));
            $this->insertRiwayatParaf($draftPublished->draft_id, $koorsek->user_id, RiwayatParafSurat::AKSI_PARAF_KOORSEK, SuratKeluarDraft::STATUS_MENUNGGU_PARAF_KOORSEK, SuratKeluarDraft::STATUS_MENUNGGU_PERSETUJUAN_KETUA, 1, 'Paraf Koordinator Sekretariat — format tata naskah dinas Perbawaslu 11/2020 sudah lengkap.', $tPubBase->copy()->addHours(8));
            $this->insertRiwayatParaf($draftPublished->draft_id, $ketua->user_id, RiwayatParafSurat::AKSI_SETUJUI_TERBITKAN, SuratKeluarDraft::STATUS_MENUNGGU_PERSETUJUAN_KETUA, SuratKeluarDraft::STATUS_TERBIT_TERVERIFIKASI, 1, "Disetujui & diterbitkan resmi dengan nomor {$demoNomorResmi} dan segel QR-Code SHA-256.", $publishedAt);

            // Sinkronkan counter penomoran tahun 2026 agar surat dinas berikutnya mulai dari 002
            $counter = NomorSuratCounter::where('tahun', 2026)
                ->where('jenis_naskah', 'SURAT_DINAS')
                ->first();
            if (!$counter) {
                NomorSuratCounter::create([
                    'id' => (string) Str::uuid(),
                    'tahun' => 2026,
                    'jenis_naskah' => 'SURAT_DINAS',
                    'last_number' => 1,
                ]);
            } elseif ($counter->last_number < 1) {
                $counter->update(['last_number' => 1]);
            }

            $this->ensureAuditLog(
                $ketua->user_id,
                'PUBLISH_SURAT_KELUAR',
                'surat_keluar:' . $draftPublished->draft_id,
                sprintf('Penerbitan surat keluar resmi %s & pengesahan QR SHA-256 (Token: %s)', $demoNomorResmi, $qrToken),
                $publishedAt
            );
        }
    }

    /**
     * Helper menyisipkan entri riwayat paraf surat secara langsung pada seeder demo.
     */
    protected function insertRiwayatParaf(
        string $draftId,
        string $actorId,
        string $aksi,
        ?string $statusLama,
        string $statusBaru,
        int $versiRevisi,
        string $catatan,
        Carbon $timestamp
    ): void {
        RiwayatParafSurat::create([
            'id' => (string) Str::uuid(),
            'draft_id' => $draftId,
            'actor_id' => $actorId,
            'aksi' => $aksi,
            'status_lama' => $statusLama,
            'status_baru' => $statusBaru,
            'versi_revisi' => $versiRevisi,
            'catatan' => $catatan,
            'created_at' => $timestamp,
        ]);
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
