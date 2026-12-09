<?php

namespace App\Services;

use App\Models\AgendaRapat;
use App\Models\Arsip;
use App\Models\AuditLog;
use App\Models\DisposisiSurat;
use App\Models\RiwayatDisposisi;
use App\Models\SuratKeluarDraft;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

class DisposisiService
{
    // Layanan pengiriman notifikasi WhatsApp otomatis melalui gateway Fonnte
    protected FonnteService $fonnteService;

    public function __construct(FonnteService $fonnteService)
    {
        $this->fonnteService = $fonnteService;
    }
    /**
     * Memeriksa apakah pengguna berhak melihat suatu rekaman disposisi.
     * Dokumen disposisi bersifat RAHASIA hanya dapat diakses pengirim, penerima langsung, dan Super Admin.
     */
    public function canViewDisposisi(User $user, DisposisiSurat $disposisi): bool
    {
        if ($user->isSuperAdmin()) {
            return true;
        }

        $isParticipant = $disposisi->pengirim_id === $user->user_id
            || $disposisi->penerima_id === $user->user_id;

        if ($disposisi->isRahasia()) {
            return $isParticipant;
        }

        // Untuk disposisi non-rahasia, pimpinan dan peserta rantai/pegawai internal dapat melihat timeline
        return $isParticipant
            || $user->isPimpinan()
            || $user->isKepalaDivisi()
            || $this->isInSameDocumentChain($user, $disposisi->arsip_id)
            || !$user->isTamu();
    }

    /**
     * Mengecek apakah pengguna terlibat dalam rantai disposisi pada dokumen yang sama.
     */
    protected function isInSameDocumentChain(User $user, string $arsipId): bool
    {
        return DisposisiSurat::where('arsip_id', $arsipId)
            ->where(function ($q) use ($user) {
                $q->where('pengirim_id', $user->user_id)
                    ->orWhere('penerima_id', $user->user_id);
            })
            ->exists();
    }

