<?php

namespace Tests\Feature;

use App\Models\Arsip;
use App\Models\AuditLog;
use App\Models\DisposisiSurat;
use App\Models\QrVerifikasiDokumen;
use App\Models\RiwayatDisposisi;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use LogicException;
use Tests\TestCase;

class CapstoneDisposisiAndQrTest extends TestCase
{
    use RefreshDatabase;

    protected string $divisiPlenoId;
    protected string $divisiDatinId;
    protected string $divisiHpsId;

    protected User $superAdmin;
    protected User $ketua;
    protected User $kordivDatin;
    protected User $kordivHps;
    protected User $stafDatin;
    protected User $stafHps;
    protected User $tamuViewer;

    /**
     * Gunakan kumpulan migrasi yang kompatibel penuh dengan SQLite in-memory untuk pengujian Capstone.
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
            'database/migrations/2026_09_01_000001_add_name_to_users_table.php',
            'database/migrations/2026_10_06_232919_add_pengirim_and_divisi_tujuan_to_arsip_dokumen_table.php',
            'database/migrations/2026_12_08_100001_create_disposisi_surat_table.php',
            'database/migrations/2026_12_08_100002_create_riwayat_disposisi_table.php',
            'database/migrations/2026_12_08_100003_add_qr_verification_columns_and_table.php',
        ]];
    }

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');

        // Seed 3 divisi dasar untuk pengujian berjenjang
        $this->divisiPlenoId = (string) Str::uuid();
        $this->divisiDatinId = (string) Str::uuid();
        $this->divisiHpsId = (string) Str::uuid();

        DB::table('divisi')->insert([
            ['divisi_id' => $this->divisiPlenoId, 'nama_divisi' => 'Pimpinan & Komisioner', 'created_at' => now()],
            ['divisi_id' => $this->divisiDatinId, 'nama_divisi' => 'Divisi PP & Datin', 'created_at' => now()],
            ['divisi_id' => $this->divisiHpsId, 'nama_divisi' => 'Divisi Hukum & Sengketa', 'created_at' => now()],
        ]);

        // Buat aktor uji sesuai struktur jabatan Bawaslu Kota Cimahi
        $this->superAdmin = $this->makeUser('Super Administrator', $this->divisiPlenoId, 'Super Admin IT', '08110000001');
        $this->ketua = $this->makeUser('Ketua Bawaslu', $this->divisiPlenoId, 'Fathir Rizka Latif', '08110000002');
        $this->kordivDatin = $this->makeUser('Kordiv PP Datin', $this->divisiDatinId, 'Zaenal Ginan', '08110000003');
        $this->kordivHps = $this->makeUser('Kordiv HPS', $this->divisiHpsId, 'Jusapuandy', '08110000004');
        $this->stafDatin = $this->makeUser('Staf PP Datin', $this->divisiDatinId, 'Jauhari', '08110000005');
        $this->stafHps = $this->makeUser('Staf HPS', $this->divisiHpsId, 'Nugraha Wahyu', '08110000006');
        $this->tamuViewer = $this->makeUser('Panwascam (Tamu)', $this->divisiDatinId, 'Tamu Viewer', '08110000007');
    }

    protected function tearDown(): void
    {
        // Reset state RefreshDatabase agar suite test eksisting lain tetap menjalankan migrasinya masing-masing
        \Illuminate\Foundation\Testing\RefreshDatabaseState::$migrated = false;
        parent::tearDown();
    }

    /**
     * Helper membuat akun pengguna uji dengan UUID unik.
     */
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

    /**
     * Helper menghasilkan berkas PDF 1.4 valid nyata menggunakan FPDF agar dapat diproses FPDI secara aktual.
     */
    protected function generateRealPdfBinary(string $title = 'Surat Dinas Resmi Bawaslu Kota Cimahi'): string
    {
        $pdf = new \FPDF();
        $pdf->AddPage();
        $pdf->SetFont('Arial', 'B', 14);
        $pdf->Cell(0, 10, $title, 0, 1, 'C');
        $pdf->SetFont('Arial', '', 11);
        $pdf->MultiCell(0, 7, 'Dokumen resmi ini dibuat sebagai bahan pengujian otomatis Modul Disposisi dan Verifikasi QR-Code SHA-256 Bawaslu Kota Cimahi.');

        return $pdf->Output('S');
    }

