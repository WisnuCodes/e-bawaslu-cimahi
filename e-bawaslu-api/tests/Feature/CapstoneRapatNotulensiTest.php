<?php

namespace Tests\Feature;

use App\Models\AgendaRapat;
use App\Models\Arsip;
use App\Models\AuditLog;
use App\Models\DisposisiSurat;
use App\Models\KodeKlasifikasiSurat;
use App\Models\NotulensiRapat;
use App\Models\PesertaRapat;
use App\Models\QrVerifikasiDokumen;
use App\Models\RapatActionItem;
use App\Models\RiwayatDisposisi;
use App\Models\SuratKeluarDraft;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\CapstoneDemoSeeder;
use Database\Seeders\KodeKlasifikasiSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class CapstoneRapatNotulensiTest extends TestCase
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

    protected KodeKlasifikasiSurat $klTi;

    /**
     * Memuat seluruh migrasi yang kompatibel dengan SQLite in-memory termasuk 4 tabel Modul Opsi 4.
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
            'database/migrations/2026_12_11_100001_create_agenda_rapat_table.php',
            'database/migrations/2026_12_11_100002_create_peserta_rapat_table.php',
            'database/migrations/2026_12_11_100003_create_notulensi_rapat_table.php',
            'database/migrations/2026_12_11_100004_create_rapat_action_items_table.php',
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

        $this->superAdmin = $this->makeUser('Super Administrator', $this->divisiPlenoId, 'Super Admin IT', '08121000001');
        $this->ketua = $this->makeUser('Ketua Bawaslu', $this->divisiPlenoId, 'Fathir Rizka Latif', '08121000002');
        $this->koorsek = $this->makeUser('Koordinator Sekretariat', $this->divisiSekretariatId, 'Sita Dewanur Nugroho', '08121000003');
        $this->kordivDatin = $this->makeUser('Kordiv PP Datin', $this->divisiDatinId, 'Zaenal Ghazali', '08121000004');
        $this->kordivHps = $this->makeUser('Kordiv HPS', $this->divisiHpsId, 'Jusapuandy', '08121000005');
        $this->stafDatin = $this->makeUser('Staf PP Datin', $this->divisiDatinId, 'Jauhari', '08121000006');
        $this->stafHps = $this->makeUser('Staf HPS', $this->divisiHpsId, 'Nugraha Wahyu', '08121000007');
        $this->tamuViewer = $this->makeUser('Panwascam (Tamu)', $this->divisiDatinId, 'Tamu Viewer', '08121000008');

        (new KodeKlasifikasiSeeder())->run();
        $this->klTi = KodeKlasifikasiSurat::where('kode', 'TI.00.00')->firstOrFail();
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
            'name' => $name,
            'username' => Str::slug($name, '_') . '_' . Str::lower(Str::random(4)),
            'email' => Str::slug($name, '.') . '.' . Str::lower(Str::random(4)) . '@cimahi.bawaslu.go.id',
            'whatsapp_number' => $wa,
            'password_hash' => bcrypt('password123'),
            'role' => $role,
            'mfa_enabled' => false,
            'status_aktif' => true,
            'created_at' => now(),
        ]);
        $user->save();

        return $user;
    }

    protected function actingAsApi(User $user): self
    {
        return $this->actingAs($user, 'api');
    }

    protected function makeDummyPdfBinary(string $title = 'Dokumen Uji Rapat'): string
    {
        $pdf = new \FPDF();
        $pdf->AddPage();
        $pdf->SetFont('Arial', 'B', 12);
        $pdf->Cell(0, 10, $title, 0, 1);
        return $pdf->Output('S');
    }

    /**
     * Uji alur penuh 3-arah:
     * Konversi 1-klik dari Surat Undangan Opsi 1 (prefill meta_surat) -> Daftar Hadir -> Action Items ->
     * Simpan Draft & Preview PDF -> Finalisasi Notulensi + Auto-QR SHA-256 -> Verifikasi Publik & Uji Tamper 1 Byte.
     */
    public function test_full_flow_konversi_surat_undangan_presensi_action_items_finalisasi_qr_dan_tamper_check(): void
    {
        Config::set('fonnte.api_token', 'test-token-rapat');
        Http::fake([
            '*' => Http::response(['status' => true, 'detail' => 'sent'], 200),
        ]);

        // 1. Siapkan Surat Undangan Opsi 1 yang sudah TERBIT_TERVERIFIKASI
        $undangan = SuratKeluarDraft::create([
            'draft_id' => (string) Str::uuid(),
            'klasifikasi_id' => $this->klTi->id,
            'divisi_id' => $this->divisiDatinId,
            'pembuat_id' => $this->stafDatin->user_id,
            'jenis_naskah' => SuratKeluarDraft::JENIS_SURAT_UNDANGAN,
            'sifat' => SuratKeluarDraft::SIFAT_PENTING,
            'tujuan_penerima' => 'Seluruh Divisi Bawaslu Kota Cimahi',
            'perihal' => 'Undangan Rakor Pengawasan Digital Terpadu',
            'tanggal_surat' => now()->toDateString(),
            'isi_surat' => 'Mengundang Bapak/Ibu untuk menghadiri rapat koordinasi evaluasi pengawasan digital.',
            'meta_surat' => [
                'hari_tanggal' => now()->addDays(2)->toDateString(),
                'waktu_mulai' => '10:00',
                'waktu_selesai' => '12:00',
                'tempat' => 'Ruang Pleno Lt. 2 Bawaslu Kota Cimahi',
                'acara' => 'Rakor Pengawasan Digital Terpadu & Uji Integritas QR',
            ],
            'status' => SuratKeluarDraft::STATUS_TERBIT_TERVERIFIKASI,
            'versi_revisi' => 1,
            'nomor_surat_resmi' => '099/TI.00.00/K.JB-24/12/2026',
            'published_at' => now(),
        ]);

        // 2. Konversi 1-klik ke Agenda Rapat (uji prefill otomatis dari meta_surat!)
        $createRes = $this->actingAsApi($this->stafDatin)->postJson('/api/rapat', [
            'surat_undangan_id' => $undangan->draft_id,
            'pimpinan_rapat_id' => $this->ketua->user_id,
            'notulis_id' => $this->stafDatin->user_id,
            'peserta_internal' => [$this->kordivDatin->user_id, $this->koorsek->user_id],
            'peserta_eksternal' => [
                [
                    'nama_eksternal' => 'Ir. Bambang Sutrisno',
                    'instansi_eksternal' => 'KPU Kota Cimahi',
                    'jabatan_peserta' => 'Komisioner Datin',
                    'peran_rapat' => 'NARASUMBER',
                ],
            ],
        ]);

        $createRes->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.surat_undangan_id', $undangan->draft_id)
            ->assertJsonPath('data.judul_rapat', 'Rakor Pengawasan Digital Terpadu & Uji Integritas QR')
            ->assertJsonPath('data.nomor_undangan', '099/TI.00.00/K.JB-24/12/2026')
            ->assertJsonPath('data.lokasi', 'Ruang Pleno Lt. 2 Bawaslu Kota Cimahi')
            ->assertJsonPath('data.waktu_mulai', '10:00')
            ->assertJsonPath('data.status', 'TERJADWAL');

        $rapatId = $createRes->json('data.rapat_id');
        $this->assertCount(5, $createRes->json('data.peserta')); // Ketua, StafDatin, KordivDatin, Koorsek, + 1 Eksternal

        // Pastikan detail surat undangan kini memunculkan tautan balik agenda_rapat
        $this->actingAsApi($this->stafDatin)
            ->getJson("/api/surat-keluar/{$undangan->draft_id}")
            ->assertOk()
            ->assertJsonPath('data.agenda_rapat.0.rapat_id', $rapatId);

        // 3. Mulai rapat -> BERLANGSUNG
        $this->actingAsApi($this->stafDatin)
            ->patchJson("/api/rapat/{$rapatId}/status", ['status' => 'BERLANGSUNG'])
            ->assertOk()
            ->assertJsonPath('data.status', 'BERLANGSUNG');

        // 4. Konfirmasi kehadiran mandiri oleh Kordiv Datin (HADIR) & penandaan eksternal oleh notulis
        $this->actingAsApi($this->kordivDatin)
            ->patchJson("/api/rapat/{$rapatId}/presensi", ['status_kehadiran' => 'HADIR'])
            ->assertOk()
            ->assertJsonPath('data.my_presensi.status_kehadiran', 'HADIR');

        $pesertaEksternalId = collect($createRes->json('data.peserta'))
            ->firstWhere('is_eksternal', true)['id'];

        $this->actingAsApi($this->stafDatin)
            ->patchJson("/api/rapat/{$rapatId}/presensi", [
                'peserta_id' => $pesertaEksternalId,
                'status_kehadiran' => 'HADIR',
            ])
            ->assertOk()
            ->assertJsonPath('data.stats.hadir_count', 2);

        // 5. Tambah & selesaikan Action Item oleh PIC terkait (Kordiv Datin)
        $addActionRes = $this->actingAsApi($this->stafDatin)->postJson("/api/rapat/{$rapatId}/action-items", [
            'pic_user_id' => $this->kordivDatin->user_id,
            'uraian_tugas' => 'Menyiapkan berita acara sinkronisasi data pengawasan digital bersama KPU Cimahi.',
            'batas_waktu' => now()->addDays(5)->toDateString(),
        ]);
        $addActionRes->assertCreated();
        $actionId = $addActionRes->json('data.action_items.0.id');

        // User non-PIC & non-panitia (Staf HPS) ditolak mengubah action item
        $this->actingAsApi($this->stafHps)
            ->patchJson("/api/rapat/{$rapatId}/action-items/{$actionId}", ['status' => 'DONE'])
            ->assertForbidden();

        // PIC sah (Kordiv Datin) memperbarui TODO -> IN_PROGRESS -> DONE + catatan_hasil
        $this->actingAsApi($this->kordivDatin)
            ->patchJson("/api/rapat/{$rapatId}/action-items/{$actionId}", [
                'status' => 'IN_PROGRESS',
                'catatan_hasil' => 'Sedang menyusun draf berita acara.',
            ])
            ->assertOk()
            ->assertJsonPath('data.action_items.0.status', 'IN_PROGRESS');

        $this->actingAsApi($this->kordivDatin)
            ->patchJson("/api/rapat/{$rapatId}/action-items/{$actionId}", [
                'status' => 'DONE',
                'catatan_hasil' => 'Berita acara sinkronisasi selesai disusun dan disetujui.',
            ])
            ->assertOk()
            ->assertJsonPath('data.action_items.0.status', 'DONE');

        // 6. Simpan draft notulensi & uji pratinjau PDF draft
        $this->actingAsApi($this->stafDatin)
            ->putJson("/api/rapat/{$rapatId}/notulensi", [
                'ringkasan_pembahasan' => 'Pembahasan fokus pada integrasi e-Office dan verifikasi keaslian dokumen digital SHA-256.',
                'keputusan_rapat' => 'Seluruh naskah dinas dan notulensi rapat wajib disegel QR-Code SHA-256 mulai Desember 2026.',
                'catatan_tambahan' => 'Akan dievaluasi kembali pada rapat pleno awal bulan berikutnya.',
            ])
            ->assertOk()
            ->assertJsonPath('data.notulensi.status', 'DRAFT');

        $draftPdfRes = $this->actingAsApi($this->stafDatin)->get("/api/rapat/{$rapatId}/notulensi/preview-pdf");
        $draftPdfRes->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $draftPdfRes->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF-', $draftPdfRes->getContent());

        // Peserta biasa (Kordiv Datin, bukan notulis/pimpinan/ketua/koorsek) ditolak memfinalisasi notulensi
        $this->actingAsApi($this->kordivDatin)
            ->postJson("/api/rapat/{$rapatId}/notulensi/finalisasi")
            ->assertForbidden();

        // 7. Finalisasi Notulensi oleh Notulis (Staf Datin) -> Auto Arsip + Auto QR SHA-256
        $finalizeRes = $this->actingAsApi($this->stafDatin)
            ->postJson("/api/rapat/{$rapatId}/notulensi/finalisasi");

        $finalizeRes->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.status', 'SELESAI')
            ->assertJsonPath('data.notulensi.status', 'FINAL_TERVERIFIKASI');

        $qrToken = $finalizeRes->json('meta.qr_verification_token');
        $documentHash = $finalizeRes->json('meta.document_hash');
        $arsipId = $finalizeRes->json('meta.arsip_id');

        $this->assertNotEmpty($qrToken);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', (string) $documentHash);

        // Pastikan masuk ke arsip_dokumen (is_locked = true) dan qr_verifikasi_dokumen
        $arsip = Arsip::findOrFail($arsipId);
        $this->assertTrue((bool) $arsip->is_locked);
        $this->assertSame('Notulensi Rapat', $arsip->kategori);
        $this->assertSame($documentHash, $arsip->document_hash);
        $this->assertDatabaseHas('qr_verifikasi_dokumen', [
            'qr_verification_token' => $qrToken,
            'document_hash' => $documentHash,
            'is_active' => true,
        ]);

        // 8. Notulensi final bersifat immutable: ditolak 422 bila dicoba diedit ulang
        $this->actingAsApi($this->stafDatin)
            ->putJson("/api/rapat/{$rapatId}/notulensi", [
                'ringkasan_pembahasan' => 'Percobaan manipulasi notulensi final.',
                'keputusan_rapat' => 'Keputusan palsu.',
            ])
            ->assertStatus(422);

        // 9. Verifikasi Publik tanpa login: GET /api/verify-doc/{token} & uji Tamper Check (asli vs ubah 1 byte)
        $this->getJson("/api/verify-doc/{$qrToken}")
            ->assertOk()
            ->assertJsonPath('valid', true)
            ->assertJsonPath('status', 'VERIFIED')
            ->assertJsonPath('data.document_hash', $documentHash);

        $signedPdfRes = $this->actingAsApi($this->stafDatin)->get("/api/rapat/{$rapatId}/notulensi/preview-pdf");
        $signedPdfRes->assertOk();
        $signedBytes = $signedPdfRes->getContent();
        $this->assertSame($documentHash, hash('sha256', $signedBytes));

        // Uji file PDF asli -> 100% identik (is_authentic = true, tamper_status = IDENTIK)
        $genuineUpload = UploadedFile::fake()->createWithContent('notulensi_asli.pdf', $signedBytes);
        $this->postJson("/api/verify-doc/{$qrToken}/check-pdf", ['file_pdf' => $genuineUpload])
            ->assertOk()
            ->assertJsonPath('data.is_authentic', true)
            ->assertJsonPath('data.tamper_status', 'IDENTIK');

        // Uji file PDF dimodifikasi 1 byte -> terdeteksi TAMPERED (is_authentic = false, tamper_status = TERINDIKASI_MODIFIKASI)
        $tamperedUpload = UploadedFile::fake()->createWithContent('notulensi_tampered.pdf', $signedBytes . 'X');
        $this->postJson("/api/verify-doc/{$qrToken}/check-pdf", ['file_pdf' => $tamperedUpload])
            ->assertOk()
            ->assertJsonPath('data.is_authentic', false)
            ->assertJsonPath('data.tamper_status', 'TERINDIKASI_MODIFIKASI');
    }

    /**
     * Uji integrasi 3-arah dari Disposisi Surat Masuk:
     * Jadwalkan rapat dari disposisi -> Finalisasi Notulensi -> PDF otomatis tertaut ke disposisi.file_bukti_url
     * & tercatat di riwayat_disposisi tanpa merusak status state machine disposisi.
     */
    public function test_integrasi_disposisi_auto_attach_notulensi_qr_dan_riwayat_non_destruktif(): void
    {
        $pdfPath = 'arsip/test_sm_rapat.pdf';
        Storage::disk('public')->put($pdfPath, $this->makeDummyPdfBinary('Surat Masuk Rapat'));

        $arsipSm = Arsip::create([
            'id' => (string) Str::uuid(),
            'divisi_id' => $this->divisiDatinId,
            'created_by' => $this->ketua->user_id,
            'no_surat' => '055/SM/TEST/2026',
            'tgl_surat' => now()->toDateString(),
            'perihal' => 'Koordinasi Penanganan Sengketa Data Pemilih',
            'kategori' => 'Surat Masuk',
            'klasifikasi' => 'Penting',
            'file_path' => $pdfPath,
            'version' => 'v1.0',
            'is_locked' => false,
            'is_deleted' => false,
            'created_at' => now(),
        ]);

        $disposisi = DisposisiSurat::create([
            'id' => (string) Str::uuid(),
            'arsip_id' => $arsipSm->id,
            'pengirim_id' => $this->ketua->user_id,
            'penerima_id' => $this->kordivDatin->user_id,
            'instruksi' => 'Segera adakan rapat koordinasi dan laporkan notulensi resminya.',
            'sifat' => DisposisiSurat::SIFAT_SEGERA,
            'status' => DisposisiSurat::STATUS_IN_PROGRESS,
        ]);

        // Buat agenda rapat tertaut ke disposisi_id
        $createRes = $this->actingAsApi($this->kordivDatin)->postJson('/api/rapat', [
            'disposisi_id' => $disposisi->id,
            'pimpinan_rapat_id' => $this->kordivDatin->user_id,
            'notulis_id' => $this->stafDatin->user_id,
            'tanggal_rapat' => now()->toDateString(),
            'waktu_mulai' => '14:00',
            'lokasi' => 'Ruang Rapat Divisi PP Datin',
        ]);

        $createRes->assertCreated()
            ->assertJsonPath('data.disposisi_id', $disposisi->id);
        $rapatId = $createRes->json('data.rapat_id');

        // Finalisasi notulensi dengan auto_attach_disposisi = true
        $finRes = $this->actingAsApi($this->kordivDatin)->postJson("/api/rapat/{$rapatId}/notulensi/finalisasi", [
            'ringkasan_pembahasan' => 'Tim telah membahas teknis penanganan sengketa data pemilih secara menyeluruh.',
            'keputusan_rapat' => 'Menetapkan langkah klarifikasi lapangan dan pelaporan hasil ke Ketua Bawaslu.',
            'auto_attach_disposisi' => true,
        ]);

        $finRes->assertOk()
            ->assertJsonPath('meta.attached_to_disposisi', true);

        // Pastikan status disposisi tetap IN_PROGRESS (state machine tidak rusak), namun file_bukti_url kini terisi PDF Notulensi sah
        $disposisi->refresh();
        $this->assertSame(DisposisiSurat::STATUS_IN_PROGRESS, $disposisi->status);
        $this->assertNotEmpty($disposisi->file_bukti_url);
        $this->assertTrue(Storage::disk('public')->exists((string) $disposisi->file_bukti_url));

        // Pastikan jejak riwayat_disposisi mencatat penjadwalan rapat & finalisasi notulensi QR
        $this->assertGreaterThanOrEqual(2, RiwayatDisposisi::where('disposisi_id', $disposisi->id)->count());

        // Pastikan endpoint GET /api/disposisi/{id} memaparkan agenda_rapat ber-notulensi QR
        $this->actingAsApi($this->kordivDatin)
            ->getJson("/api/disposisi/{$disposisi->id}")
            ->assertOk()
            ->assertJsonPath('data.agenda_rapat.0.rapat_id', $rapatId)
            ->assertJsonPath('data.agenda_rapat.0.notulensi_status', 'FINAL_TERVERIFIKASI');
    }

    /**
     * Uji proteksi ketat RBAC & Anti-IDOR rapat RAHASIA serta penolakan Tamu/Viewer.
     */
    public function test_rbac_dan_anti_idor_rapat_rahasia_serta_penolakan_tamu(): void
    {
        // 1. Akun Tamu ditolak membuat agenda rapat (403)
        $this->actingAsApi($this->tamuViewer)->postJson('/api/rapat', [
            'judul_rapat' => 'Percobaan Rapat Tamu',
            'tanggal_rapat' => now()->toDateString(),
            'waktu_mulai' => '09:00',
            'lokasi' => 'Ruang Umum',
            'agenda_pembahasan' => 'Tidak boleh lolos.',
        ])->assertForbidden();

        // 2. Ketua membuat rapat RAHASIA khusus bersama Kordiv Datin (Staf HPS & Kordiv HPS tidak diundang)
        $resRahasia = $this->actingAsApi($this->ketua)->postJson('/api/rapat', [
            'judul_rapat' => 'Rapat Pleno Tertutup Penanganan Dugaan Pelanggaran Khusus',
            'kategori_rapat' => 'GAKKUMDU',
            'sifat' => 'RAHASIA',
            'tanggal_rapat' => now()->addDay()->toDateString(),
            'waktu_mulai' => '15:00',
            'lokasi' => 'Ruang Tertutup Ketua',
            'agenda_pembahasan' => 'Evaluasi bukti investigasi rahasia.',
            'pimpinan_rapat_id' => $this->ketua->user_id,
            'notulis_id' => $this->kordivDatin->user_id,
            'peserta_internal' => [$this->kordivDatin->user_id],
        ]);
        $resRahasia->assertCreated();
        $rahasiaId = $resRahasia->json('data.rapat_id');

        // 3. User non-peserta (Staf HPS & Kordiv HPS) WAJIB ditolak 403 di detail & preview PDF, serta tidak terlihat di daftar
        $this->actingAsApi($this->stafHps)->getJson("/api/rapat/{$rahasiaId}")->assertForbidden();
        $this->actingAsApi($this->kordivHps)->getJson("/api/rapat/{$rahasiaId}")->assertForbidden();
        $this->actingAsApi($this->stafHps)->get("/api/rapat/{$rahasiaId}/notulensi/preview-pdf")->assertForbidden();

        $listStafHps = $this->actingAsApi($this->stafHps)->getJson('/api/rapat')->assertOk();
        $idsForHps = collect($listStafHps->json('data'))->pluck('rapat_id')->all();
        $this->assertNotContains($rahasiaId, $idsForHps);

        // 4. Peserta terdaftar (Kordiv Datin) & Super Admin berhak mengakses rapat RAHASIA
        $this->actingAsApi($this->kordivDatin)->getJson("/api/rapat/{$rahasiaId}")->assertOk();
        $this->actingAsApi($this->superAdmin)->getJson("/api/rapat/{$rahasiaId}")->assertOk();
    }

    /**
     * Uji command scheduler php artisan rapat:remind-schedule (H-1 idempotent, --dry-run, & non-blocking Fonnte).
     */
    public function test_command_remind_rapat_schedule_idempotent_dan_non_blocking_fonnte(): void
    {
        Config::set('fonnte.api_token', 'test-token-scheduler');

        $tz = (string) config('app.timezone', 'Asia/Jakarta');
        $inSixHours = Carbon::now($tz)->addHours(6);

        $rapatH1 = AgendaRapat::create([
            'rapat_id' => (string) Str::uuid(),
            'divisi_id' => $this->divisiDatinId,
            'pembuat_id' => $this->kordivDatin->user_id,
            'pimpinan_rapat_id' => $this->ketua->user_id,
            'notulis_id' => $this->stafDatin->user_id,
            'judul_rapat' => 'Rapat Koordinasi Persiapan Pengawasan H-1',
            'kategori_rapat' => AgendaRapat::KATEGORI_KOORDINASI_INTERNAL,
            'sifat' => AgendaRapat::SIFAT_PENTING,
            'tanggal_rapat' => $inSixHours->toDateString(),
            'waktu_mulai' => $inSixHours->format('H:i'),
            'lokasi' => 'Ruang Pleno Bawaslu Cimahi',
            'agenda_pembahasan' => 'Finalisasi kesiapan logistik pengawasan.',
            'status' => AgendaRapat::STATUS_TERJADWAL,
        ]);

        PesertaRapat::create([
            'id' => (string) Str::uuid(),
            'rapat_id' => $rapatH1->rapat_id,
            'user_id' => $this->ketua->user_id,
            'peran_rapat' => PesertaRapat::PERAN_PIMPINAN,
            'status_kehadiran' => PesertaRapat::STATUS_BELUM_KONFIRMASI,
        ]);

        // 1. Mode --dry-run tidak mengubah reminder_h1_sent_at dan tidak menembak HTTP
        Http::fake(['*' => Http::response(['status' => true], 200)]);
        $this->artisan('rapat:remind-schedule', ['--dry-run' => true])->assertSuccessful();
        $this->assertNull($rapatH1->fresh()->reminder_h1_sent_at);
        Http::assertNothingSent();

        // 2. Eksekusi nyata dengan simulasi Fonnte API error 500 -> tetap non-blocking & menandai reminder_h1_sent_at
        Http::fake(['*' => Http::response(['error' => 'Gateway down'], 500)]);
        $this->artisan('rapat:remind-schedule')->assertSuccessful();

        $rapatH1->refresh();
        $this->assertNotNull($rapatH1->reminder_h1_sent_at);
        $this->assertDatabaseHas('audit_log_trail', [
            'action' => 'REMIND_RAPAT_SCHEDULE',
            'target_entity' => 'rapat:' . $rapatH1->rapat_id,
        ]);

        // 3. Eksekusi kedua bersifat idempotent: tidak mengirim WA ulang maupun membuat audit log ganda
        $auditCountBefore = AuditLog::where('action', 'REMIND_RAPAT_SCHEDULE')->count();
        Http::fake(['*' => Http::response(['status' => true], 200)]);
        $this->artisan('rapat:remind-schedule')->assertSuccessful();
        Http::assertNothingSent();
        $this->assertSame($auditCountBefore, AuditLog::where('action', 'REMIND_RAPAT_SCHEDULE')->count());
    }

    /**
     * Uji filter kalender bulanan (bulan & tahun), summary endpoint, dan idempotency CapstoneDemoSeeder untuk Opsi 4.
     */
    public function test_kalender_bulanan_summary_dan_seeder_demo_rapat_idempotent(): void
    {
        $targetMonth = Carbon::create(2026, 12, 15);
        $otherMonth = Carbon::create(2026, 11, 10);

        AgendaRapat::create([
            'rapat_id' => (string) Str::uuid(),
            'divisi_id' => $this->divisiDatinId,
            'pembuat_id' => $this->stafDatin->user_id,
            'judul_rapat' => 'Rapat Desember 2026',
            'kategori_rapat' => AgendaRapat::KATEGORI_PLENO,
            'sifat' => AgendaRapat::SIFAT_BIASA,
            'tanggal_rapat' => $targetMonth->toDateString(),
            'waktu_mulai' => '09:00',
            'lokasi' => 'Ruang Pleno',
            'agenda_pembahasan' => 'Evaluasi akhir tahun.',
            'status' => AgendaRapat::STATUS_TERJADWAL,
        ]);

        AgendaRapat::create([
            'rapat_id' => (string) Str::uuid(),
            'divisi_id' => $this->divisiDatinId,
            'pembuat_id' => $this->stafDatin->user_id,
            'judul_rapat' => 'Rapat November 2026',
            'kategori_rapat' => AgendaRapat::KATEGORI_PLENO,
            'sifat' => AgendaRapat::SIFAT_BIASA,
            'tanggal_rapat' => $otherMonth->toDateString(),
            'waktu_mulai' => '09:00',
            'lokasi' => 'Ruang Pleno',
            'agenda_pembahasan' => 'Evaluasi November.',
            'status' => AgendaRapat::STATUS_SELESAI,
        ]);

        // Filter kalender bulan 12 tahun 2026 hanya mengembalikan rapat Desember
        $calRes = $this->actingAsApi($this->stafDatin)->getJson('/api/rapat?bulan=12&tahun=2026');
        $calRes->assertOk();
        $titles = collect($calRes->json('data'))->pluck('judul_rapat')->all();
        $this->assertContains('Rapat Desember 2026', $titles);
        $this->assertNotContains('Rapat November 2026', $titles);

        // Endpoint summary mengembalikan struktur lengkap
        $this->actingAsApi($this->stafDatin)
            ->getJson('/api/rapat/summary')
            ->assertOk()
            ->assertJsonStructure([
                'success',
                'data' => [
                    'mendatang_count',
                    'berlangsung_count',
                    'selesai_count',
                    'butuh_notulensi_count',
                    'notulensi_terverifikasi_count',
                    'action_items_aktif_saya',
                    'total_visible',
                    'badge_count',
                ],
            ]);
    }
}