    /**
     * Membuat instruksi disposisi baru (tingkat pimpinan) atau meneruskan sub-disposisi berjenjang.
     * Seluruh penulisan disposisi dan riwayat audit dibungkus dalam transaksi database atomik.
     */
    public function createDisposisi(User $actor, array $data, string $ip): array
    {
        $arsip = Arsip::with('divisi')->findOrFail($data['arsip_id']);

        // Pastikan dokumen target adalah kategori Surat Masuk
        $kategoriNormalized = strtolower(trim((string) $arsip->kategori));
        if (!in_array($kategoriNormalized, ['surat masuk', 'surat_masuk'], true)) {
            throw new UnprocessableEntityHttpException(
                'Disposisi hanya dapat dibuat untuk dokumen berkategori Surat Masuk.'
            );
        }

        $parent = null;
        $isSubDisposisi = !empty($data['parent_id']);

        if ($isSubDisposisi) {
            // Penerusan sub-disposisi berjenjang (Kepala Divisi/Kasubag, Pimpinan, Super Admin)
            if (!$actor->canForwardDisposisi()) {
                throw new AccessDeniedHttpException(
                    'Akses ditolak: Anda tidak memiliki kewenangan meneruskan sub-disposisi.'
                );
            }

            $parent = DisposisiSurat::findOrFail($data['parent_id']);

            if ($parent->arsip_id !== $arsip->id) {
                throw new UnprocessableEntityHttpException(
                    'Disposisi induk tidak sesuai dengan dokumen surat masuk yang dipilih.'
                );
            }

            if ($parent->status === DisposisiSurat::STATUS_CANCELLED) {
                throw new UnprocessableEntityHttpException(
                    'Disposisi yang sudah dibatalkan tidak dapat diteruskan.'
                );
            }

            // Kepala Divisi hanya dapat meneruskan disposisi yang ditujukan kepadanya
            if (!$actor->isSuperAdmin() && !$actor->isPimpinan() && $parent->penerima_id !== $actor->user_id) {
                throw new AccessDeniedHttpException(
                    'Akses ditolak: Anda hanya dapat meneruskan disposisi yang ditujukan kepada Anda.'
                );
            }
        } else {
            // Pembuatan disposisi awal atas surat masuk (hanya Pimpinan / Super Admin)
            if (!$actor->canCreateInitialDisposisi()) {
                throw new AccessDeniedHttpException(
                    'Akses ditolak: Hanya Pimpinan (Ketua/Koordinator Sekretariat) atau Super Admin yang dapat membuat disposisi awal.'
                );
            }
        }

        // Validasi calon penerima disposisi
        $penerima = User::with('divisi')->findOrFail($data['penerima_id']);
        if ($penerima->status_aktif === false) {
            throw new UnprocessableEntityHttpException('Akun penerima disposisi sedang tidak aktif.');
        }
        if ($penerima->isTamu()) {
            throw new UnprocessableEntityHttpException('Akun dengan role Tamu tidak dapat menerima disposisi.');
        }
        if ($penerima->user_id === $actor->user_id) {
            throw new UnprocessableEntityHttpException('Anda tidak dapat mengirim disposisi kepada diri sendiri.');
        }

        $now = Carbon::now();
        $sifat = strtoupper((string) $data['sifat']);
        // Cegah penurunan klasifikasi kerahasiaan apabila disposisi induk bersifat RAHASIA
        if ($parent && $parent->isRahasia()) {
            $sifat = DisposisiSurat::SIFAT_RAHASIA;
        }
        $batasWaktu = !empty($data['batas_waktu'])
            ? Carbon::parse($data['batas_waktu'])->timezone((string) config('app.timezone', 'Asia/Jakarta'))
            : null;

        // Eksekusi transaksi atomik: simpan disposisi + catat riwayat append-only
        $disposisi = DB::transaction(function () use ($actor, $arsip, $parent, $isSubDisposisi, $penerima, $data, $sifat, $batasWaktu, $now) {
            $newDisposisi = DisposisiSurat::create([
                'id' => (string) Str::uuid(),
                'arsip_id' => $arsip->id,
                'parent_id' => $parent?->id,
                'pengirim_id' => $actor->user_id,
                'penerima_id' => $penerima->user_id,
                'instruksi' => trim((string) $data['instruksi']),
                'catatan_pimpinan' => isset($data['catatan_pimpinan']) && trim((string) $data['catatan_pimpinan']) !== ''
                    ? trim((string) $data['catatan_pimpinan'])
                    : null,
                'sifat' => $sifat,
                'status' => DisposisiSurat::STATUS_PENDING,
                'batas_waktu' => $batasWaktu,
            ]);

            $keteranganAwal = $isSubDisposisi
                ? sprintf(
                    'Sub-disposisi diteruskan oleh %s (%s) kepada %s (%s) dengan sifat %s.',
                    $actor->getDisplayName(),
                    $actor->role,
                    $penerima->getDisplayName(),
                    $penerima->role,
                    $sifat
                )
                : sprintf(
                    'Disposisi dibuat oleh %s (%s) kepada %s (%s) dengan sifat %s.',
                    $actor->getDisplayName(),
                    $actor->role,
                    $penerima->getDisplayName(),
                    $penerima->role,
                    $sifat
                );

            // Rekam jejak awal ke tabel immutable riwayat_disposisi
            RiwayatDisposisi::create([
                'id' => (string) Str::uuid(),
                'disposisi_id' => $newDisposisi->id,
                'actor_id' => $actor->user_id,
                'status_lama' => null,
                'status_baru' => DisposisiSurat::STATUS_PENDING,
                'keterangan' => $keteranganAwal,
                'created_at' => $now,
            ]);

            // Jika merupakan penerusan dari parent disposisi, catat log penerusan dan perbarui status parent bila masih PENDING
            if ($parent) {
                $statusLamaParent = $parent->status;
                if ($parent->status === DisposisiSurat::STATUS_PENDING) {
                    $parent->update([
                        'status' => DisposisiSurat::STATUS_READ,
                        'read_at' => $parent->read_at ?? $now,
                    ]);
                }

                RiwayatDisposisi::create([
                    'id' => (string) Str::uuid(),
                    'disposisi_id' => $parent->id,
                    'actor_id' => $actor->user_id,
                    'status_lama' => $statusLamaParent,
                    'status_baru' => $parent->status,
                    'keterangan' => sprintf(
                        'Instruksi diteruskan (sub-disposisi) kepada %s (%s).',
                        $penerima->getDisplayName(),
                        $penerima->role
                    ),
                    'created_at' => $now,
                ]);
            }

            return $newDisposisi;
        });

        $disposisi->load([
            'arsip.divisi',
            'pengirim.divisi',
            'penerima.divisi',
            'parent.pengirim',
            'riwayat.actor',
        ]);

        // Hook pasca-transaksi (akan dimanfaatkan untuk notifikasi WA non-blocking & audit trail)
        $afterHooks = $this->afterCreateHooks($actor, $disposisi, $isSubDisposisi, $ip);

        return [
            'disposisi' => $this->formatDisposisi($disposisi),
            'meta' => $afterHooks,
        ];
    }

    /**
     * Hook ekstensi pasca pembuatan disposisi:
     * 1) Mencatat aktivitas ke tabel audit_log_trail eksisting.
     * 2) Mengirim notifikasi WhatsApp otomatis via FonnteService secara non-blocking (try-catch).
     */
    protected function afterCreateHooks(User $actor, DisposisiSurat $disposisi, bool $isSubDisposisi, string $ip): array
    {
        $action = $isSubDisposisi ? 'FORWARD_DISPOSISI' : 'CREATE_DISPOSISI';
        $noSurat = $disposisi->arsip?->no_surat ?? '-';
        $penerimaNama = $disposisi->penerima?->getDisplayName() ?? '-';

        // Catat aktivitas ke audit_log_trail secara aman
        $this->recordAuditLog(
            $actor,
            $action,
            'disposisi:' . $disposisi->id,
            sprintf(
                '%s surat %s kepada %s (Sifat: %s)',
                $isSubDisposisi ? 'Penerusan sub-disposisi' : 'Pembuatan disposisi',
                $noSurat,
                $penerimaNama,
                $disposisi->sifat
            ),
            $ip
        );

        // Kirim notifikasi WhatsApp otomatis via FonnteService secara non-blocking (try-catch)
        $waNotified = false;
        $waInfo = 'Nomor WhatsApp penerima belum terdaftar.';
        $targetPhone = trim((string) ($disposisi->penerima?->whatsapp_number ?? ''));

        if ($targetPhone !== '') {
            try {
                $frontendBase = rtrim((string) config('app.frontend_url', 'http://localhost:4200'), '/');
                $batasWaktuLabel = $disposisi->batas_waktu
                    ? $disposisi->batas_waktu->copy()->timezone('Asia/Jakarta')->format('d/m/Y H:i') . ' WIB'
                    : 'Tidak ditentukan';

                $waResult = $this->fonnteService->sendDisposisiAlert($targetPhone, [
                    'is_sub_disposisi' => $isSubDisposisi,
                    'no_surat' => $noSurat,
                    'perihal' => $disposisi->arsip?->perihal ?? '-',
                    'pengirim_nama' => $actor->getDisplayName(),
                    'pengirim_role' => $actor->role,
                    'sifat' => $disposisi->sifat,
                    'instruksi' => $disposisi->instruksi,
                    'batas_waktu' => $batasWaktuLabel,
                    'app_url' => $frontendBase . '/dashboard/disposisi',
                ]);

                $waNotified = (bool) ($waResult['success'] ?? false);
                $waInfo = $waNotified
                    ? 'Notifikasi WhatsApp berhasil dikirim ke penerima.'
                    : (string) ($waResult['message'] ?? 'Notifikasi WhatsApp tidak terkirim (API Fonnte tidak aktif/terkonfigurasi).');
            } catch (\Throwable $e) {
                // Isolasi kegagalan layanan eksternal agar transaksi database disposisi tetap aman
                Log::warning('Kegagalan pengiriman notifikasi WA disposisi diabaikan (non-blocking): ' . $e->getMessage());
                $waNotified = false;
                $waInfo = 'Notifikasi WhatsApp dilewati karena kendala layanan eksternal.';
            }
        }

        return [
            'whatsapp_notified' => $waNotified,
            'whatsapp_info' => $waInfo,
        ];
    }