    /**
     * Helper membuat entitas Arsip lengkap dengan berkas PDF nyata di Storage::disk('public').
     */
    protected function createArsipPdf(string $kategori, string $noSurat, string $perihal, ?User $creator = null): Arsip
    {
        $filePath = 'arsip/' . Str::uuid() . '.pdf';
        Storage::disk('public')->put($filePath, $this->generateRealPdfBinary($noSurat . ' - ' . $perihal));

        return Arsip::create([
            'id' => (string) Str::uuid(),
            'divisi_id' => $this->divisiDatinId,
            'created_by' => ($creator ?? $this->ketua)->user_id,
            'no_surat' => $noSurat,
            'tgl_surat' => '2026-12-08',
            'perihal' => $perihal,
            'kategori' => $kategori,
            'pengirim' => 'Bawaslu Provinsi Jawa Barat',
            'klasifikasi' => 'Penting',
            'file_path' => $filePath,
            'version' => 'v1.0',
            'is_locked' => false,
            'is_deleted' => false,
            'created_at' => now(),
        ]);
    }

    /**
     * Skenario 1: Alur lengkap E-Disposisi Berjenjang (Pimpinan -> Kordiv -> Staf),
     * auto-mark READ, IN_PROGRESS, COMPLETED + upload bukti, audit trail, dan notifikasi WA non-blocking.
     */
    public function test_alur_disposisi_berjenjang_lengkap_dengan_wa_non_blocking_dan_timeline(): void
    {
        // Simulasikan gateway Fonnte mengembalikan error HTTP 500 -> transaksi DB WAJIB tetap sukses (non-blocking)
        Config::set('fonnte.api_token', 'dummy-test-token');
        Http::fake([
            'https://api.fonnte.com/*' => Http::response(['status' => false, 'reason' => 'Gateway down'], 500),
        ]);

        $suratMasuk = $this->createArsipPdf('Surat Masuk', '001/SM/BAWASLU-CMH/2026', 'Undangan Rapat Koordinasi Datin');

        // 1. Pimpinan (Ketua) membuat disposisi awal kepada Kordiv PP Datin
        $this->actingAs($this->ketua, 'api');
        $resCreate = $this->postJson('/api/disposisi', [
            'arsip_id' => $suratMasuk->id,
            'penerima_id' => $this->kordivDatin->user_id,
            'instruksi' => 'Mohon telaah surat undangan dan tugaskan staf untuk menghadiri rapat.',
            'catatan_pimpinan' => 'Laporkan notulensi maksimal H+1.',
            'sifat' => 'SEGERA',
            'batas_waktu' => now()->addDays(2)->toIso8601String(),
        ])->assertCreated();

        $disposisiUtamaId = $resCreate->json('data.id');
        $this->assertEquals('PENDING', $resCreate->json('data.status'));
        $this->assertFalse($resCreate->json('meta.whatsapp_notified'));
        Http::assertSentCount(1);

        // Pastikan audit_log_trail mencatat CREATE_DISPOSISI
        $this->assertDatabaseHas('audit_log_trail', [
            'action' => 'CREATE_DISPOSISI',
            'target_entity' => 'disposisi:' . $disposisiUtamaId,
        ]);

        // 2. Kordiv PP Datin melihat inbox (badge unread = 1), lalu membuka detail -> auto-mark READ + read_at terisi
        $this->actingAs($this->kordivDatin, 'api');
        $this->getJson('/api/disposisi/inbox')
            ->assertOk()
            ->assertJsonPath('meta.unread_count', 1)
            ->assertJsonPath('data.0.id', $disposisiUtamaId);

        $detailKordiv = $this->getJson("/api/disposisi/{$disposisiUtamaId}")
            ->assertOk()
            ->assertJsonPath('data.status', 'READ');
        $this->assertNotNull($detailKordiv->json('data.read_at'));

        // Setelah dibuka, badge unread Kordiv menjadi 0
        $this->getJson('/api/disposisi/inbox')
            ->assertOk()
            ->assertJsonPath('meta.unread_count', 0);

        // 3. Kordiv PP Datin meneruskan sub-disposisi berjenjang ke Staf PP Datin
        $resForward = $this->postJson("/api/disposisi/{$disposisiUtamaId}/teruskan", [
            'penerima_id' => $this->stafDatin->user_id,
            'instruksi' => 'Hadir mewakili Divisi Datin dan susun laporan hasil koordinasi.',
            'sifat' => 'SEGERA',
            'batas_waktu' => now()->addDay()->toIso8601String(),
        ])->assertCreated();

        $subDisposisiId = $resForward->json('data.id');
        $this->assertEquals($disposisiUtamaId, $resForward->json('data.parent_id'));

        // 4. Staf PP Datin membuka detail (auto READ), klik Mulai Kerjakan (IN_PROGRESS), lalu selesaikan (COMPLETED + bukti)
        $this->actingAs($this->stafDatin, 'api');
        $this->getJson("/api/disposisi/{$subDisposisiId}")
            ->assertOk()
            ->assertJsonPath('data.status', 'READ');

        $this->postJson("/api/disposisi/{$subDisposisiId}/status", [
            'status' => 'IN_PROGRESS',
        ])->assertOk()->assertJsonPath('data.status', 'IN_PROGRESS');

        // Validasi: COMPLETED tanpa bukti & laporan wajib ditolak (422)
        $this->postJson("/api/disposisi/{$subDisposisiId}/status", [
            'status' => 'COMPLETED',
        ])->assertStatus(422);

        // Selesaikan dengan laporan tindak lanjut + file bukti PDF nyata
        $buktiFile = UploadedFile::fake()->createWithContent(
            'notulensi_rapat.pdf',
            $this->generateRealPdfBinary('Bukti Notulensi Rapat Koordinasi')
        );

        $resComplete = $this->post("/api/disposisi/{$subDisposisiId}/status", [
            'status' => 'COMPLETED',
            'laporan_tindak_lanjut' => 'Rapat koordinasi telah dihadiri dengan baik dan notulensi terlampir.',
            'file_bukti' => $buktiFile,
        ], ['Accept' => 'application/json'])->assertOk();

        $this->assertEquals('COMPLETED', $resComplete->json('data.status'));
        $this->assertNotNull($resComplete->json('data.completed_at'));
        $this->assertTrue($resComplete->json('data.has_bukti'));
        Storage::disk('public')->assertExists($resComplete->json('data.file_bukti_url'));

        // 5. Cek timeline gabungan per dokumen memuat seluruh rantai (2 disposisi & >= 6 entri riwayat kronologis)
        $this->actingAs($this->ketua, 'api');
        $timelineRes = $this->getJson("/api/disposisi/dokumen/{$suratMasuk->id}")
            ->assertOk();
        $this->assertCount(2, $timelineRes->json('data.disposisi'));
        $this->assertGreaterThanOrEqual(6, count($timelineRes->json('data.timeline')));
    }

