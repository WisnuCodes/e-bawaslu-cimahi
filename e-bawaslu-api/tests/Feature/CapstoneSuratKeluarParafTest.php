<?php

namespace Tests\Feature;

use App\Models\Arsip;
use App\Models\AuditLog;
use App\Models\DisposisiSurat;
use App\Models\KodeKlasifikasiSurat;
use App\Models\QrVerifikasiDokumen;
use App\Models\RiwayatDisposisi;
use App\Models\RiwayatParafSurat;
use App\Models\SuratKeluarDraft;
use App\Models\User;
use Database\Seeders\CapstoneDemoSeeder;
use Database\Seeders\KodeKlasifikasiSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use LogicException;
use Tests\TestCase;

class CapstoneSuratKeluarParafTest extends TestCase
{
    use RefreshDatabase;

    protected string $divisiPlenoId;
    protected string $divisiSekretariatId;
    protected string $divisiDatinId;
    protected string $divisiHpsId;

    protected User $superAdmin;
    protected User $ketua;
    protected User $koorsek;
    protected User $kordivDatin;
    protected User $kordivHps;
    protected User $stafDatin;
    protected User $stafHps;
    protected User $tamuViewer;

    protected KodeKlasifikasiSurat $klPm;
    protected KodeKlasifikasiSurat $klKp;
    protected KodeKlasifikasiSurat $klOt;

    /**
     * Memuat seluruh migrasi yang kompatibel dengan SQLite in-memory termasuk tabel baru Modul Opsi 1.
     */
    protected function migrateFreshUsing(): array
    {
        return ['--path' => [
            'database/migrations/2026_08_24_200001_create_divisi_table.php',
            'database/migrations/2026_08_24_200002_create_users_table.php',
            'database/migrations/2026_08_24_200003_create_wilayah_tps_table.php',
            'database/migrations/2026_08_24_200005_create_presensi_wfh_table.php',
            'database/migrations/2026_08_24_200007_create_arsip_dokumen_table.php',
            'database/migrations/2026_08_24_200009_create_audit_log_trail_table.php',
            'database/migrations/2026_08_26_074350_add_advanced_fields_to_tables.php',
            'database/migrations/2026_08_26_164827_add_whatsapp_and_otp_to_users_table.php',
            'database/migrations/2026_08_31_210237_create_tahapan_table.php',
            'database/migrations/2026_09_01_000001_add_name_to_users_table.php',
            'database/migrations/2026_09_07_000001_add_lhp_metadata_to_arsip.php',
            'database/migrations/2026_09_07_000002_add_jenjang_pengawas_to_arsip.php',
            'database/migrations/2026_09_07_000003_add_observation_details_to_arsip.php',
            'database/migrations/2026_10_06_232919_add_pengirim_and_divisi_tujuan_to_arsip_dokumen_table.php',
            'database/migrations/2026_12_08_100001_create_disposisi_surat_table.php',
            'database/migrations/2026_12_08_100002_create_riwayat_disposisi_table.php',
            'database/migrations/2026_12_08_100003_add_qr_verification_columns_and_table.php',
            'database/migrations/2026_12_09_100001_add_reminder_columns_to_disposisi_surat_table.php',
            'database/migrations/2026_12_10_100001_create_kode_klasifikasi_surat_table.php',
            'database/migrations/2026_12_10_100002_create_surat_keluar_draft_table.php',
            'database/migrations/2026_12_10_100003_create_riwayat_paraf_surat_table.php',
        ]];
    }

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');

        $this->divisiPlenoId = (string) Str::uuid();
        $this->divisiSekretariatId = (string) Str::uuid();
        $this->divisiDatinId = (string) Str::uuid();
        $this->divisiHpsId = (string) Str::uuid();

        DB::table('divisi')->insert([
            ['divisi_id' => $this->divisiPlenoId, 'nama_divisi' => 'Pimpinan & Anggota Komisioner', 'created_at' => now()],
            ['divisi_id' => $this->divisiSekretariatId, 'nama_divisi' => 'Sekretariat & Tata Usaha', 'created_at' => now()],
            ['divisi_id' => $this->divisiDatinId, 'nama_divisi' => 'Divisi PP & Datin', 'created_at' => now()],
            ['divisi_id' => $this->divisiHpsId, 'nama_divisi' => 'Divisi Hukum & Penyelesaian Sengketa', 'created_at' => now()],
        ]);