    /**
     * Hook ekstensi pasca perubahan status disposisi untuk mencatat ke audit_log_trail.
     */
    protected function afterStatusChangedHooks(User $actor, DisposisiSurat $disposisi, string $action, string $reason, string $ip): void
    {
        $this->recordAuditLog($actor, $action, 'disposisi:' . $disposisi->id, $reason, $ip);
    }

    /**
     * Helper pencatatan jejak audit ke tabel audit_log_trail eksisting.
     */
    protected function recordAuditLog(User $actor, string $action, string $targetEntity, string $reason, string $ip): void
    {
        try {
            AuditLog::create([
                'log_id' => (string) Str::uuid(),
                'actor_id' => $actor->user_id,
                'action' => $action,
                'target_entity' => substr($targetEntity, 0, 100),
                'ip_address' => $ip,
                'reason' => $reason,
                'timestamp' => Carbon::now(),
            ]);
        } catch (\Throwable $e) {
            Log::warning('Gagal mencatat audit_log_trail untuk disposisi: ' . $e->getMessage());
        }
    }

    /**
     * Mengambil daftar disposisi untuk Inbox (masuk), Terkirim (sent), atau Monitoring Pimpinan.
     */
    public function getInbox(User $user, array $filters = []): array
    {
        $tab = strtolower((string) ($filters['tab'] ?? 'inbox'));

        $withRelations = [
            'arsip.divisi',
            'pengirim.divisi',
            'penerima.divisi',
            'parent.pengirim',
        ];
        if (Schema::hasTable('surat_keluar_draft')) {
            $withRelations[] = 'suratKeluarDrafts.arsip';
        }
        if (Schema::hasTable('agenda_rapat')) {
            $withRelations[] = 'agendaRapats.notulensi.arsip';
        }

        $query = DisposisiSurat::with($withRelations)->withCount('children');

        if ($tab === 'sent') {
            $query->where('pengirim_id', $user->user_id);
        } elseif ($tab === 'monitoring' && ($user->isSuperAdmin() || $user->isPimpinan())) {
            // Pimpinan non-SuperAdmin tidak boleh melihat disposisi RAHASIA yang tidak melibatkannya
            if (!$user->isSuperAdmin()) {
                $query->where(function ($q) use ($user) {
                    $q->where('sifat', '!=', DisposisiSurat::SIFAT_RAHASIA)
                        ->orWhere('pengirim_id', $user->user_id)
                        ->orWhere('penerima_id', $user->user_id);
                });
            }
        } else {
            // Default: disposisi masuk milik pengguna yang sedang login
            $tab = 'inbox';
            $query->where('penerima_id', $user->user_id);
        }

        // Filter berdasarkan status disposisi
        if (!empty($filters['status'])) {
            $query->where('status', strtoupper((string) $filters['status']));
        }

        // Filter berdasarkan sifat urgensi
        if (!empty($filters['sifat'])) {
            $query->where('sifat', strtoupper((string) $filters['sifat']));
        }

        // Filter pencarian kata kunci (nomor surat, perihal, atau instruksi)
        if (!empty($filters['search'])) {
            $keyword = '%' . strtolower(trim((string) $filters['search'])) . '%';
            $query->where(function ($q) use ($keyword) {
                $q->whereRaw('LOWER(instruksi) LIKE ?', [$keyword])
                    ->orWhereHas('arsip', function ($qa) use ($keyword) {
                        $qa->whereRaw('LOWER(no_surat) LIKE ?', [$keyword])
                            ->orWhereRaw('LOWER(perihal) LIKE ?', [$keyword]);
                    });
            });
        }

        // Filter kondisi tenggat waktu (overdue atau due_soon H-1) untuk disposisi aktif
        $deadlineFilter = strtolower(trim((string) ($filters['deadline'] ?? '')));
        if ($deadlineFilter === 'overdue') {
            $query->whereNotIn('status', [DisposisiSurat::STATUS_COMPLETED, DisposisiSurat::STATUS_CANCELLED])
                ->whereNotNull('batas_waktu')
                ->where('batas_waktu', '<', Carbon::now());
        } elseif ($deadlineFilter === 'due_soon') {
            $now = Carbon::now();
            $query->whereNotIn('status', [DisposisiSurat::STATUS_COMPLETED, DisposisiSurat::STATUS_CANCELLED])
                ->whereNotNull('batas_waktu')
                ->where('batas_waktu', '>=', $now)
                ->where('batas_waktu', '<=', $now->copy()->addHours(24));
        }

        $items = $query->orderBy('created_at', 'desc')->get();

        // Hitung jumlah badge belum dibaca (status PENDING pada inbox milik pengguna)
        $unreadCount = DisposisiSurat::where('penerima_id', $user->user_id)
            ->where('status', DisposisiSurat::STATUS_PENDING)
            ->count();

        // Ringkasan KPI kotak masuk pengguna
        $inboxSummaryRaw = DisposisiSurat::where('penerima_id', $user->user_id)->get();
        $summary = [
            'total_inbox' => $inboxSummaryRaw->count(),
            'unread_count' => $unreadCount,
            'read_count' => $inboxSummaryRaw->where('status', DisposisiSurat::STATUS_READ)->count(),
            'in_progress_count' => $inboxSummaryRaw->where('status', DisposisiSurat::STATUS_IN_PROGRESS)->count(),
            'completed_count' => $inboxSummaryRaw->where('status', DisposisiSurat::STATUS_COMPLETED)->count(),
            'due_soon_count' => $inboxSummaryRaw->filter(fn (DisposisiSurat $d) => $d->isDueSoon())->count(),
            'overdue_count' => $inboxSummaryRaw->filter(fn (DisposisiSurat $d) => $d->isOverdue())->count(),
            'total_sent' => DisposisiSurat::where('pengirim_id', $user->user_id)->count(),
        ];

        // Ringkasan monitoring lintas divisi khusus Pimpinan & Super Admin (menghormati privasi RAHASIA)
        $monitoringSummary = null;
        if ($user->isSuperAdmin() || $user->isPimpinan()) {
            $monQuery = DisposisiSurat::query();
            if (!$user->isSuperAdmin()) {
                $monQuery->where(function ($q) use ($user) {
                    $q->where('sifat', '!=', DisposisiSurat::SIFAT_RAHASIA)
                        ->orWhere('pengirim_id', $user->user_id)
                        ->orWhere('penerima_id', $user->user_id);
                });
            }
            $monRaw = $monQuery->get();
            $monitoringSummary = [
                'total_all' => $monRaw->count(),
                'pending_count' => $monRaw->where('status', DisposisiSurat::STATUS_PENDING)->count(),
                'read_count' => $monRaw->where('status', DisposisiSurat::STATUS_READ)->count(),
                'in_progress_count' => $monRaw->where('status', DisposisiSurat::STATUS_IN_PROGRESS)->count(),
                'completed_count' => $monRaw->where('status', DisposisiSurat::STATUS_COMPLETED)->count(),
                'cancelled_count' => $monRaw->where('status', DisposisiSurat::STATUS_CANCELLED)->count(),
                'due_soon_count' => $monRaw->filter(fn (DisposisiSurat $d) => $d->isDueSoon())->count(),
                'overdue_count' => $monRaw->filter(fn (DisposisiSurat $d) => $d->isOverdue())->count(),
            ];
        }

        return [
            'tab' => $tab,
            'unread_count' => $unreadCount,
            'summary' => $summary,
            'monitoring_summary' => $monitoringSummary,
            'items' => $items->map(fn (DisposisiSurat $d) => $this->formatDisposisi($d))->values()->all(),
        ];
    }