    /**
     * Skenario 2: RBAC ketat — Staf, Kepala Divisi, dan Tamu dilarang membuat disposisi awal,
     * serta RiwayatDisposisi bersifat immutable (append-only).
     */
    public function test_rbac_disposisi_awal_dan_immutability_riwayat_disposisi(): void
    {
        $suratMasuk = $this->createArsipPdf('Surat Masuk', '002/SM/2026', 'Surat Permintaan Data');

        // Staf tidak boleh membuat disposisi awal
        $this->actingAs($this->stafDatin, 'api')
            ->postJson('/api/disposisi', [
                'arsip_id' => $suratMasuk->id,
                'penerima_id' => $this->stafHps->user_id,
                'instruksi' => 'Instruksi ilegal oleh staf.',
                'sifat' => 'BIASA',
            ])->assertForbidden();

        // Kepala Divisi tidak boleh membuat disposisi awal tanpa parent_id
        $this->actingAs($this->kordivDatin, 'api')
            ->postJson('/api/disposisi', [
                'arsip_id' => $suratMasuk->id,
                'penerima_id' => $this->stafDatin->user_id,
                'instruksi' => 'Disposisi awal oleh kadiv tanpa parent.',
                'sifat' => 'BIASA',
            ])->assertForbidden();

        // Tamu juga ditolak
        $this->actingAs($this->tamuViewer, 'api')
            ->postJson('/api/disposisi', [
                'arsip_id' => $suratMasuk->id,
                'penerima_id' => $this->stafDatin->user_id,
                'instruksi' => 'Disposisi oleh tamu.',
                'sifat' => 'BIASA',
            ])->assertForbidden();

        // Uji immutability model RiwayatDisposisi (append-only)
        $this->actingAs($this->ketua, 'api');
        $created = $this->postJson('/api/disposisi', [
            'arsip_id' => $suratMasuk->id,
            'penerima_id' => $this->kordivDatin->user_id,
            'instruksi' => 'Mohon segera ditelaah.',
            'sifat' => 'PENTING',
        ])->assertCreated()->json('data.id');

        $riwayat = RiwayatDisposisi::where('disposisi_id', $created)->firstOrFail();

        $this->expectException(LogicException::class);
        $riwayat->update(['keterangan' => 'Mencoba memanipulasi log audit']);
    }