        $this->superAdmin = $this->makeUser('Super Administrator', $this->divisiPlenoId, 'Super Admin IT', '08120000001');
        $this->ketua = $this->makeUser('Ketua Bawaslu', $this->divisiPlenoId, 'Fathir Rizka Latif', '08120000002');
        $this->koorsek = $this->makeUser('Koordinator Sekretariat', $this->divisiSekretariatId, 'Seta Dewa Nugroho', '08120000003');
        $this->kordivDatin = $this->makeUser('Kordiv PP Datin', $this->divisiDatinId, 'Zaenal Ginan', '08120000004');
        $this->kordivHps = $this->makeUser('Kordiv HPS', $this->divisiHpsId, 'Jusapuandy', '08120000005');
        $this->stafDatin = $this->makeUser('Staf PP Datin', $this->divisiDatinId, 'Jauhari', '08120000006');
        $this->stafHps = $this->makeUser('Staf HPS', $this->divisiHpsId, 'Nugraha Wahyu', '08120000007');
        $this->tamuViewer = $this->makeUser('Panwascam (Tamu)', $this->divisiDatinId, 'Tamu Viewer', '08120000008');

        (new KodeKlasifikasiSeeder())->run();
        $this->klPm = KodeKlasifikasiSurat::where('kode', 'PM.00.02')->firstOrFail();
        $this->klKp = KodeKlasifikasiSurat::where('kode', 'KP.01.00')->firstOrFail();
        $this->klOt = KodeKlasifikasiSurat::where('kode', 'OT.00.00')->firstOrFail();
    }

    protected function tearDown(): void
    {
        \Illuminate\Foundation\Testing\RefreshDatabaseState::$migrated = false;
        parent::tearDown();
    }

    protected function makeUser(string $role, string $divisiId, string $name, string $wa): User
    {
        $user = new User();
        $user->forceFill([
            'user_id' => (string) Str::uuid(),
            'divisi_id' => $divisiId,
            'username' => $name,
            'name' => $name,
            'email' => Str::slug($name) . '_' . Str::lower(Str::random(4)) . '@cimahi.bawaslu.go.id',
            'whatsapp_number' => $wa,
            'password_hash' => bcrypt('password'),
            'role' => $role,
            'status_aktif' => true,
            'created_at' => now(),
        ])->save();

        return $user;
    }

    protected function createSuratMasukAndDisposisi(User $penerima, string $sifat = 'PENTING'): DisposisiSurat
    {
        $pdf = new \FPDF();
        $pdf->AddPage();
        $pdf->SetFont('Arial', 'B', 12);
        $pdf->Cell(0, 8, 'SURAT MASUK UJI INTEGRASI', 0, 1, 'C');
        $filePath = 'arsip/' . Str::uuid() . '.pdf';
        Storage::disk('public')->put($filePath, $pdf->Output('S'));

        $arsip = Arsip::create([
            'id' => (string) Str::uuid(),
            'divisi_id' => $this->divisiDatinId,
            'created_by' => $this->ketua->user_id,
            'no_surat' => '077/SM/BAWASLU-JBR/2026',
            'tgl_surat' => '2026-12-05',
            'perihal' => 'Permintaan Laporan Pengawasan Pemutakhiran Data Pemilih',
            'kategori' => 'Surat Masuk',
            'pengirim' => 'Bawaslu Provinsi Jawa Barat',
            'klasifikasi' => $sifat === 'RAHASIA' ? 'Rahasia' : 'Penting',
            'file_path' => $filePath,
            'version' => 'v1.0',
            'is_locked' => false,
            'is_deleted' => false,
            'created_at' => now(),
        ]);

        return DisposisiSurat::create([
            'id' => (string) Str::uuid(),
            'arsip_id' => $arsip->id,
            'parent_id' => null,
            'pengirim_id' => $this->ketua->user_id,
            'penerima_id' => $penerima->user_id,
            'instruksi' => 'Segera susun surat balasan resmi dan laporkan hasilnya.',
            'sifat' => $sifat,
            'status' => DisposisiSurat::STATUS_IN_PROGRESS,
            'batas_waktu' => now()->addDays(2),
            'read_at' => now()->subHour(),
        ]);
    }

    /**
     * Skenario 1: Full Happy Path Bottom-Up Approval-to-Sign Workflow:
     * Disposisi -> Staf buat draft -> Preview PDF -> Ajukan -> Kordiv Revisi -> Staf Revisi (v2) & Ajukan Ulang ->
     * Kordiv Paraf -> Koorsek Paraf -> Ketua Terbitkan (+ Nomor Otomatis + Auto E-Arsip + Auto QR SHA-256) ->
     * Portal Publik Verifikasi + Tamper Check (Asli vs Modifikasi 1 Byte) + WA Non-Blocking + Selesaikan Disposisi.
     */
    public function test_full_bottom_up_workflow_dari_disposisi_revisi_paraf_terbit_auto_qr_dan_anti_tamper(): void
    {
        // Simulasikan gateway Fonnte error 500 -> seluruh transaksi database WAJIB tetap berhasil (non-blocking)
        Config::set('fonnte.api_token', 'dummy-test-token');
        Http::fake([
            'https://api.fonnte.com/*' => Http::response(['status' => false, 'reason' => 'Timeout simulated'], 500),
        ]);

        $disposisi = $this->createSuratMasukAndDisposisi($this->stafDatin);

        // 1. Staf PP Datin membuat draft Surat Balasan tertaut ke Disposisi
        $this->actingAs($this->stafDatin, 'api');
        $createRes = $this->postJson('/api/surat-keluar', [
            'disposisi_id' => $disposisi->id,
            'klasifikasi_id' => $this->klPm->id,
            'jenis_naskah' => 'SURAT_BALASAN',
            'sifat' => 'PENTING',
            'tujuan_penerima' => 'Ketua Bawaslu Provinsi Jawa Barat',
            'alamat_tujuan' => 'Jl. Turangga No. 25, Bandung',
            'perihal' => 'Balasan Laporan Pengawasan Pemutakhiran Data Pemilih Kota Cimahi',
            'lampiran' => '1 (satu) berkas',
            'tanggal_surat' => '2026-12-09',
            'isi_surat' => 'Menindaklanjuti surat Bawaslu Provinsi Jawa Barat, bersama ini kami sampaikan laporan hasil pengawasan pemutakhiran data pemilih di wilayah Kota Cimahi.',
            'tembusan' => 'Arsip Bawaslu Kota Cimahi',
        ])->assertCreated();

        $draftId = $createRes->json('data.draft_id');
        $this->assertEquals('DRAFT', $createRes->json('data.status'));
        $this->assertEquals(1, $createRes->json('data.versi_revisi'));
        $this->assertEquals('077/SM/BAWASLU-JBR/2026', $createRes->json('data.meta_surat.nomor_surat_rujukan'));
        $this->assertNull($createRes->json('data.nomor_surat_resmi'));

        // Uji pratinjau PDF draft sebelum terbit
        $previewRes = $this->get("/api/surat-keluar/{$draftId}/preview-pdf")->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $previewRes->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF-', $previewRes->getContent());

        // 2. Staf mengajukan paraf ke Kordiv PP Datin
        $ajukan1 = $this->postJson("/api/surat-keluar/{$draftId}/ajukan", [
            'reviewer_id' => $this->kordivDatin->user_id,
            'catatan' => 'Mohon telaah dan paraf Bapak Kordiv.',
        ])->assertOk();

        $this->assertEquals('MENUNGGU_PARAF_KADIV', $ajukan1->json('data.status'));
        $this->assertEquals($this->kordivDatin->user_id, $ajukan1->json('data.current_reviewer_id'));
        $this->assertFalse($ajukan1->json('meta.whatsapp_notified'));

        // 3. Kordiv PP Datin melihat badge antrean = 1, lalu mengembalikan untuk revisi
        $this->actingAs($this->kordivDatin, 'api');
        $this->getJson('/api/surat-keluar/summary')
            ->assertOk()
            ->assertJsonPath('data.menunggu_paraf_saya', 1)
            ->assertJsonPath('data.badge_count', 1);

        // Revisi tanpa catatan wajib ditolak 422
        $this->postJson("/api/surat-keluar/{$draftId}/revisi", ['catatan' => ''])->assertStatus(422);

        $revisiRes = $this->postJson("/api/surat-keluar/{$draftId}/revisi", [
            'catatan' => 'Mohon tambahkan rekap jumlah TPS hasil uji petik pada paragraf kedua.',
        ])->assertOk();
        $this->assertEquals('PERLU_REVISI', $revisiRes->json('data.status'));

        // 4. Staf melihat badge perlu_revisi_saya = 1, mengedit draft, dan mengajukan ulang -> versi naik menjadi v2
        $this->actingAs($this->stafDatin, 'api');
        $this->getJson('/api/surat-keluar/summary')
            ->assertOk()
            ->assertJsonPath('data.perlu_revisi_saya', 1)
            ->assertJsonPath('data.badge_count', 1);

        $this->putJson("/api/surat-keluar/{$draftId}", [
            'isi_surat' => "Menindaklanjuti surat Bawaslu Provinsi Jawa Barat, bersama ini kami sampaikan laporan hasil pengawasan pemutakhiran data pemilih di Kota Cimahi.\n\nTotal uji petik lapangan telah dilaksanakan pada 15 kelurahan dan 100% data telah terverifikasi secara akurat.",
        ])->assertOk();

        $ajukan2 = $this->postJson("/api/surat-keluar/{$draftId}/ajukan", [
            'reviewer_id' => $this->kordivDatin->user_id,
            'catatan' => 'Revisi sudah dilengkapi sesuai catatan Kordiv.',
        ])->assertOk();
        $this->assertEquals('MENUNGGU_PARAF_KADIV', $ajukan2->json('data.status'));
        $this->assertEquals(2, $ajukan2->json('data.versi_revisi'));

        // 5. Kordiv PP Datin memaraf -> diteruskan ke Koordinator Sekretariat
        $this->actingAs($this->kordivDatin, 'api');
        $parafKadiv = $this->postJson("/api/surat-keluar/{$draftId}/paraf", [
            'catatan' => 'Substansi teknis divisi sudah lengkap dan akurat.',
        ])->assertOk();
        $this->assertEquals('MENUNGGU_PARAF_KOORSEK', $parafKadiv->json('data.status'));
        $this->assertEquals($this->koorsek->user_id, $parafKadiv->json('data.current_reviewer_id'));

        // 6. Koordinator Sekretariat memaraf -> diteruskan ke Ketua Bawaslu
        $this->actingAs($this->koorsek, 'api');
        $this->getJson('/api/surat-keluar/summary')
            ->assertOk()
            ->assertJsonPath('data.menunggu_paraf_saya', 1);

        $parafKoorsek = $this->postJson("/api/surat-keluar/{$draftId}/paraf", [
            'catatan' => 'Tata naskah dinas sesuai Perbawaslu 11/2020.',
        ])->assertOk();
        $this->assertEquals('MENUNGGU_PERSETUJUAN_KETUA', $parafKoorsek->json('data.status'));
        $this->assertEquals($this->ketua->user_id, $parafKoorsek->json('data.current_reviewer_id'));

        // 7. Ketua Bawaslu menyetujui & menerbitkan surat secara atomik (+ Nomor Otomatis + E-Arsip + Auto QR SHA-256)
        $this->actingAs($this->ketua, 'api');
        $this->getJson('/api/surat-keluar/summary')
            ->assertOk()
            ->assertJsonPath('data.menunggu_paraf_saya', 1);

        $terbitRes = $this->postJson("/api/surat-keluar/{$draftId}/terbitkan", [
            'catatan' => 'Disetujui untuk diterbitkan dan segera dikirim.',
        ])->assertOk();

        $nomorResmi = $terbitRes->json('data.nomor_surat_resmi');
        $arsipId = $terbitRes->json('data.arsip_id');
        $qrToken = $terbitRes->json('meta.qr_verification_token');
        $docHash = $terbitRes->json('meta.document_hash');

        $this->assertEquals('TERBIT_TERVERIFIKASI', $terbitRes->json('data.status'));
        $this->assertEquals('001/PM.00.02/K.JB-24/12/2026', $nomorResmi);
        $this->assertNotEmpty($arsipId);
        $this->assertNotEmpty($qrToken);
        $this->assertEquals(64, strlen((string) $docHash));

        // Pastikan otomatis masuk ke arsip_dokumen (terkunci) & qr_verifikasi_dokumen
        $this->assertDatabaseHas('arsip_dokumen', [
            'id' => $arsipId,
            'no_surat' => $nomorResmi,
            'kategori' => 'Surat Keluar',
            'qr_verification_token' => $qrToken,
            'document_hash' => $docHash,
            'is_locked' => true,
        ]);
        $this->assertDatabaseHas('qr_verifikasi_dokumen', [
            'arsip_id' => $arsipId,
            'qr_verification_token' => $qrToken,
            'document_hash' => $docHash,
            'is_active' => true,
        ]);

        // Pastikan penerbitan surat balasan tercatat pada riwayat_disposisi & audit_log_trail
        $this->assertTrue(
            RiwayatDisposisi::where('disposisi_id', $disposisi->id)
                ->where('keterangan', 'like', "%{$nomorResmi}%")
                ->exists()
        );
        $this->assertDatabaseHas('audit_log_trail', [
            'action' => 'PUBLISH_SURAT_KELUAR',
            'target_entity' => 'surat_keluar:' . $draftId,
        ]);

        // 8. Unduh PDF terverifikasi QR utuh & uji Portal Verifikasi Publik + Anti-Tamper SHA-256 (Asli vs Tamper 1 Byte)
        $downloadRes = $this->get("/api/surat-keluar/{$draftId}/download-signed")->assertOk();
        $signedPdfBytes = file_get_contents($downloadRes->getFile()->getPathname());
        $this->assertEquals($docHash, hash('sha256', (string) $signedPdfBytes));

        // Portal publik tanpa login: GET /api/verify-doc/{token}
        $this->app['auth']->forgetGuards();
        $this->getJson("/api/verify-doc/{$qrToken}")
            ->assertOk()
            ->assertJsonPath('valid', true)
            ->assertJsonPath('status', 'VERIFIED')
            ->assertJsonPath('data.no_surat', $nomorResmi)
            ->assertJsonPath('data.document_hash', $docHash);

        // Uji Tamper Check: file asli -> IDENTIK
        $originalPdfUpload = UploadedFile::fake()->createWithContent('asli.pdf', (string) $signedPdfBytes);
        $this->post("/api/verify-doc/{$qrToken}/check-pdf", [
            'file_pdf' => $originalPdfUpload,
        ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('data.is_authentic', true)
            ->assertJsonPath('data.tamper_status', 'IDENTIK');

        // Uji Tamper Check: ubah 1 byte saja -> TERINDIKASI_MODIFIKASI
        $tamperedPdfUpload = UploadedFile::fake()->createWithContent('palsu.pdf', (string) $signedPdfBytes . ' ');
        $this->post("/api/verify-doc/{$qrToken}/check-pdf", [
            'file_pdf' => $tamperedPdfUpload,
        ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('data.is_authentic', false)
            ->assertJsonPath('data.tamper_status', 'TERINDIKASI_MODIFIKASI');

        // 9. Integrasi balik: Staf menyelesaikan Disposisi memakai surat balasan terbit sebagai bukti sah
        $this->actingAs($this->stafDatin, 'api');
        $dispDetail = $this->getJson("/api/disposisi/{$disposisi->id}")->assertOk();
        $this->assertEquals($draftId, $dispDetail->json('data.surat_balasan.0.draft_id'));
        $this->assertEquals($nomorResmi, $dispDetail->json('data.surat_balasan.0.nomor_surat_resmi'));

        $this->postJson("/api/disposisi/{$disposisi->id}/status", [
            'status' => 'COMPLETED',
            'laporan_tindak_lanjut' => 'Surat balasan resmi telah disetujui Ketua dan diterbitkan bernomor ' . $nomorResmi,
            'surat_keluar_draft_id' => $draftId,
        ])->assertOk()->assertJsonPath('data.status', 'COMPLETED');

        // Pastikan HTTP ke Fonnte tetap dipanggil (pengajuan + revisi + ajukan ulang + paraf kadiv + paraf koorsek + terbit = 6x)
        Http::assertSentCount(6);
    }

    /**
     * Skenario 2: Penomoran Otomatis Anti-Duplikat berurutan (001, 002, 003) & pemisahan bucket untuk ST/ND.
     */
    public function test_penomoran_otomatis_anti_duplikat_berurutan_dan_lintas_jenis_naskah(): void
    {
        // Pembantu cepat: buat oleh Koorsek -> langsung ke tahap Ketua -> Ketua terbitkan
        $publishFast = function (string $jenis, KodeKlasifikasiSurat $kl, string $perihal, ?array $meta = null): array {
            $this->actingAs($this->koorsek, 'api');
            $draftId = $this->postJson('/api/surat-keluar', [
                'klasifikasi_id' => $kl->id,
                'jenis_naskah' => $jenis,
                'sifat' => 'BIASA',
                'tujuan_penerima' => 'Instansi Tujuan Cimahi',
                'perihal' => $perihal,
                'tanggal_surat' => '2026-12-09',
                'isi_surat' => 'Isi naskah dinas percontohan untuk pengujian penomoran otomatis atomik Perbawaslu 11/2020.',
                'meta_surat' => $meta,
            ])->assertCreated()->json('data.draft_id');

            $this->postJson("/api/surat-keluar/{$draftId}/ajukan")
                ->assertOk()
                ->assertJsonPath('data.status', 'MENUNGGU_PERSETUJUAN_KETUA');

            $this->actingAs($this->ketua, 'api');
            return $this->postJson("/api/surat-keluar/{$draftId}/terbitkan")
                ->assertOk()
                ->json('data');
        };

        // 2 Surat Balasan berturut-turut pada klasifikasi & tahun sama -> 001 & 002 unik
        $s1 = $publishFast('SURAT_BALASAN', $this->klPm, 'Surat Balasan Pertama');
        $s2 = $publishFast('SURAT_BALASAN', $this->klPm, 'Surat Balasan Kedua');
        // 1 Surat Undangan berbagi bucket SURAT_DINAS agar tidak bentrok -> 003
        $s3 = $publishFast('SURAT_UNDANGAN', $this->klPm, 'Undangan Rapat Pleno', [
            'hari_tanggal' => '2026-12-15',
            'waktu_mulai' => '09:00',
            'waktu_selesai' => '11:30',
            'tempat' => 'Ruang Pleno Bawaslu Cimahi',
            'acara' => 'Rapat Pleno Evaluasi Pengawasan',
        ]);
        // Surat Tugas -> bucket SURAT_TUGAS -> 001/ST/...
        $st = $publishFast('SURAT_TUGAS', $this->klKp, 'Surat Tugas Uji Petik Lapangan', [
            'dasar_tugas' => 'UU No. 7 Tahun 2017',
            'daftar_pegawai_ditugaskan' => [
                ['nama' => 'Jauhari, S.Kom., M.M.', 'jabatan' => 'Staf PP Datin', 'nip' => '-'],
            ],
            'tanggal_mulai' => '2026-12-12',
            'tanggal_selesai' => '2026-12-13',
            'lokasi_tugas' => 'Kecamatan Cimahi Utara',
        ]);
        // Nota Dinas -> bucket NOTA_DINAS -> 001/ND/... dan kategori E-Arsip = 'Nota Dinas'
        $nd = $publishFast('NOTA_DINAS', $this->klOt, 'Nota Dinas Penataan SOP Internal');

        $this->assertEquals('001/PM.00.02/K.JB-24/12/2026', $s1['nomor_surat_resmi']);
        $this->assertEquals('002/PM.00.02/K.JB-24/12/2026', $s2['nomor_surat_resmi']);
        $this->assertEquals('003/PM.00.02/K.JB-24/12/2026', $s3['nomor_surat_resmi']);
        $this->assertEquals('001/ST/KP.01.00/K.JB-24/12/2026', $st['nomor_surat_resmi']);
        $this->assertEquals('001/ND/OT.00.00/K.JB-24/12/2026', $nd['nomor_surat_resmi']);
        $this->assertEquals('Nota Dinas', $nd['arsip']['kategori']);

        // Pastikan preview-nomor menampilkan estimasi urutan 004 tanpa mengubah counter
        $this->actingAs($this->stafDatin, 'api');
        $this->getJson('/api/surat-keluar/preview-nomor?klasifikasi_id=' . $this->klPm->id . '&jenis_naskah=SURAT_BALASAN&tanggal_surat=2026-12-09')
            ->assertOk()
            ->assertJsonPath('data.estimasi_urutan', 4)
            ->assertJsonPath('data.estimasi_nomor', '004/PM.00.02/K.JB-24/12/2026');
    }

    /**
     * Skenario 3: RBAC Ketat, Anti-IDOR Surat RAHASIA, State Machine Enforcement, dan Immutabilitas riwayat_paraf_surat.
     */
    public function test_rbac_ketat_anti_idor_rahasia_dan_immutabilitas_riwayat_paraf(): void
    {
        // 1. Akun Tamu ditolak 403 saat membuat draft surat keluar
        $this->actingAs($this->tamuViewer, 'api');
        $this->postJson('/api/surat-keluar', [
            'klasifikasi_id' => $this->klPm->id,
            'jenis_naskah' => 'SURAT_BALASAN',
            'sifat' => 'BIASA',
            'tujuan_penerima' => 'KPU Kota Cimahi',
            'perihal' => 'Percobaan Buat Draft oleh Tamu',
            'tanggal_surat' => '2026-12-09',
            'isi_surat' => 'Seharusnya ditolak dengan kode 403 Forbidden oleh sistem.',
        ])->assertForbidden();

        // 2. Non-SuperAdmin ditolak 403 mengelola master kode klasifikasi; SuperAdmin diizinkan 201
        $this->actingAs($this->stafDatin, 'api');
        $this->postJson('/api/surat-keluar/klasifikasi', [
            'kode' => 'XX.99.00',
            'nama_klasifikasi' => 'Klasifikasi Tidak Sah',
        ])->assertForbidden();

        $this->actingAs($this->superAdmin, 'api');
        $this->postJson('/api/surat-keluar/klasifikasi', [
            'kode' => 'PM.99.00',
            'nama_klasifikasi' => 'Pengawasan Khusus Uji',
        ])->assertCreated()->assertJsonPath('data.kode', 'PM.99.00');

        // 3. Staf Datin membuat draft RAHASIA -> uji Anti-IDOR ketat
        $this->actingAs($this->stafDatin, 'api');
        $draftRahasiaId = $this->postJson('/api/surat-keluar', [
            'klasifikasi_id' => $this->klPm->id,
            'jenis_naskah' => 'NOTA_DINAS',
            'sifat' => 'RAHASIA',
            'tujuan_penerima' => 'Ketua Bawaslu Kota Cimahi',
            'perihal' => 'Laporan Khusus Dugaan Pelanggaran Tertutup',
            'tanggal_surat' => '2026-12-09',
            'isi_surat' => 'Isi naskah bersifat sangat rahasia hanya untuk pembuat, reviewer terkait, dan Ketua Bawaslu.',
        ])->assertCreated()->json('data.draft_id');

        // Staf HPS & Kordiv HPS ditolak 403 melihat detail, preview PDF, maupun mengedit draft RAHASIA
        $this->actingAs($this->stafHps, 'api');
        $this->getJson("/api/surat-keluar/{$draftRahasiaId}")->assertForbidden();
        $this->get("/api/surat-keluar/{$draftRahasiaId}/preview-pdf")->assertForbidden();
        $this->putJson("/api/surat-keluar/{$draftRahasiaId}", ['perihal' => 'Ubah paksa'])->assertForbidden();
        $listStafHps = $this->getJson('/api/surat-keluar')->assertOk()->json('data');
        $this->assertFalse(collect($listStafHps)->contains('draft_id', $draftRahasiaId));

        $this->actingAs($this->kordivHps, 'api');
        $this->getJson("/api/surat-keluar/{$draftRahasiaId}")->assertForbidden();

        // Ketua Bawaslu & SuperAdmin berhak melihat draft RAHASIA, namun Ketua tidak bisa langsung terbitkan saat status masih DRAFT (422)
        $this->actingAs($this->ketua, 'api');
        $this->getJson("/api/surat-keluar/{$draftRahasiaId}")->assertOk();
        $this->postJson("/api/surat-keluar/{$draftRahasiaId}/terbitkan")->assertStatus(422);

        // Staf Datin mengajukan ke Kordiv Datin
        $this->actingAs($this->stafDatin, 'api');
        $this->postJson("/api/surat-keluar/{$draftRahasiaId}/ajukan", [
            'reviewer_id' => $this->kordivDatin->user_id,
        ])->assertOk();

        // Staf tidak boleh memaraf atau menerbitkan sendiri (403)
        $this->postJson("/api/surat-keluar/{$draftRahasiaId}/paraf")->assertForbidden();
        $this->postJson("/api/surat-keluar/{$draftRahasiaId}/terbitkan")->assertForbidden();

        // Kordiv HPS (bukan reviewer) tidak boleh memaraf draft Kordiv Datin (403)
        $this->actingAs($this->kordivHps, 'api');
        $this->postJson("/api/surat-keluar/{$draftRahasiaId}/paraf")->assertForbidden();

        // Kordiv Datin tidak boleh melompati langsung terbitkan jadi Ketua (403)
        $this->actingAs($this->kordivDatin, 'api');
        $this->postJson("/api/surat-keluar/{$draftRahasiaId}/terbitkan")->assertForbidden();

        // Koordinator Sekretariat tidak boleh memaraf sebelum tahap Kordiv selesai (403)
        $this->actingAs($this->koorsek, 'api');
        $this->postJson("/api/surat-keluar/{$draftRahasiaId}/paraf")->assertForbidden();

        // Kordiv Datin paraf sah -> Koorsek tidak boleh terbitkan langsung (403)
        $this->actingAs($this->kordivDatin, 'api');
        $this->postJson("/api/surat-keluar/{$draftRahasiaId}/paraf")->assertOk();

        $this->actingAs($this->koorsek, 'api');
        $this->postJson("/api/surat-keluar/{$draftRahasiaId}/terbitkan")->assertForbidden();

        // 4. Uji immutabilitas (append-only) tabel riwayat_paraf_surat
        $riwayat = RiwayatParafSurat::where('draft_id', $draftRahasiaId)->firstOrFail();

        $updateBlocked = false;
        try {
            $riwayat->update(['catatan' => 'Manipulasi jejak audit']);
        } catch (LogicException $e) {
            $updateBlocked = true;
        }
        $this->assertTrue($updateBlocked, 'Update pada riwayat_paraf_surat WAJIB melempar LogicException.');

        $deleteBlocked = false;
        try {
            $riwayat->delete();
        } catch (LogicException $e) {
            $deleteBlocked = true;
        }
        $this->assertTrue($deleteBlocked, 'Delete pada riwayat_paraf_surat WAJIB melempar LogicException.');
    }

    /**
     * Skenario 4: Jalur otomatis pembuat Kordiv (langsung ke Koorsek) & pembatalan draft.
     */
    public function test_jalur_kordiv_dan_pembatalan_draft(): void
    {
        $this->actingAs($this->kordivDatin, 'api');
        $draftId = $this->postJson('/api/surat-keluar', [
            'klasifikasi_id' => $this->klPm->id,
            'jenis_naskah' => 'SURAT_UNDANGAN',
            'sifat' => 'BIASA',
            'tujuan_penerima' => 'Ketua Panwascam Cimahi Tengah',
            'perihal' => 'Undangan Koordinasi Teknis Data Pengawasan',
            'tanggal_surat' => '2026-12-10',
            'isi_surat' => 'Dengan hormat kami mengundang Bapak/Ibu untuk hadir dalam rapat koordinasi teknis pengawasan.',
        ])->assertCreated()->json('data.draft_id');

        // Karena pembuat adalah Kordiv, pengajuan langsung menuju MENUNGGU_PARAF_KOORSEK
        $this->postJson("/api/surat-keluar/{$draftId}/ajukan")
            ->assertOk()
            ->assertJsonPath('data.status', 'MENUNGGU_PARAF_KOORSEK');

        // Pembuat dapat membatalkan draft sebelum diterbitkan dengan alasan wajib
        $this->postJson("/api/surat-keluar/{$draftId}/batalkan", ['alasan' => ''])
            ->assertStatus(422);

        $this->postJson("/api/surat-keluar/{$draftId}/batalkan", [
            'alasan' => 'Jadwal kegiatan diundur ke pekan depan sesuai rapat pleno.',
        ])->assertOk()->assertJsonPath('data.status', 'DIBATALKAN');
    }

    /**
     * Skenario 5: Idempotensi penuh CapstoneDemoSeeder untuk seluruh data Modul E-Disposisi, QR, & E-Surat Keluar.
     */
    public function test_idempotensi_capstone_demo_seeder_modul_surat_keluar(): void
    {
        (new CapstoneDemoSeeder())->run();
        $klCount1 = KodeKlasifikasiSurat::count();
        $draftCount1 = SuratKeluarDraft::count();
        $riwayatCount1 = RiwayatParafSurat::count();
        $qrCount1 = QrVerifikasiDokumen::count();

        $this->assertGreaterThanOrEqual(10, $klCount1);
        $this->assertGreaterThanOrEqual(4, $draftCount1);

        // Jalankan seeder kedua kalinya -> jumlah data harus 100% identik (idempotent)
        (new CapstoneDemoSeeder())->run();
        $this->assertEquals($klCount1, KodeKlasifikasiSurat::count());
        $this->assertEquals($draftCount1, SuratKeluarDraft::count());
        $this->assertEquals($riwayatCount1, RiwayatParafSurat::count());
        $this->assertEquals($qrCount1, QrVerifikasiDokumen::count());

        // Verifikasi token QR demo E-Surat Keluar valid secara publik
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/verify-doc/' . CapstoneDemoSeeder::DEMO_SURAT_KELUAR_QR_TOKEN)
            ->assertOk()
            ->assertJsonPath('valid', true)
            ->assertJsonPath('data.no_surat', '001/PM.00.02/K.JB-24/12/2026');
    }
}