    /**
     * Mengambil detail satu disposisi dan otomatis mengubah status PENDING -> READ saat pertama dibuka penerima.
     */
    public function getDetailAndMarkRead(User $user, string $disposisiId, string $ip): array
    {
        $detailRelations = [
            'arsip.divisi',
            'pengirim.divisi',
            'penerima.divisi',
            'parent.pengirim',
            'children.penerima.divisi',
            'riwayat.actor.divisi',
        ];
        if (Schema::hasTable('surat_keluar_draft')) {
            $detailRelations[] = 'suratKeluarDrafts.arsip';
        }
        if (Schema::hasTable('agenda_rapat')) {
            $detailRelations[] = 'agendaRapats.notulensi.arsip';
        }

        $disposisi = DisposisiSurat::with($detailRelations)->findOrFail($disposisiId);

        if (!$this->canViewDisposisi($user, $disposisi)) {
            throw new AccessDeniedHttpException(
                'Akses ditolak: Disposisi ini bersifat RAHASIA dan hanya dapat dilihat oleh pengirim, penerima langsung, atau Super Admin.'
            );
        }

        // Auto-mark READ dan rekam waktu baca (read_at) saat penerima membuka detail untuk pertama kali
        if ($disposisi->penerima_id === $user->user_id && $disposisi->status === DisposisiSurat::STATUS_PENDING) {
            $disposisi = $this->executeMarkRead($user, $disposisi, $ip);
        }

        return $this->formatDisposisi($disposisi, true);
    }