    /**
     * Skenario 3: Proteksi khusus dokumen disposisi bersifat RAHASIA
     * (Hanya pengirim, penerima langsung, dan Super Admin yang dapat melihat).
     */
    public function test_proteksi_dokumen_disposisi_rahasia(): void
    {
        $suratRahasia = $this->createArsipPdf('Surat Masuk', '003/RHS/2026', 'Laporan Dugaan Pelanggaran Khusus');

        $this->actingAs($this->ketua, 'api');
        $dispId = $this->postJson('/api/disposisi', [
            'arsip_id' => $suratRahasia->id,
            'penerima_id' => $this->kordivDatin->user_id,
            'instruksi' => 'Lakukan investigasi internal secara tertutup.',
            'sifat' => 'RAHASIA',
        ])->assertCreated()->json('data.id');

        // Pengirim (Ketua), Penerima langsung (Kordiv Datin), dan Super Admin BOLEH melihat
        $this->actingAs($this->ketua, 'api')->getJson("/api/disposisi/{$dispId}")->assertOk();
        $this->actingAs($this->kordivDatin, 'api')->getJson("/api/disposisi/{$dispId}")->assertOk();
        $this->actingAs($this->superAdmin, 'api')->getJson("/api/disposisi/{$dispId}")->assertOk();

        // Kordiv divisi lain dan Staf lain WAJIB ditolak (403 Forbidden) pada detail
        $this->actingAs($this->kordivHps, 'api')->getJson("/api/disposisi/{$dispId}")->assertForbidden();
        $this->actingAs($this->stafHps, 'api')->getJson("/api/disposisi/{$dispId}")->assertForbidden();

        // Pada endpoint timeline per dokumen, disposisi rahasia disembunyikan dari Kordiv HPS
        $this->actingAs($this->kordivHps, 'api')
            ->getJson("/api/disposisi/dokumen/{$suratRahasia->id}")
            ->assertOk()
            ->assertJsonCount(0, 'data.disposisi')
            ->assertJsonPath('data.hidden_rahasia_count', 1);
    }

