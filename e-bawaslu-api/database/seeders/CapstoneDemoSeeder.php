<?php

namespace Database\Seeders;

use App\Models\AgendaRapat;
use App\Models\Arsip;
use App\Models\AuditLog;
use App\Models\DisposisiSurat;
use App\Models\KodeKlasifikasiSurat;
use App\Models\NomorSuratCounter;
use App\Models\NotulensiRapat;
use App\Models\PesertaRapat;
use App\Models\QrVerifikasiDokumen;
use App\Models\RapatActionItem;
use App\Models\RiwayatDisposisi;
use App\Models\RiwayatParafSurat;
use App\Models\SuratKeluarDraft;
use App\Models\User;
use App\Services\NaskahDinasPdfService;
use App\Services\NotulensiPdfService;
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
    // Token verifikasi publik deterministik untuk Surat Undangan terbit Opsi 1 (siap konversi 1-klik ke Rapat)
    public const DEMO_UNDANGAN_QR_TOKEN = '11111111-2222-4333-8444-555555555553';
    // Token verifikasi publik deterministik untuk Notulensi Rapat Resmi terverifikasi QR SHA-256 (Opsi 4)
    public const DEMO_NOTULENSI_QR_TOKEN = '11111111-2222-4333-8444-555555555554';

    public function run(): void
    {
        // 1. Pastikan master divisi, wilayah TPS, dan seluruh akun peran standar sudah tersedia
        $this->call(DatabaseSeeder::class);

        $now = Carbon::now();

        // 2. Pastikan akun kunci tiap peran memiliki nomor WhatsApp dummy unik & nama tampilan lengkap
        $demoContacts = [
            'superadmin@cimahi.bawaslu.go.id' => ['wa' => '081290000001', 'name' => 'Super Admin IT Bawaslu'],
            'ketua@cimahi.bawaslu.go.id' => ['wa' => '081290000002', 'name' => 'Fathir Rizka Latif, S.H.'],
            'kasek@cimahi.bawaslu.go.id' => ['wa' => '081290000003', 'name' => 'Sita Dewanur Nugroho, S.STP., M.Si.'],
            'zaenal.ghazali@cimahi.bawaslu.go.id' => ['wa' => '081290000004', 'name' => 'Zaenal Ghazali, S.Pd.I., M.I.Pol.'],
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

        // 10. Seed Modul Opsi 4: Agenda Rapat, Daftar Hadir, E-Notulensi QR SHA-256, & Action Item Tracker
        if (
            Schema::hasTable('agenda_rapat')
            && Schema::hasTable('peserta_rapat')
            && Schema::hasTable('notulensi_rapat')
            && Schema::hasTable('rapat_action_items')
        ) {
            $this->seedDemoRapatNotulensi($now, $sm1);
        }

        if ($this->command) {
            $this->command->info('CapstoneDemoSeeder selesai (idempotent) — data demo E-Disposisi, E-Surat Keluar, Agenda Rapat & QR Verifikasi SHA-256 siap digunakan!');
            $this->command->line(' -> Token QR Demo Publik (Arsip)        : ' . self::DEMO_SIGNED_QR_TOKEN);
            $this->command->line(' -> Token QR Demo Publik (E-Drafting)   : ' . self::DEMO_SURAT_KELUAR_QR_TOKEN);
            $this->command->line(' -> Token QR Demo Publik (Undangan)     : ' . self::DEMO_UNDANGAN_QR_TOKEN);
            $this->command->line(' -> Token QR Demo Publik (E-Notulensi)  : ' . self::DEMO_NOTULENSI_QR_TOKEN);
            $this->command->line(' -> URL Verifikasi Publik (Notulensi)   : ' . rtrim((string) config('app.frontend_url', 'http://localhost:4200'), '/') . '/verify-doc/' . self::DEMO_NOTULENSI_QR_TOKEN);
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

            // Buat berkas PDF sumber berkop dinas resmi (DomPDF) lalu bubuhi segel QR-Code Kriptografis SHA-256
            $rawRelPath = 'arsip/surat-keluar/demo_001_PM_00_02_raw.pdf';
            $signedRelPath = 'arsip/signed/demo_001_PM_00_02_signed.pdf';
            $perihalBalasan = 'Penyampaian Laporan Kehadiran dan Rekapitulasi Sinkronisasi Data Pengawasan Kota Cimahi';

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
                'published_at' => $publishedAt,
                'created_at' => $tPubBase,
                'updated_at' => $publishedAt,
            ]);

            $this->insertRiwayatParaf($draftPublished->draft_id, $stafDatin->user_id, RiwayatParafSurat::AKSI_BUAT_DRAFT, null, SuratKeluarDraft::STATUS_DRAFT, 1, 'Draft surat balasan dibuat berdasarkan disposisi surat ' . $sm1->no_surat . '.', $tPubBase);
            $this->insertRiwayatParaf($draftPublished->draft_id, $stafDatin->user_id, RiwayatParafSurat::AKSI_AJUKAN_PARAF, SuratKeluarDraft::STATUS_DRAFT, SuratKeluarDraft::STATUS_MENUNGGU_PARAF_KADIV, 1, 'Diajukan untuk paraf Kordiv PP Datin.', $tPubBase->copy()->addHour());
            $this->insertRiwayatParaf($draftPublished->draft_id, $kordivDatin->user_id, RiwayatParafSurat::AKSI_PARAF_KADIV, SuratKeluarDraft::STATUS_MENUNGGU_PARAF_KADIV, SuratKeluarDraft::STATUS_MENUNGGU_PARAF_KOORSEK, 1, 'Paraf Kordiv PP Datin — isi teknis dan data sinkronisasi sudah sesuai.', $tPubBase->copy()->addHours(4));
            $this->insertRiwayatParaf($draftPublished->draft_id, $koorsek->user_id, RiwayatParafSurat::AKSI_PARAF_KOORSEK, SuratKeluarDraft::STATUS_MENUNGGU_PARAF_KOORSEK, SuratKeluarDraft::STATUS_MENUNGGU_PERSETUJUAN_KETUA, 1, 'Paraf Koordinator Sekretariat — format tata naskah dinas Perbawaslu 11/2020 sudah lengkap.', $tPubBase->copy()->addHours(8));
            $this->insertRiwayatParaf($draftPublished->draft_id, $ketua->user_id, RiwayatParafSurat::AKSI_SETUJUI_TERBITKAN, SuratKeluarDraft::STATUS_MENUNGGU_PERSETUJUAN_KETUA, SuratKeluarDraft::STATUS_TERBIT_TERVERIFIKASI, 1, "Disetujui & diterbitkan resmi dengan nomor {$demoNomorResmi} dan segel QR-Code SHA-256.", $publishedAt);

            $draftPublished->load(['klasifikasi', 'divisi', 'pembuat', 'riwayatParaf.actor']);
            $officialRawPdf = app(NaskahDinasPdfService::class)->renderOfficialPdf($draftPublished, $demoNomorResmi, $ketua, $publishedAt);
            Storage::disk('public')->put($rawRelPath, $officialRawPdf);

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
                'file_path' => $rawRelPath,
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

            $draftPublished->update([
                'arsip_id' => $arsipBalasan->id,
                'signed_file_path' => $signedRelPath,
            ]);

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

        // Demo 5: Surat Undangan TERBIT_TERVERIFIKASI (siap terhubung / dikonversi 1-klik ke Modul Agenda Rapat Opsi 4)
        $demoNomorUndangan = '002/TI.00.00/K.JB-24/12/2026';
        if (!SuratKeluarDraft::where('nomor_surat_resmi', $demoNomorUndangan)->exists()) {
            $tUndBase = $now->copy()->subDays(2);
            $undPublishedAt = $now->copy()->subHours(16);
            $qrTokenUnd = self::DEMO_UNDANGAN_QR_TOKEN;
            $rawRelUnd = 'arsip/surat-keluar/demo_002_TI_undangan_raw.pdf';
            $signedRelUnd = 'arsip/signed/demo_002_TI_undangan_signed.pdf';
            $perihalUndTerbit = 'Undangan Rapat Koordinasi Evaluasi Sistem Pelaporan Digital e-Office Bawaslu Kota Cimahi';

            $draftUndTerbit = SuratKeluarDraft::create([
                'draft_id' => (string) Str::uuid(),
                'disposisi_id' => null,
                'klasifikasi_id' => $klTi->id,
                'divisi_id' => $stafDatin->divisi_id,
                'pembuat_id' => $stafDatin->user_id,
                'jenis_naskah' => SuratKeluarDraft::JENIS_SURAT_UNDANGAN,
                'sifat' => SuratKeluarDraft::SIFAT_PENTING,
                'tujuan_penerima' => 'Seluruh Komisioner, Koordinator Sekretariat, dan Staf Divisi Bawaslu Kota Cimahi',
                'alamat_tujuan' => 'Kantor Bawaslu Kota Cimahi, Jl. Babakan No. 37',
                'perihal' => $perihalUndTerbit,
                'lampiran' => '1 (satu) berkas agenda rapat',
                'tanggal_surat' => $undPublishedAt->toDateString(),
                'isi_surat' => "Sehubungan dengan evaluasi implementasi tata naskah dinas elektronik dan integrasi verifikasi QR-Code SHA-256 pada Bawaslu e-Office Kota Cimahi, kami mengundang Bapak/Ibu untuk menghadiri rapat koordinasi teknis bersama perwakilan KPU Kota Cimahi.\n\nAtas kehadiran dan partisipasi Bapak/Ibu tepat waktu, kami ucapkan terima kasih.",
                'tembusan' => "1. Ketua Bawaslu Kota Cimahi\n2. Arsip Sekretariat Bawaslu Kota Cimahi",
                'meta_surat' => [
                    'hari_tanggal' => $now->copy()->addDays(2)->toDateString(),
                    'waktu_mulai' => '09:30',
                    'waktu_selesai' => '12:00',
                    'tempat' => 'Ruang Rapat Pleno Lt. 2 Kantor Bawaslu Kota Cimahi',
                    'acara' => 'Evaluasi Implementasi e-Office, Integrasi E-Disposisi, dan Persiapan Sinkronisasi Data Pengawasan',
                ],
                'status' => SuratKeluarDraft::STATUS_TERBIT_TERVERIFIKASI,
                'versi_revisi' => 1,
                'current_reviewer_id' => null,
                'nomor_surat_resmi' => $demoNomorUndangan,
                'published_at' => $undPublishedAt,
                'created_at' => $tUndBase,
                'updated_at' => $undPublishedAt,
            ]);

            $this->insertRiwayatParaf($draftUndTerbit->draft_id, $stafDatin->user_id, RiwayatParafSurat::AKSI_BUAT_DRAFT, null, SuratKeluarDraft::STATUS_DRAFT, 1, 'Draft surat undangan rapat koordinasi dibuat.', $tUndBase);
            $this->insertRiwayatParaf($draftUndTerbit->draft_id, $stafDatin->user_id, RiwayatParafSurat::AKSI_AJUKAN_PARAF, SuratKeluarDraft::STATUS_DRAFT, SuratKeluarDraft::STATUS_MENUNGGU_PARAF_KADIV, 1, 'Diajukan untuk paraf Kordiv PP Datin.', $tUndBase->copy()->addMinutes(30));
            $this->insertRiwayatParaf($draftUndTerbit->draft_id, $kordivDatin->user_id, RiwayatParafSurat::AKSI_PARAF_KADIV, SuratKeluarDraft::STATUS_MENUNGGU_PARAF_KADIV, SuratKeluarDraft::STATUS_MENUNGGU_PARAF_KOORSEK, 1, 'Disetujui Kordiv PP Datin.', $tUndBase->copy()->addHours(2));
            $this->insertRiwayatParaf($draftUndTerbit->draft_id, $koorsek->user_id, RiwayatParafSurat::AKSI_PARAF_KOORSEK, SuratKeluarDraft::STATUS_MENUNGGU_PARAF_KOORSEK, SuratKeluarDraft::STATUS_MENUNGGU_PERSETUJUAN_KETUA, 1, 'Format surat undangan sesuai Perbawaslu 11/2020.', $tUndBase->copy()->addHours(5));
            $this->insertRiwayatParaf($draftUndTerbit->draft_id, $ketua->user_id, RiwayatParafSurat::AKSI_SETUJUI_TERBITKAN, SuratKeluarDraft::STATUS_MENUNGGU_PERSETUJUAN_KETUA, SuratKeluarDraft::STATUS_TERBIT_TERVERIFIKASI, 1, "Disetujui & diterbitkan resmi nomor {$demoNomorUndangan}.", $undPublishedAt);

            $draftUndTerbit->load(['klasifikasi', 'divisi', 'pembuat', 'riwayatParaf.actor']);
            $rawPdfUnd = app(NaskahDinasPdfService::class)->renderOfficialPdf($draftUndTerbit, $demoNomorUndangan, $ketua, $undPublishedAt);
            Storage::disk('public')->put($rawRelUnd, $rawPdfUnd);

            $arsipUnd = Arsip::where('no_surat', $demoNomorUndangan)->first();
            if (!$arsipUnd) {
                $arsipUndPayload = [
                    'id' => (string) Str::uuid(),
                    'divisi_id' => $stafDatin->divisi_id,
                    'created_by' => $stafDatin->user_id,
                    'no_surat' => $demoNomorUndangan,
                    'tgl_surat' => $undPublishedAt->toDateString(),
                    'perihal' => $perihalUndTerbit,
                    'kategori' => 'Surat Keluar',
                    'klasifikasi' => 'Penting',
                    'file_path' => $rawRelUnd,
                    'version' => 'v1.0',
                    'is_locked' => true,
                    'is_deleted' => false,
                    'created_at' => $undPublishedAt,
                ];
                if (Schema::hasColumn('arsip_dokumen', 'pengirim')) {
                    $arsipUndPayload['pengirim'] = 'Bawaslu Kota Cimahi';
                }
                $arsipUnd = Arsip::create($arsipUndPayload);
            }

            $frontendBase = rtrim((string) config('app.frontend_url', 'http://localhost:4200'), '/');
            $verifyUrlUnd = $frontendBase . '/verify-doc/' . $qrTokenUnd;
            $signedAtWibUnd = $undPublishedAt->copy()->timezone('Asia/Jakarta')->format('d/m/Y H:i:s') . ' WIB';

            $stampUnd = app(WatermarkService::class)->applyCryptographicQrStamp(
                Storage::disk('public')->path($rawRelUnd),
                $verifyUrlUnd,
                [
                    'no_surat' => $demoNomorUndangan,
                    'kategori' => 'Surat Keluar',
                    'signed_by_name' => $ketua->getDisplayName(),
                    'signed_by_role' => $ketua->role,
                    'signed_at_wib' => $signedAtWibUnd,
                    'token' => $qrTokenUnd,
                ]
            );
            Storage::disk('public')->put($signedRelUnd, $stampUnd['pdf_binary']);

            $arsipUnd->update([
                'file_path' => $rawRelUnd,
                'document_hash' => $stampUnd['document_hash'],
                'qr_verification_token' => $qrTokenUnd,
                'signed_at' => $undPublishedAt,
                'signed_by_id' => $ketua->user_id,
                'signed_file_url' => $signedRelUnd,
                'is_locked' => true,
            ]);

            QrVerifikasiDokumen::updateOrCreate(
                ['qr_verification_token' => $qrTokenUnd],
                [
                    'id' => (string) Str::uuid(),
                    'arsip_id' => $arsipUnd->id,
                    'jenis_dokumen' => 'Surat Keluar',
                    'document_hash' => $stampUnd['document_hash'],
                    'signed_file_path' => $signedRelUnd,
                    'signed_by_id' => $ketua->user_id,
                    'signed_at' => $undPublishedAt,
                    'verified_count' => 0,
                    'is_active' => true,
                    'metadata' => [
                        'no_surat' => $demoNomorUndangan,
                        'perihal' => $perihalUndTerbit,
                        'tgl_surat' => $undPublishedAt->toDateString(),
                        'kategori' => 'Surat Keluar',
                        'klasifikasi' => 'Penting',
                        'pengirim' => 'Bawaslu Kota Cimahi',
                        'divisi' => 'Divisi Penanganan Pelanggaran & Data Informasi',
                    ],
                ]
            );

            $draftUndTerbit->update([
                'arsip_id' => $arsipUnd->id,
                'signed_file_path' => $signedRelUnd,
            ]);

            // Sinkronkan counter penomoran tahun 2026 agar surat dinas berikutnya mulai dari 003
            $counterUnd = NomorSuratCounter::where('tahun', 2026)
                ->where('jenis_naskah', 'SURAT_DINAS')
                ->first();
            if ($counterUnd && $counterUnd->last_number < 2) {
                $counterUnd->update(['last_number' => 2]);
            }
        }
    }

    /**
     * Men-seed 3 agenda rapat realistis Bawaslu Kota Cimahi secara idempotent (Modul Opsi 4):
     * 1) Rapat TERJADWAL tertaut ke Surat Undangan Opsi 1 (peserta internal + eksternal).
     * 2) Rapat BERLANGSUNG dengan peserta hadir, draft notulensi, dan action items.
     * 3) Rapat SELESAI tertaut ke Disposisi dengan Notulensi FINAL_TERVERIFIKASI (+ Auto-QR SHA-256).
     */
    protected function seedDemoRapatNotulensi(Carbon $now, Arsip $sm1): void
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

        // 1. Rapat TERJADWAL tertaut ke Surat Undangan terbit Opsi 1 (peserta internal + eksternal)
        $judulRapat1 = 'Rapat Koordinasi Evaluasi Sistem Pelaporan Digital e-Office Bawaslu Kota Cimahi';
        if (!AgendaRapat::where('judul_rapat', $judulRapat1)->exists()) {
            $undanganTerbit = SuratKeluarDraft::where('jenis_naskah', SuratKeluarDraft::JENIS_SURAT_UNDANGAN)
                ->where('status', SuratKeluarDraft::STATUS_TERBIT_TERVERIFIKASI)
                ->first();

            $rapat1 = AgendaRapat::create([
                'rapat_id' => (string) Str::uuid(),
                'disposisi_id' => null,
                'surat_undangan_id' => $undanganTerbit?->draft_id,
                'divisi_id' => $stafDatin->divisi_id,
                'pembuat_id' => $stafDatin->user_id,
                'pimpinan_rapat_id' => $ketua->user_id,
                'notulis_id' => $stafDatin->user_id,
                'judul_rapat' => $judulRapat1,
                'nomor_undangan' => $undanganTerbit?->nomor_surat_resmi ?? '002/TI.00.00/K.JB-24/12/2026',
                'kategori_rapat' => AgendaRapat::KATEGORI_KOORDINASI_INTERNAL,
                'sifat' => AgendaRapat::SIFAT_PENTING,
                'tanggal_rapat' => $now->copy()->addDays(2)->toDateString(),
                'waktu_mulai' => '09:30',
                'waktu_selesai' => '12:00',
                'lokasi' => 'Ruang Rapat Pleno Lt. 2 Kantor Bawaslu Kota Cimahi',
                'tautan_daring' => 'https://meet.google.com/bawaslu-cimahi-rakor',
                'agenda_pembahasan' => "1. Evaluasi alur E-Disposisi & E-Surat Keluar Paraf Berjenjang.\n2. Uji coba verifikasi publik QR-Code SHA-256.\n3. Sinkronisasi jadwal pengawasan tahapan bersama mitra eksternal.",
                'status' => AgendaRapat::STATUS_TERJADWAL,
            ]);

            $this->seedPesertaInternal($rapat1->rapat_id, $ketua, PesertaRapat::PERAN_PIMPINAN, PesertaRapat::STATUS_BELUM_KONFIRMASI);
            $this->seedPesertaInternal($rapat1->rapat_id, $koorsek, PesertaRapat::PERAN_PESERTA, PesertaRapat::STATUS_BELUM_KONFIRMASI);
            $this->seedPesertaInternal($rapat1->rapat_id, $kordivDatin, PesertaRapat::PERAN_PESERTA, PesertaRapat::STATUS_BELUM_KONFIRMASI);
            $this->seedPesertaInternal($rapat1->rapat_id, $stafDatin, PesertaRapat::PERAN_NOTULIS, PesertaRapat::STATUS_HADIR, $now);

            // Peserta eksternal dari KPU Kota Cimahi
            PesertaRapat::create([
                'id' => (string) Str::uuid(),
                'rapat_id' => $rapat1->rapat_id,
                'user_id' => null,
                'nama_eksternal' => 'Drs. Hendra Kusuma, M.Si.',
                'instansi_eksternal' => 'KPU Kota Cimahi',
                'jabatan_peserta' => 'Kepala Divisi Perencanaan Data dan Informasi',
                'peran_rapat' => PesertaRapat::PERAN_NARASUMBER,
                'status_kehadiran' => PesertaRapat::STATUS_BELUM_KONFIRMASI,
            ]);
        }

        // 2. Rapat BERLANGSUNG (notulensi masih DRAFT) dengan peserta hadir & action items aktif
        $judulRapat2 = 'Rapat Pleno Mingguan Evaluasi Pengawasan Pemutakhiran Data Pemilih';
        if (!AgendaRapat::where('judul_rapat', $judulRapat2)->exists()) {
            $rapat2 = AgendaRapat::create([
                'rapat_id' => (string) Str::uuid(),
                'disposisi_id' => null,
                'surat_undangan_id' => null,
                'divisi_id' => $ketua->divisi_id,
                'pembuat_id' => $kordivDatin->user_id,
                'pimpinan_rapat_id' => $ketua->user_id,
                'notulis_id' => $stafDatin->user_id,
                'judul_rapat' => $judulRapat2,
                'nomor_undangan' => 'UND-PLENO/014/BAWASLU-CMH/2026',
                'kategori_rapat' => AgendaRapat::KATEGORI_PLENO,
                'sifat' => AgendaRapat::SIFAT_SEGERA,
                'tanggal_rapat' => $now->toDateString(),
                'waktu_mulai' => '13:30',
                'waktu_selesai' => '15:30',
                'lokasi' => 'Ruang Rapat Pleno Utama Bawaslu Kota Cimahi',
                'tautan_daring' => null,
                'agenda_pembahasan' => "1. Laporan progres uji petik data pemilih di 3 kecamatan.\n2. Pemetaan potensi kerawanan administrasi pemutakhiran data.\n3. Pembagian tugas tindak lanjut ke masing-masing divisi.",
                'status' => AgendaRapat::STATUS_BERLANGSUNG,
            ]);

            $this->seedPesertaInternal($rapat2->rapat_id, $ketua, PesertaRapat::PERAN_PIMPINAN, PesertaRapat::STATUS_HADIR, $now->copy()->subMinutes(45));
            $this->seedPesertaInternal($rapat2->rapat_id, $koorsek, PesertaRapat::PERAN_PESERTA, PesertaRapat::STATUS_HADIR, $now->copy()->subMinutes(40));
            $this->seedPesertaInternal($rapat2->rapat_id, $kordivDatin, PesertaRapat::PERAN_PESERTA, PesertaRapat::STATUS_HADIR, $now->copy()->subMinutes(38));
            if ($kordivHps) {
                $this->seedPesertaInternal($rapat2->rapat_id, $kordivHps, PesertaRapat::PERAN_PESERTA, PesertaRapat::STATUS_IZIN);
            }
            $this->seedPesertaInternal($rapat2->rapat_id, $stafDatin, PesertaRapat::PERAN_NOTULIS, PesertaRapat::STATUS_HADIR, $now->copy()->subMinutes(50));

            NotulensiRapat::create([
                'notulensi_id' => (string) Str::uuid(),
                'rapat_id' => $rapat2->rapat_id,
                'notulis_id' => $stafDatin->user_id,
                'ringkasan_pembahasan' => "Rapat dibuka oleh Ketua Bawaslu Kota Cimahi pukul 13:35 WIB. Kordiv PP Datin memaparkan capaian pengawasan uji petik di Kecamatan Cimahi Utara, Cimahi Tengah, dan Cimahi Selatan yang telah mencapai 86% target sampel.\n\nKoordinator Sekretariat menyampaikan dukungan operasional dan jadwal penerbitan surat saran perbaikan administrasi.",
                'keputusan_rapat' => "1. Menyelesaikan verifikasi silang daftar pemilih anomali di Kelurahan Cibabat dan Cipageran paling lambat H+3.\n2. Menerbitkan surat saran perbaikan resmi melalui Modul E-Surat Keluar kepada KPU Kota Cimahi.",
                'catatan_tambahan' => 'Draft notulensi sedang disempurnakan sambil menunggu masukan akhir Divisi HPS.',
                'status' => NotulensiRapat::STATUS_DRAFT,
            ]);

            RapatActionItem::create([
                'id' => (string) Str::uuid(),
                'rapat_id' => $rapat2->rapat_id,
                'pic_user_id' => $stafDatin->user_id,
                'uraian_tugas' => 'Kompilasi rekapitulasi uji petik data pemilih di 3 kecamatan dan unggah ke E-Arsip.',
                'batas_waktu' => $now->copy()->addDays(3)->toDateString(),
                'status' => RapatActionItem::STATUS_IN_PROGRESS,
                'catatan_hasil' => 'Data Kecamatan Cimahi Utara dan Tengah sudah masuk; menunggu 2 kelurahan Cimahi Selatan.',
            ]);

            RapatActionItem::create([
                'id' => (string) Str::uuid(),
                'rapat_id' => $rapat2->rapat_id,
                'pic_user_id' => $kordivDatin->user_id,
                'uraian_tugas' => 'Menyusun konsep Surat Saran Perbaikan kepada KPU Kota Cimahi melalui Modul E-Surat Keluar.',
                'batas_waktu' => $now->copy()->addDays(4)->toDateString(),
                'status' => RapatActionItem::STATUS_TODO,
            ]);
        }

        // 3. Rapat SELESAI tertaut ke Disposisi sm1 dengan Notulensi FINAL_TERVERIFIKASI (Auto-Arsip + QR SHA-256)
        $judulRapat3 = 'Rapat Tindak Lanjut Sinkronisasi Data Pengawasan Bawaslu Provinsi Jawa Barat';
        if (!AgendaRapat::where('judul_rapat', $judulRapat3)->exists()) {
            $dispTerkait = DisposisiSurat::where('arsip_id', $sm1->id)
                ->whereNotNull('parent_id')
                ->first() ?? DisposisiSurat::where('arsip_id', $sm1->id)->first();

            $tglRapat3 = $now->copy()->subDays(3);
            $finalizedAt = $now->copy()->subDays(2);
            $nomorNotulensi = 'NOT/001/BAWASLU-CMH/12/2026';

            $rapat3 = AgendaRapat::create([
                'rapat_id' => (string) Str::uuid(),
                'disposisi_id' => $dispTerkait?->id,
                'surat_undangan_id' => null,
                'divisi_id' => $stafDatin->divisi_id,
                'pembuat_id' => $kordivDatin->user_id,
                'pimpinan_rapat_id' => $kordivDatin->user_id,
                'notulis_id' => $stafDatin->user_id,
                'judul_rapat' => $judulRapat3,
                'nomor_undangan' => $sm1->no_surat,
                'kategori_rapat' => AgendaRapat::KATEGORI_KOORDINASI_INTERNAL,
                'sifat' => AgendaRapat::SIFAT_PENTING,
                'tanggal_rapat' => $tglRapat3->toDateString(),
                'waktu_mulai' => '10:00',
                'waktu_selesai' => '11:45',
                'lokasi' => 'Ruang Rapat Divisi PP Datin Lt. 1 Bawaslu Kota Cimahi',
                'tautan_daring' => null,
                'agenda_pembahasan' => "Menindaklanjuti disposisi surat {$sm1->no_surat} tentang sinkronisasi data pengawasan dan pelaporan sistem informasi ke Bawaslu Provinsi Jawa Barat.",
                'status' => AgendaRapat::STATUS_SELESAI,
                'created_at' => $tglRapat3->copy()->subHours(4),
                'updated_at' => $finalizedAt,
            ]);

            $this->seedPesertaInternal($rapat3->rapat_id, $kordivDatin, PesertaRapat::PERAN_PIMPINAN, PesertaRapat::STATUS_HADIR, $tglRapat3);
            $this->seedPesertaInternal($rapat3->rapat_id, $stafDatin, PesertaRapat::PERAN_NOTULIS, PesertaRapat::STATUS_HADIR, $tglRapat3);
            $this->seedPesertaInternal($rapat3->rapat_id, $koorsek, PesertaRapat::PERAN_PESERTA, PesertaRapat::STATUS_HADIR, $tglRapat3);
            if ($stafHps) {
                $this->seedPesertaInternal($rapat3->rapat_id, $stafHps, PesertaRapat::PERAN_PESERTA, PesertaRapat::STATUS_HADIR, $tglRapat3);
            }

            RapatActionItem::create([
                'id' => (string) Str::uuid(),
                'rapat_id' => $rapat3->rapat_id,
                'pic_user_id' => $stafDatin->user_id,
                'uraian_tugas' => 'Mengunggah matriks sinkronisasi data pengawasan Kota Cimahi ke portal Bawaslu Provinsi Jawa Barat.',
                'batas_waktu' => $tglRapat3->copy()->addDays(2)->toDateString(),
                'status' => RapatActionItem::STATUS_DONE,
                'catatan_hasil' => 'Sinkronisasi berhasil dilakukan 100% dan telah dikonfirmasi oleh admin provinsi.',
                'completed_at' => $finalizedAt,
            ]);

            $notulensi3 = NotulensiRapat::create([
                'notulensi_id' => (string) Str::uuid(),
                'rapat_id' => $rapat3->rapat_id,
                'notulis_id' => $stafDatin->user_id,
                'ringkasan_pembahasan' => "Rapat dipimpin oleh Kordiv PP Datin sebagai tindak lanjut langsung atas disposisi surat Bawaslu Provinsi Jawa Barat nomor {$sm1->no_surat}.\n\nTim teknis memeriksa seluruh format tabel data hasil pengawasan triwulan berjalan, menyelaraskan struktur klasifikasi arsip Perbawaslu 11/2020, serta memvalidasi kesiapan kanal verifikasi QR-Code SHA-256.",
                'keputusan_rapat' => "1. Menetapkan matriks final rekapitulasi data pengawasan Kota Cimahi untuk dikirimkan ke Bawaslu Provinsi Jawa Barat.\n2. Menerbitkan surat balasan resmi bernomor Perbawaslu dan melampirkan notulensi rapat terverifikasi QR sebagai bukti tindak lanjut disposisi.",
                'catatan_tambahan' => 'Notulensi ini telah disahkan dan tersimpan otomatis di E-Arsip Bawaslu Kota Cimahi.',
                'status' => NotulensiRapat::STATUS_FINAL_TERVERIFIKASI,
                'finalized_at' => $finalizedAt,
                'finalized_by_id' => $kordivDatin->user_id,
            ]);

            // Render PDF resmi Notulensi & Daftar Hadir lalu bubuhi segel QR-Code SHA-256
            $rawNotPath = 'arsip/notulensi/demo_notulensi_001_raw.pdf';
            $signedNotPath = 'arsip/signed/demo_notulensi_001_signed.pdf';
            $qrTokenNot = self::DEMO_NOTULENSI_QR_TOKEN;

            $rapat3->load(['divisi', 'pembuat', 'pimpinanRapat', 'notulis', 'peserta.user.divisi', 'notulensi.notulis', 'actionItems.pic', 'disposisi.arsip']);
            if (class_exists(NotulensiPdfService::class)) {
                $rawNotPdf = app(NotulensiPdfService::class)->renderOfficialPdf($rapat3, $notulensi3, $nomorNotulensi, $kordivDatin, $finalizedAt);
            } else {
                $rawNotPdf = $this->generateRealPdfBinary(
                    'NOTULENSI & DAFTAR HADIR RAPAT - ' . $nomorNotulensi,
                    "Judul Rapat: {$rapat3->judul_rapat}\nKeputusan:\n{$notulensi3->keputusan_rapat}"
                );
            }
            Storage::disk('public')->put($rawNotPath, $rawNotPdf);

            $arsipNot = Arsip::where('no_surat', $nomorNotulensi)->first();
            if (!$arsipNot) {
                $arsipNotPayload = [
                    'id' => (string) Str::uuid(),
                    'divisi_id' => $rapat3->divisi_id,
                    'created_by' => $stafDatin->user_id,
                    'no_surat' => $nomorNotulensi,
                    'tgl_surat' => $tglRapat3->toDateString(),
                    'perihal' => 'Notulensi Rapat: ' . $rapat3->judul_rapat,
                    'kategori' => 'Notulensi Rapat',
                    'klasifikasi' => 'Penting',
                    'file_path' => $rawNotPath,
                    'version' => 'v1.0',
                    'is_locked' => true,
                    'is_deleted' => false,
                    'created_at' => $finalizedAt,
                ];
                if (Schema::hasColumn('arsip_dokumen', 'pengirim')) {
                    $arsipNotPayload['pengirim'] = 'Bawaslu Kota Cimahi';
                }
                $arsipNot = Arsip::create($arsipNotPayload);
            }

            $frontendBase = rtrim((string) config('app.frontend_url', 'http://localhost:4200'), '/');
            $verifyUrlNot = $frontendBase . '/verify-doc/' . $qrTokenNot;
            $signedAtWibNot = $finalizedAt->copy()->timezone('Asia/Jakarta')->format('d/m/Y H:i:s') . ' WIB';

            $stampNot = app(WatermarkService::class)->applyCryptographicQrStamp(
                Storage::disk('public')->path($rawNotPath),
                $verifyUrlNot,
                [
                    'no_surat' => $nomorNotulensi,
                    'kategori' => 'Notulensi Rapat',
                    'signed_by_name' => $kordivDatin->getDisplayName(),
                    'signed_by_role' => $kordivDatin->role,
                    'signed_at_wib' => $signedAtWibNot,
                    'token' => $qrTokenNot,
                ]
            );
            Storage::disk('public')->put($signedNotPath, $stampNot['pdf_binary']);

            $arsipNot->update([
                'file_path' => $rawNotPath,
                'document_hash' => $stampNot['document_hash'],
                'qr_verification_token' => $qrTokenNot,
                'signed_at' => $finalizedAt,
                'signed_by_id' => $kordivDatin->user_id,
                'signed_file_url' => $signedNotPath,
                'is_locked' => true,
            ]);

            QrVerifikasiDokumen::updateOrCreate(
                ['qr_verification_token' => $qrTokenNot],
                [
                    'id' => (string) Str::uuid(),
                    'arsip_id' => $arsipNot->id,
                    'jenis_dokumen' => 'Notulensi Rapat',
                    'document_hash' => $stampNot['document_hash'],
                    'signed_file_path' => $signedNotPath,
                    'signed_by_id' => $kordivDatin->user_id,
                    'signed_at' => $finalizedAt,
                    'verified_count' => 0,
                    'is_active' => true,
                    'metadata' => [
                        'no_surat' => $nomorNotulensi,
                        'perihal' => 'Notulensi Rapat: ' . $rapat3->judul_rapat,
                        'tgl_surat' => $tglRapat3->toDateString(),
                        'kategori' => 'Notulensi Rapat',
                        'klasifikasi' => 'Penting',
                        'pengirim' => 'Bawaslu Kota Cimahi',
                        'divisi' => 'Divisi Penanganan Pelanggaran & Data Informasi',
                        'rapat_id' => $rapat3->rapat_id,
                    ],
                ]
            );

            $notulensi3->update([
                'arsip_id' => $arsipNot->id,
                'signed_file_path' => $signedNotPath,
            ]);

            $this->ensureAuditLog(
                $kordivDatin->user_id,
                'FINALIZE_NOTULENSI_RAPAT',
                'rapat:' . $rapat3->rapat_id,
                sprintf('Finalisasi Notulensi Rapat "%s" & pengesahan QR SHA-256 (Token: %s)', $rapat3->judul_rapat, $qrTokenNot),
                $finalizedAt
            );
        }
    }

    /**
     * Helper menambahkan peserta internal rapat pada seeder demo.
     */
    protected function seedPesertaInternal(
        string $rapatId,
        User $user,
        string $peran,
        string $statusKehadiran,
        ?Carbon $waktuHadir = null
    ): void {
        PesertaRapat::create([
            'id' => (string) Str::uuid(),
            'rapat_id' => $rapatId,
            'user_id' => $user->user_id,
            'jabatan_peserta' => $user->role,
            'peran_rapat' => $peran,
            'status_kehadiran' => $statusKehadiran,
            'waktu_hadir' => $statusKehadiran === PesertaRapat::STATUS_HADIR ? ($waktuHadir ?? Carbon::now()) : null,
        ]);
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