    /**
     * Endpoint eksplisit untuk menandai disposisi telah dibaca (PENDING -> READ).
     */
    public function markAsRead(User $user, string $disposisiId, string $ip): array
    {
        $disposisi = DisposisiSurat::findOrFail($disposisiId);

        if ($disposisi->penerima_id !== $user->user_id && !$user->isSuperAdmin()) {
            throw new AccessDeniedHttpException(
                'Akses ditolak: Hanya penerima disposisi yang dapat menandai status baca.'
            );
        }

        if ($disposisi->status === DisposisiSurat::STATUS_PENDING) {
            $disposisi = $this->executeMarkRead($user, $disposisi, $ip);
        } else {
            $disposisi->load(['arsip.divisi', 'pengirim.divisi', 'penerima.divisi', 'riwayat.actor.divisi']);
        }

        return $this->formatDisposisi($disposisi, true);
    }

    /**
     * Menjalankan transaksi atomik perubahan status PENDING -> READ beserta catatan riwayat_disposisi.
     */
    protected function executeMarkRead(User $user, DisposisiSurat $disposisi, string $ip): DisposisiSurat
    {
        $now = Carbon::now();

        DB::transaction(function () use ($user, $disposisi, $now) {
            $disposisi->update([
                'status' => DisposisiSurat::STATUS_READ,
                'read_at' => $now,
            ]);

            RiwayatDisposisi::create([
                'id' => (string) Str::uuid(),
                'disposisi_id' => $disposisi->id,
                'actor_id' => $user->user_id,
                'status_lama' => DisposisiSurat::STATUS_PENDING,
                'status_baru' => DisposisiSurat::STATUS_READ,
                'keterangan' => sprintf('Disposisi dibuka dan dibaca oleh %s.', $user->getDisplayName()),
                'created_at' => $now,
            ]);
        });

        $refreshRelations = [
            'arsip.divisi',
            'pengirim.divisi',
            'penerima.divisi',
            'parent.pengirim',
            'children.penerima.divisi',
            'riwayat.actor.divisi',
        ];
        if (Schema::hasTable('surat_keluar_draft')) {
            $refreshRelations[] = 'suratKeluarDrafts.arsip';
        }
        if (Schema::hasTable('agenda_rapat')) {
            $refreshRelations[] = 'agendaRapats.notulensi.arsip';
        }

        $disposisi->refresh()->load($refreshRelations);

        $this->afterStatusChangedHooks(
            $user,
            $disposisi,
            'READ_DISPOSISI',
            'Disposisi dibaca untuk surat: ' . ($disposisi->arsip?->no_surat ?? $disposisi->arsip_id),
            $ip
        );

        return $disposisi;
    }

    /**
     * Memperbarui status disposisi menjadi IN_PROGRESS atau COMPLETED beserta unggahan bukti tindak lanjut.
     */
    public function updateStatus(
        User $user,
        string $disposisiId,
        array $data,
        ?UploadedFile $fileBukti,
        string $ip
    ): array {
        $disposisi = DisposisiSurat::with('arsip')->findOrFail($disposisiId);

        // Hanya penerima sah (atau Super Admin) yang berwenang memperbarui status pengerjaan
        if ($disposisi->penerima_id !== $user->user_id && !$user->isSuperAdmin()) {
            throw new AccessDeniedHttpException(
                'Akses ditolak: Hanya penerima disposisi yang berhak memperbarui status tindak lanjut.'
            );
        }

        if ($disposisi->status === DisposisiSurat::STATUS_COMPLETED) {
            throw new UnprocessableEntityHttpException('Disposisi ini sudah berstatus COMPLETED dan tidak dapat diubah lagi.');
        }

        if ($disposisi->status === DisposisiSurat::STATUS_CANCELLED) {
            throw new UnprocessableEntityHttpException('Disposisi yang telah dibatalkan tidak dapat diperbarui.');
        }

        $statusBaru = strtoupper((string) $data['status']);
        $statusLama = $disposisi->status;
        $now = Carbon::now();

        // Simpan file bukti tindak lanjut jika disertakan, atau tautkan berkas PDF resmi dari surat balasan terbit
        $fileBuktiPath = $disposisi->file_bukti_url;
        if ($fileBukti) {
            $fileBuktiPath = $fileBukti->store('disposisi/bukti', 'public');
        } elseif (!empty($data['surat_keluar_draft_id']) && Schema::hasTable('surat_keluar_draft')) {
            $draftBalasan = SuratKeluarDraft::where('draft_id', $data['surat_keluar_draft_id'])
                ->where('disposisi_id', $disposisi->id)
                ->first();
            if (
                !$draftBalasan
                || !$draftBalasan->isPublished()
                || !$draftBalasan->signed_file_path
                || !Storage::disk('public')->exists($draftBalasan->signed_file_path)
            ) {
                throw new UnprocessableEntityHttpException(
                    'Surat balasan yang dipilih belum terbit/terverifikasi QR-Code atau tidak tertaut ke disposisi ini.'
                );
            }
            $fileBuktiPath = $draftBalasan->signed_file_path;
        }

        DB::transaction(function () use ($user, $disposisi, $statusLama, $statusBaru, $data, $fileBuktiPath, $now) {
            $updatePayload = [
                'status' => $statusBaru,
                'read_at' => $disposisi->read_at ?? $now,
            ];

            if (!empty($data['laporan_tindak_lanjut'])) {
                $updatePayload['laporan_tindak_lanjut'] = trim((string) $data['laporan_tindak_lanjut']);
            }

            if ($fileBuktiPath) {
                $updatePayload['file_bukti_url'] = $fileBuktiPath;
            }

            if ($statusBaru === DisposisiSurat::STATUS_COMPLETED) {
                $updatePayload['completed_at'] = $now;
            }

            $disposisi->update($updatePayload);

            $keterangan = !empty($data['keterangan'])
                ? trim((string) $data['keterangan'])
                : ($statusBaru === DisposisiSurat::STATUS_COMPLETED
                    ? sprintf(
                        'Tindak lanjut diselesaikan oleh %s. Ringkasan: %s',
                        $user->getDisplayName(),
                        Str::limit(trim((string) ($data['laporan_tindak_lanjut'] ?? '')), 180)
                    )
                    : sprintf('Disposisi mulai dikerjakan (IN_PROGRESS) oleh %s.', $user->getDisplayName()));

            RiwayatDisposisi::create([
                'id' => (string) Str::uuid(),
                'disposisi_id' => $disposisi->id,
                'actor_id' => $user->user_id,
                'status_lama' => $statusLama,
                'status_baru' => $statusBaru,
                'keterangan' => $keterangan,
                'created_at' => $now,
            ]);
        });

        $refreshRelations = [
            'arsip.divisi',
            'pengirim.divisi',
            'penerima.divisi',
            'parent.pengirim',
            'children.penerima.divisi',
            'riwayat.actor.divisi',
        ];
        if (Schema::hasTable('surat_keluar_draft')) {
            $refreshRelations[] = 'suratKeluarDrafts.arsip';
        }
        if (Schema::hasTable('agenda_rapat')) {
            $refreshRelations[] = 'agendaRapats.notulensi.arsip';
        }

        $disposisi->refresh()->load($refreshRelations);

        $auditAction = $statusBaru === DisposisiSurat::STATUS_COMPLETED
            ? 'COMPLETE_DISPOSISI'
            : 'UPDATE_DISPOSISI_STATUS';

        $this->afterStatusChangedHooks(
            $user,
            $disposisi,
            $auditAction,
            sprintf('Status disposisi diubah %s -> %s (Surat: %s)', $statusLama, $statusBaru, $disposisi->arsip?->no_surat ?? '-'),
            $ip
        );

        return $this->formatDisposisi($disposisi, true);
    }