    /**
     * Skenario 4: Pembatalan disposisi (CANCELLED) dengan alasan wajib, dan penolakan pembatalan jika sudah COMPLETED.
     */
    public function test_pembatalan_disposisi_dan_larangan_batal_setelah_completed(): void
    {
        $surat = $this->createArsipPdf('Surat Masuk', '004/SM/2026', 'Surat Tugas Sementara');

        $this->actingAs($this->ketua, 'api');
        $disp1 = $this->postJson('/api/disposisi', [
            'arsip_id' => $surat->id,
            'penerima_id' => $this->kordivHps->user_id,
            'instruksi' => 'Disposisi salah tujuan.',
            'sifat' => 'BIASA',
        ])->assertCreated()->json('data.id');

        // Pembatalan berhasil saat status PENDING
        $this->patchJson("/api/disposisi/{$disp1}/cancel", [
            'alasan' => 'Salah tujuan divisi, dialihkan ke Divisi Datin.',
        ])->assertOk()->assertJsonPath('data.status', 'CANCELLED');

        // Buat disposisi kedua, selesaikan oleh penerima, lalu coba batalkan -> harus ditolak 422
        $disp2 = $this->postJson('/api/disposisi', [
            'arsip_id' => $surat->id,
            'penerima_id' => $this->kordivDatin->user_id,
            'instruksi' => 'Selesaikan rekapitulasi hari ini.',
            'sifat' => 'PENTING',
        ])->assertCreated()->json('data.id');

        $this->actingAs($this->kordivDatin, 'api');
        $bukti = UploadedFile::fake()->createWithContent('bukti.pdf', $this->generateRealPdfBinary('Bukti Selesai'));
        $this->post("/api/disposisi/{$disp2}/status", [
            'status' => 'COMPLETED',
            'laporan_tindak_lanjut' => 'Rekapitulasi telah diselesaikan dan diverifikasi.',
            'file_bukti' => $bukti,
        ], ['Accept' => 'application/json'])->assertOk();

        // Ketua mencoba membatalkan disposisi yang sudah COMPLETED -> 422 Unprocessable Entity
        $this->actingAs($this->ketua, 'api')
            ->patchJson("/api/disposisi/{$disp2}/cancel", [
                'alasan' => 'Mencoba batalkan disposisi yang sudah selesai.',
            ])->assertStatus(422);
    }

    /**
     * Skenario 5: Cetak Otomatis PDF Lembar Disposisi Resmi Bawaslu beserta QR Verifikasi Publik.
     */
    public function test_cetak_pdf_lembar_disposisi_resmi_dan_verifikasi_qr_publik(): void
    {
        $surat = $this->createArsipPdf('Surat Masuk', '005/SM/2026', 'Surat Edaran Bawaslu RI');

        $this->actingAs($this->ketua, 'api');
        $dispId = $this->postJson('/api/disposisi', [
            'arsip_id' => $surat->id,
            'penerima_id' => $this->kordivDatin->user_id,
            'instruksi' => 'Tindak lanjuti surat edaran sesuai prosedur.',
            'sifat' => 'SANGAT_SEGERA',
        ])->assertCreated()->json('data.id');

        $pdfResponse = $this->get("/api/disposisi/{$dispId}/lembar-pdf");
        $pdfResponse->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $pdfResponse->headers->get('Content-Type'));
        $pdfBinary = $pdfResponse->getContent();
        $this->assertStringStartsWith('%PDF-', $pdfBinary);

        $qrToken = $pdfResponse->headers->get('X-QR-Verification-Token');
        $docHash = $pdfResponse->headers->get('X-Document-Hash-SHA256');
        $this->assertNotEmpty($qrToken);
        $this->assertEquals(64, strlen((string) $docHash));
        $this->assertEquals(hash('sha256', $pdfBinary), $docHash);

        // Pastikan Lembar Disposisi yang dicetak tercatat di qr_verifikasi_dokumen & bisa diverifikasi tanpa login
        $this->assertDatabaseHas('qr_verifikasi_dokumen', [
            'qr_verification_token' => $qrToken,
            'jenis_dokumen' => 'Lembar Disposisi',
            'document_hash' => $docHash,
        ]);

        // Lepas sesi login dan verifikasi secara publik (tanpa autentikasi)
        $this->app['auth']->forgetGuards();
        $this->getJson("/api/verify-doc/{$qrToken}")
            ->assertOk()
            ->assertJsonPath('valid', true)
            ->assertJsonPath('data.jenis_dokumen', 'Lembar Disposisi')
            ->assertJsonPath('data.document_hash', $docHash);
    }

    /**
     * Skenario 6: Stamping QR-Code Kriptografis SHA-256 pada Surat Keluar, Portal Verifikasi Publik,
     * serta Uji Tamper Check (PDF asli 100% IDENTIK vs modifikasi 1 byte TERINDIKASI_MODIFIKASI).
     */
    public function test_stamping_qr_sha256_verifikasi_publik_dan_uji_tamper_1_byte(): void
    {
        $suratKeluar = $this->createArsipPdf('Surat Keluar', '010/SKL/BAWASLU-CMH/2026', 'Surat Pemberitahuan Hasil Pengawasan');
        $suratMasuk = $this->createArsipPdf('Surat Masuk', '011/SM/2026', 'Surat Masuk Biasa');

        // 1. Staf tidak berwenang menandatangani QR (403)
        $this->actingAs($this->stafDatin, 'api')
            ->postJson("/api/arsip/{$suratKeluar->id}/sign-qr")
            ->assertForbidden();

        // 2. Surat Masuk ditolak untuk sign-qr (422)
        $this->actingAs($this->ketua, 'api')
            ->postJson("/api/arsip/{$suratMasuk->id}/sign-qr")
            ->assertStatus(422);

        // 3. Ketua mengesahkan & membubuhkan QR-Code Kriptografis pada Surat Keluar
        $signRes = $this->actingAs($this->ketua, 'api')
            ->postJson("/api/arsip/{$suratKeluar->id}/sign-qr")
            ->assertOk();

        $token = $signRes->json('data.qr_verification_token');
        $hash = $signRes->json('data.document_hash');
        $signedPath = $signRes->json('data.signed_file_url');

        $this->assertTrue(Str::isUuid($token));
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $hash);
        Storage::disk('public')->assertExists($signedPath);

        // Verifikasi kolom arsip_dokumen terupdate dan dokumen terkunci
        $suratKeluar->refresh();
        $this->assertEquals($hash, $suratKeluar->document_hash);
        $this->assertEquals($token, $suratKeluar->qr_verification_token);
        $this->assertEquals($this->ketua->user_id, $suratKeluar->signed_by_id);
        $this->assertTrue((bool) $suratKeluar->is_locked);

        // Pastikan tercatat pada audit_log_trail
        $this->assertDatabaseHas('audit_log_trail', [
            'action' => 'SIGN_QR_ARSIP',
            'target_entity' => 'arsip:' . $suratKeluar->id,
        ]);

        // Ambil biner PDF asli hasil stamping
        $signedPdfBinary = Storage::disk('public')->get($signedPath);
        $this->assertStringStartsWith('%PDF-', $signedPdfBinary);
        $this->assertEquals($hash, hash('sha256', $signedPdfBinary));

        // 4. Uji Endpoint Publik GET /api/verify-doc/{token} (TANPA LOGIN)
        $this->app['auth']->forgetGuards();
        $publicRes = $this->getJson("/api/verify-doc/{$token}")
            ->assertOk()
            ->assertJsonPath('valid', true)
            ->assertJsonPath('status', 'VERIFIED')
            ->assertJsonPath('data.no_surat', '010/SKL/BAWASLU-CMH/2026')
            ->assertJsonPath('data.document_hash', $hash)
            ->assertJsonPath('data.verified_count', 1);

        // Token palsu / tidak terdaftar harus mengembalikan 404 INVALID
        $this->getJson('/api/verify-doc/' . Str::uuid())
            ->assertNotFound()
            ->assertJsonPath('valid', false)
            ->assertJsonPath('status', 'INVALID');

        // 5. TAMPER TEST (A): Upload berkas PDF hasil stamping ASLI -> 100% IDENTIK
        $authenticFile = UploadedFile::fake()->createWithContent('surat_keluar_asli.pdf', $signedPdfBinary);
        $this->post("/api/verify-doc/{$token}/check-pdf", [
            'file_pdf' => $authenticFile,
        ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('data.is_authentic', true)
            ->assertJsonPath('data.tamper_status', 'IDENTIK')
            ->assertJsonPath('data.expected_hash', $hash)
            ->assertJsonPath('data.uploaded_hash', $hash);

        // 6. TAMPER TEST (B): Modifikasi tepat 1 BYTE pada berkas PDF -> TERINDIKASI_MODIFIKASI
        $tamperedBinary = $signedPdfBinary . ' '; // Tambahan tepat 1 byte spasi
        $this->assertNotEquals($hash, hash('sha256', $tamperedBinary));

        $tamperedFile = UploadedFile::fake()->createWithContent('surat_keluar_dimodifikasi.pdf', $tamperedBinary);
        $this->post("/api/verify-doc/{$token}/check-pdf", [
            'file_pdf' => $tamperedFile,
        ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('data.is_authentic', false)
            ->assertJsonPath('data.tamper_status', 'TERINDIKASI_MODIFIKASI')
            ->assertJsonPath('data.expected_hash', $hash)
            ->assertJsonPath('data.uploaded_hash', hash('sha256', $tamperedBinary));

        // 7. Uji unduh PDF terverifikasi QR (/api/arsip/{id}/download-signed) menghasilkan biner identik dengan hash SHA-256
        $downloadRes = $this->actingAs($this->ketua, 'api')
            ->get("/api/arsip/{$suratKeluar->id}/download-signed")
            ->assertOk();
        $downloadedBinary = $downloadRes->streamedContent() ?: $downloadRes->getContent();
        if ($downloadedBinary === '' && method_exists($downloadRes->baseResponse, 'getFile')) {
            $downloadedBinary = (string) file_get_contents($downloadRes->baseResponse->getFile()->getPathname());
        }
        $this->assertEquals($hash, hash('sha256', $downloadedBinary));
    }

    /**
     * Skenario 7: Daftar penerima disposisi (RBAC), tab sent/monitoring, dan pengesahan QR pada Surat Keputusan & Nota Dinas.
     */
    public function test_daftar_penerima_filter_inbox_dan_sign_qr_sk_nota_dinas(): void
    {
        // Staf tidak boleh melihat daftar tujuan disposisi
        $this->actingAs($this->stafDatin, 'api')
            ->getJson('/api/disposisi/penerima')
            ->assertForbidden();

        // Kordiv boleh melihat daftar tujuan disposisi aktif (akun Tamu tidak ikut tampil)
        $penerimaRes = $this->actingAs($this->kordivDatin, 'api')
            ->getJson('/api/disposisi/penerima')
            ->assertOk();
        $roles = collect($penerimaRes->json('data'))->pluck('role')->all();
        $this->assertNotContains('Panwascam (Tamu)', $roles);

        // Pengesahan QR juga didukung untuk Surat Keputusan dan Nota Dinas
        $sk = $this->createArsipPdf('Surat Keputusan', '012/SK/2026', 'SK Pembentukan Tim Pengawas');
        $nota = $this->createArsipPdf('Nota Dinas', '013/ND/2026', 'Nota Dinas Penguatan Data');

        $this->actingAs($this->superAdmin, 'api')
            ->postJson("/api/arsip/{$sk->id}/sign-qr")
            ->assertOk()
            ->assertJsonPath('data.kategori', 'Surat Keputusan');

        $this->actingAs($this->ketua, 'api')
            ->postJson("/api/arsip/{$nota->id}/sign-qr")
            ->assertOk()
            ->assertJsonPath('data.kategori', 'Nota Dinas');
    }
}