    /**
     * Membatalkan instruksi disposisi dengan alasan wajib (ditolak jika sudah COMPLETED).
     */
    public function cancelDisposisi(User $user, string $disposisiId, string $alasan, string $ip): array
    {
        $disposisi = DisposisiSurat::with('arsip')->findOrFail($disposisiId);

        // Hanya pengirim disposisi, Pimpinan, atau Super Admin yang boleh membatalkan
        $canCancel = $user->isSuperAdmin()
            || $user->isPimpinan()
            || $disposisi->pengirim_id === $user->user_id;

        if (!$canCancel) {
            throw new AccessDeniedHttpException(
                'Akses ditolak: Hanya pengirim disposisi, Pimpinan, atau Super Admin yang berwenang membatalkan disposisi.'
            );
        }

        if ($disposisi->status === DisposisiSurat::STATUS_COMPLETED) {
            throw new UnprocessableEntityHttpException(
                'Disposisi yang sudah selesai (COMPLETED) tidak dapat dibatalkan.'
            );
        }

        if ($disposisi->status === DisposisiSurat::STATUS_CANCELLED) {
            throw new UnprocessableEntityHttpException('Disposisi ini sudah dalam status dibatalkan (CANCELLED).');
        }

        $statusLama = $disposisi->status;
        $now = Carbon::now();
        $alasanClean = trim($alasan);

        DB::transaction(function () use ($user, $disposisi, $statusLama, $alasanClean, $now) {
            $disposisi->update([
                'status' => DisposisiSurat::STATUS_CANCELLED,
                'cancelled_at' => $now,
                'alasan_batal' => $alasanClean,
            ]);

            RiwayatDisposisi::create([
                'id' => (string) Str::uuid(),
                'disposisi_id' => $disposisi->id,
                'actor_id' => $user->user_id,
                'status_lama' => $statusLama,
                'status_baru' => DisposisiSurat::STATUS_CANCELLED,
                'keterangan' => sprintf('Disposisi dibatalkan oleh %s. Alasan: %s', $user->getDisplayName(), $alasanClean),
                'created_at' => $now,
            ]);
        });

        $disposisi->refresh()->load([
            'arsip.divisi',
            'pengirim.divisi',
            'penerima.divisi',
            'parent.pengirim',
            'riwayat.actor.divisi',
        ]);

        $this->afterStatusChangedHooks(
            $user,
            $disposisi,
            'CANCEL_DISPOSISI',
            sprintf('Disposisi dibatalkan (Surat: %s). Alasan: %s', $disposisi->arsip?->no_surat ?? '-', $alasanClean),
            $ip
        );

        return $this->formatDisposisi($disposisi, true);
    }

    /**
     * Mengambil seluruh rantai disposisi dan lini masa (timeline) riwayat audit untuk satu dokumen Surat Masuk.
     * Menerapkan penyaringan otomatis terhadap disposisi bersifat RAHASIA bagi user tidak berwenang.
     */
    public function getTimelineByDokumen(User $user, string $arsipId): array
    {
        $arsip = Arsip::with(['divisi', 'divisiTujuan', 'creator', 'signedBy'])->findOrFail($arsipId);

        $allDisposisi = DisposisiSurat::with([
            'pengirim.divisi',
            'penerima.divisi',
            'parent.pengirim',
            'riwayat.actor.divisi',
        ])
            ->withCount('children')
            ->where('arsip_id', $arsip->id)
            ->orderBy('created_at', 'asc')
            ->get();

        // Terapkan proteksi ketat dokumen disposisi RAHASIA
        $visibleDisposisi = $allDisposisi->filter(
            fn (DisposisiSurat $d) => $this->canViewDisposisi($user, $d)
        )->values();

        $hiddenRahasiaCount = $allDisposisi->count() - $visibleDisposisi->count();

        // Gabungkan seluruh entri riwayat_disposisi dari rantai yang terlihat secara kronologis (ASC)
        $timeline = $visibleDisposisi
            ->flatMap(function (DisposisiSurat $d) {
                return $d->riwayat->map(function (RiwayatDisposisi $log) use ($d) {
                    return [
                        'id' => $log->id,
                        'disposisi_id' => $log->disposisi_id,
                        'parent_id' => $d->parent_id,
                        'sifat' => $d->sifat,
                        'pengirim_nama' => $d->pengirim?->getDisplayName() ?? '-',
                        'penerima_nama' => $d->penerima?->getDisplayName() ?? '-',
                        'status_lama' => $log->status_lama,
                        'status_baru' => $log->status_baru,
                        'keterangan' => $log->keterangan,
                        'created_at' => $log->created_at?->toIso8601String(),
                        'actor' => $log->actor ? [
                            'user_id' => $log->actor->user_id,
                            'name' => $log->actor->getDisplayName(),
                            'role' => $log->actor->role,
                            'divisi' => $log->actor->divisi?->nama_divisi,
                        ] : null,
                    ];
                });
            })
            ->sortBy('created_at')
            ->values()
            ->all();

        return [
            'dokumen' => [
                'id' => $arsip->id,
                'no_surat' => $arsip->no_surat,
                'tgl_surat' => $arsip->tgl_surat,
                'perihal' => $arsip->perihal,
                'kategori' => $arsip->kategori,
                'klasifikasi' => $arsip->klasifikasi,
                'pengirim' => $arsip->pengirim,
                'divisi' => $arsip->divisi?->nama_divisi,
                'divisi_tujuan' => $arsip->divisiTujuan?->nama_divisi,
                'created_at' => $arsip->created_at?->toIso8601String(),
            ],
            'disposisi' => $visibleDisposisi->map(fn (DisposisiSurat $d) => $this->formatDisposisi($d, true))->all(),
            'timeline' => $timeline,
            'hidden_rahasia_count' => $hiddenRahasiaCount,
        ];
    }

    /**
     * Mengambil daftar pegawai/pejabat aktif yang dapat dipilih sebagai penerima disposisi.
     */
    public function getDaftarPenerima(User $actor): array
    {
        if (!$actor->canForwardDisposisi()) {
            throw new AccessDeniedHttpException(
                'Akses ditolak: Anda tidak berwenang melihat daftar tujuan disposisi.'
            );
        }

        $query = User::with('divisi')
            ->where('status_aktif', true)
            ->where('user_id', '!=', $actor->user_id);

        $users = $query->orderBy('role')->orderBy('username')->get()
            ->filter(fn (User $u) => !$u->isTamu())
            ->values();

        // Urutkan agar Kepala Divisi melihat staf divisinya sendiri di bagian atas daftar
        if ($actor->isKepalaDivisi() && !$actor->isPimpinan() && !$actor->isSuperAdmin() && $actor->divisi_id) {
            $users = $users->sortBy(function (User $u) use ($actor) {
                $sameDivision = $u->divisi_id === $actor->divisi_id ? 0 : 1;
                $isStaf = str_contains(strtolower((string) $u->role), 'staf') ? 0 : 1;
                return sprintf('%d-%d-%s', $sameDivision, $isStaf, strtolower($u->getDisplayName()));
            })->values();
        }

        return $users->map(fn (User $u) => [
            'user_id' => $u->user_id,
            'username' => $u->username,
            'name' => $u->getDisplayName(),
            'email' => $u->email,
            'role' => $u->role,
            'divisi_id' => $u->divisi_id,
            'nama_divisi' => $u->divisi?->nama_divisi ?? 'Umum / Tanpa Divisi',
            'has_whatsapp' => !empty($u->whatsapp_number),
            'same_divisi' => $actor->divisi_id && $u->divisi_id === $actor->divisi_id,
        ])->all();
    }

    /**
     * Memastikan pengguna berhak mengunduh berkas bukti tindak lanjut disposisi.
     */
    public function getBuktiFileInfo(User $user, string $disposisiId): array
    {
        $disposisi = DisposisiSurat::with('arsip')->findOrFail($disposisiId);

        if (!$this->canViewDisposisi($user, $disposisi)) {
            throw new AccessDeniedHttpException('Akses ditolak untuk melihat bukti disposisi ini.');
        }

        if (!$disposisi->file_bukti_url || !Storage::disk('public')->exists($disposisi->file_bukti_url)) {
            abort(404, 'Berkas bukti tindak lanjut tidak ditemukan di penyimpanan server.');
        }

        return [
            'full_path' => Storage::disk('public')->path($disposisi->file_bukti_url),
            'relative_path' => $disposisi->file_bukti_url,
            'disposisi' => $disposisi,
        ];
    }

    /**
     * Memformat entitas DisposisiSurat ke struktur JSON konsisten untuk API frontend.
     */
    public function formatDisposisi(DisposisiSurat $d, bool $includeRiwayat = false): array
    {
        $payload = [
            'id' => $d->id,
            'arsip_id' => $d->arsip_id,
            'parent_id' => $d->parent_id,
            'pengirim_id' => $d->pengirim_id,
            'penerima_id' => $d->penerima_id,
            'instruksi' => $d->instruksi,
            'catatan_pimpinan' => $d->catatan_pimpinan,
            'sifat' => $d->sifat,
            'status' => $d->status,
            'batas_waktu' => $d->batas_waktu?->toIso8601String(),
            'is_overdue' => $d->isOverdue(),
            'is_due_soon' => $d->isDueSoon(),
            'deadline_status' => $d->getDeadlineStatus(),
            'reminder_h1_sent_at' => $d->reminder_h1_sent_at?->toIso8601String(),
            'reminder_overdue_sent_at' => $d->reminder_overdue_sent_at?->toIso8601String(),
            'laporan_tindak_lanjut' => $d->laporan_tindak_lanjut,
            'file_bukti_url' => $d->file_bukti_url,
            'has_bukti' => !empty($d->file_bukti_url),
            'read_at' => $d->read_at?->toIso8601String(),
            'completed_at' => $d->completed_at?->toIso8601String(),
            'cancelled_at' => $d->cancelled_at?->toIso8601String(),
            'alasan_batal' => $d->alasan_batal,
            'created_at' => $d->created_at?->toIso8601String(),
            'updated_at' => $d->updated_at?->toIso8601String(),
            'children_count' => $d->children_count ?? ($d->relationLoaded('children') ? $d->children->count() : 0),
            'arsip' => $d->relationLoaded('arsip') && $d->arsip ? [
                'id' => $d->arsip->id,
                'no_surat' => $d->arsip->no_surat,
                'tgl_surat' => $d->arsip->tgl_surat,
                'perihal' => $d->arsip->perihal,
                'kategori' => $d->arsip->kategori,
                'klasifikasi' => $d->arsip->klasifikasi,
                'pengirim' => $d->arsip->pengirim,
                'divisi' => $d->arsip->divisi?->nama_divisi,
                'file_path' => $d->arsip->file_path,
            ] : null,
            'pengirim' => $d->relationLoaded('pengirim') && $d->pengirim ? [
                'user_id' => $d->pengirim->user_id,
                'username' => $d->pengirim->username,
                'name' => $d->pengirim->getDisplayName(),
                'role' => $d->pengirim->role,
                'divisi' => $d->pengirim->divisi?->nama_divisi,
            ] : null,
            'penerima' => $d->relationLoaded('penerima') && $d->penerima ? [
                'user_id' => $d->penerima->user_id,
                'username' => $d->penerima->username,
                'name' => $d->penerima->getDisplayName(),
                'role' => $d->penerima->role,
                'divisi' => $d->penerima->divisi?->nama_divisi,
            ] : null,
            'parent' => $d->relationLoaded('parent') && $d->parent ? [
                'id' => $d->parent->id,
                'instruksi' => $d->parent->instruksi,
                'sifat' => $d->parent->sifat,
                'pengirim_nama' => $d->parent->pengirim?->getDisplayName(),
            ] : null,
            'surat_balasan' => $d->relationLoaded('suratKeluarDrafts')
                ? $d->suratKeluarDrafts->map(fn (SuratKeluarDraft $sk) => [
                    'draft_id' => $sk->draft_id,
                    'jenis_naskah' => $sk->jenis_naskah,
                    'jenis_naskah_label' => $sk->getJenisNaskahLabel(),
                    'perihal' => $sk->perihal,
                    'status' => $sk->status,
                    'versi_revisi' => $sk->versi_revisi,
                    'nomor_surat_resmi' => $sk->nomor_surat_resmi,
                    'arsip_id' => $sk->arsip_id,
                    'qr_verification_token' => $sk->arsip?->qr_verification_token,
                    'published_at' => $sk->published_at?->toIso8601String(),
                    'created_at' => $sk->created_at?->toIso8601String(),
                ])->values()->all()
                : [],
            'agenda_rapat' => $d->relationLoaded('agendaRapats')
                ? $d->agendaRapats->map(fn (AgendaRapat $r) => [
                    'rapat_id' => $r->rapat_id,
                    'judul_rapat' => $r->judul_rapat,
                    'tanggal_rapat' => $r->tanggal_rapat?->toDateString(),
                    'waktu_mulai' => $r->waktu_mulai,
                    'status' => $r->status,
                    'notulensi_status' => $r->notulensi?->status,
                    'qr_verification_token' => $r->notulensi?->arsip?->qr_verification_token,
                ])->values()->all()
                : [],
        ];

        if ($includeRiwayat && $d->relationLoaded('riwayat')) {
            $payload['riwayat'] = $d->riwayat->map(fn (RiwayatDisposisi $r) => [
                'id' => $r->id,
                'status_lama' => $r->status_lama,
                'status_baru' => $r->status_baru,
                'keterangan' => $r->keterangan,
                'created_at' => $r->created_at?->toIso8601String(),
                'actor' => $r->actor ? [
                    'user_id' => $r->actor->user_id,
                    'name' => $r->actor->getDisplayName(),
                    'role' => $r->actor->role,
                    'divisi' => $r->actor->divisi?->nama_divisi,
                ] : null,
            ])->values()->all();
        }

        return $payload;
    }
}
