<?php

namespace App\Services;

use App\Models\AgendaRapat;
use App\Models\Arsip;
use App\Models\AuditLog;
use App\Models\DisposisiSurat;
use App\Models\Divisi;
use App\Models\NotulensiRapat;
use App\Models\PesertaRapat;
use App\Models\QrVerifikasiDokumen;
use App\Models\RapatActionItem;
use App\Models\RiwayatDisposisi;
use App\Models\SuratKeluarDraft;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/**
 * Layanan inti Modul Agenda Rapat, Daftar Hadir, E-Notulensi Terverifikasi QR SHA-256,
 * dan Action Item Tracker (Opsi 4) yang terintegrasi 3-arah dengan Disposisi & Surat Undangan Opsi 1.
 */
class RapatService
{
    public function __construct(
        protected NotulensiPdfService $notulensiPdfService,
        protected WatermarkService $watermarkService,
        protected FonnteService $fonnteService,
        protected DisposisiService $disposisiService,
        protected SuratKeluarService $suratKeluarService
    ) {
    }

    /**
     * Memeriksa hak akses pengguna terhadap satu agenda rapat (proteksi Anti-IDOR rapat RAHASIA).
     * Rapat bersifat RAHASIA hanya dapat dilihat pembuat, pimpinan rapat, notulis, peserta terdaftar, dan Super Admin.
     */
    public function canViewRapat(User $user, AgendaRapat $rapat): bool
    {
        if ($user->isSuperAdmin()) {
            return true;
        }

        if (!$user->canAccessRapat()) {
            return false;
        }

        if (!$rapat->isRahasia()) {
            return true;
        }

        if (
            $rapat->pembuat_id === $user->user_id
            || $rapat->pimpinan_rapat_id === $user->user_id
            || $rapat->notulis_id === $user->user_id
        ) {
            return true;
        }

        if ($rapat->relationLoaded('peserta')) {
            return $rapat->peserta->contains(fn (PesertaRapat $p) => $p->user_id === $user->user_id);
        }

        return $rapat->peserta()->where('user_id', $user->user_id)->exists();
    }

    /**
     * Menerapkan penyaringan visibilitas query agar rapat RAHASIA tidak pernah bocor ke non-peserta.
     */
    protected function applyVisibilityScope(Builder $query, User $user): Builder
    {
        if ($user->isSuperAdmin()) {
            return $query;
        }

        return $query->where(function (Builder $q) use ($user) {
            $q->where('sifat', '!=', AgendaRapat::SIFAT_RAHASIA)
                ->orWhere(function (Builder $qRahasia) use ($user) {
                    $qRahasia->where('sifat', AgendaRapat::SIFAT_RAHASIA)
                        ->where(function (Builder $sub) use ($user) {
                            $sub->where('pembuat_id', $user->user_id)
                                ->orWhere('pimpinan_rapat_id', $user->user_id)
                                ->orWhere('notulis_id', $user->user_id)
                                ->orWhereHas('peserta', function (Builder $pq) use ($user) {
                                    $pq->where('user_id', $user->user_id);
                                });
                        });
                });
        });
    }

    /**
     * Cek apakah pengguna merupakan pengelola/panitia rapat (berhak edit agenda, kelola peserta, & presensi global).
     */
    public function canManageRapat(User $user, AgendaRapat $rapat): bool
    {
        if ($user->isTamu() || !$user->canAccessRapat()) {
            return false;
        }

        return $user->isSuperAdmin()
            || $user->isPimpinan()
            || $rapat->pembuat_id === $user->user_id
            || $rapat->pimpinan_rapat_id === $user->user_id
            || $rapat->notulis_id === $user->user_id;
    }

    /**
     * Cek apakah pengguna berhak memfinalisasi & mengesahkan Notulensi Rapat menjadi dokumen QR SHA-256.
     * Hak akses: Notulis, Pimpinan Rapat, Ketua Bawaslu, Koordinator Sekretariat, atau Super Admin.
     */
    public function canFinalizeNotulensi(User $user, AgendaRapat $rapat): bool
    {
        if ($user->isTamu() || !$user->canAccessRapat()) {
            return false;
        }

        return $user->isSuperAdmin()
            || $user->isKetuaBawaslu()
            || $user->isKoordinatorSekretariat()
            || $rapat->pimpinan_rapat_id === $user->user_id
            || $rapat->notulis_id === $user->user_id;
    }

    /**
     * Mengambil daftar pegawai internal aktif untuk pilihan peserta, pimpinan rapat, notulis, dan PIC action items.
     */
    public function getPegawaiOptions(User $actor): array
    {
        if (!$actor->canAccessRapat()) {
            throw new AccessDeniedHttpException('Akses ditolak: Akun Anda tidak berwenang mengakses modul Agenda Rapat.');
        }

        return User::with('divisi')
            ->where('status_aktif', true)
            ->orderBy('role')
            ->orderBy('username')
            ->get()
            ->filter(fn (User $u) => !$u->isTamu() && !$u->isPengawasTps())
            ->values()
            ->map(fn (User $u) => [
                'user_id' => $u->user_id,
                'name' => $u->getDisplayName(),
                'username' => $u->username,
                'email' => $u->email,
                'role' => $u->role,
                'divisi_id' => $u->divisi_id,
                'nama_divisi' => $u->divisi?->nama_divisi ?? 'Bawaslu Kota Cimahi',
                'has_whatsapp' => !empty($u->whatsapp_number),
            ])
            ->all();
    }

    /**
     * Menghitung statistik ringkasan rapat & action items aktif untuk Sidebar badge, Dashboard Home, dan Header Rapat.
     */
    public function getSummary(User $user): array
    {
        if (!$user->canAccessRapat()) {
            return [
                'mendatang_count' => 0,
                'berlangsung_count' => 0,
                'selesai_count' => 0,
                'butuh_notulensi_count' => 0,
                'notulensi_terverifikasi_count' => 0,
                'action_items_aktif_saya' => 0,
                'total_visible' => 0,
                'badge_count' => 0,
            ];
        }

        $today = Carbon::now()->timezone('Asia/Jakarta')->toDateString();

        $visibleBase = $this->applyVisibilityScope(AgendaRapat::query(), $user);

        $mendatangCount = (clone $visibleBase)
            ->where('status', AgendaRapat::STATUS_TERJADWAL)
            ->whereDate('tanggal_rapat', '>=', $today)
            ->count();

        $berlangsungCount = (clone $visibleBase)
            ->where('status', AgendaRapat::STATUS_BERLANGSUNG)
            ->count();

        $selesaiCount = (clone $visibleBase)
            ->where('status', AgendaRapat::STATUS_SELESAI)
            ->count();

        // Rapat berlangsung/selesai yang belum memiliki notulensi berstatus FINAL_TERVERIFIKASI
        $butuhNotulensiCount = (clone $visibleBase)
            ->whereIn('status', [AgendaRapat::STATUS_BERLANGSUNG, AgendaRapat::STATUS_SELESAI])
            ->whereDoesntHave('notulensi', function (Builder $nq) {
                $nq->where('status', NotulensiRapat::STATUS_FINAL_TERVERIFIKASI);
            })
            ->count();

        $notulensiTerverifikasiCount = (clone $visibleBase)
            ->whereHas('notulensi', function (Builder $nq) {
                $nq->where('status', NotulensiRapat::STATUS_FINAL_TERVERIFIKASI);
            })
            ->count();

        $actionItemsAktifSaya = RapatActionItem::where('pic_user_id', $user->user_id)
            ->whereIn('status', [RapatActionItem::STATUS_TODO, RapatActionItem::STATUS_IN_PROGRESS])
            ->whereHas('rapat', function (Builder $rq) use ($user) {
                $this->applyVisibilityScope($rq, $user)
                    ->where('status', '!=', AgendaRapat::STATUS_DIBATALKAN);
            })
            ->count();

        $totalVisible = (clone $visibleBase)->count();

        return [
            'mendatang_count' => $mendatangCount,
            'berlangsung_count' => $berlangsungCount,
            'selesai_count' => $selesaiCount,
            'butuh_notulensi_count' => $butuhNotulensiCount,
            'notulensi_terverifikasi_count' => $notulensiTerverifikasiCount,
            'action_items_aktif_saya' => $actionItemsAktifSaya,
            'total_visible' => $totalVisible,
            // Badge Sidebar menyorot jumlah rapat aktif mendatang & sedang berlangsung
            'badge_count' => $mendatangCount + $berlangsungCount,
        ];
    }

    /**
     * Mengambil daftar agenda rapat beserta filter status, kategori, bulan/tahun (untuk kalender), dan pencarian.
     */
    public function getList(User $user, array $filters = []): array
    {
        if (!$user->canAccessRapat()) {
            throw new AccessDeniedHttpException('Akses ditolak: Akun Anda tidak berwenang mengakses modul Agenda Rapat.');
        }

        $query = AgendaRapat::with([
            'divisi',
            'pembuat.divisi',
            'pimpinanRapat.divisi',
            'notulis.divisi',
            'disposisi.arsip',
            'suratUndangan.arsip',
            'notulensi.arsip',
            'peserta.user',
            'actionItems.pic',
        ]);

        $this->applyVisibilityScope($query, $user);

        if (!empty($filters['status'])) {
            $query->where('status', strtoupper(trim((string) $filters['status'])));
        }

        if (!empty($filters['kategori'])) {
            $query->where('kategori_rapat', strtoupper(trim((string) $filters['kategori'])));
        }

        if (!empty($filters['sifat'])) {
            $query->where('sifat', strtoupper(trim((string) $filters['sifat'])));
        }

        if (!empty($filters['disposisi_id'])) {
            $query->where('disposisi_id', (string) $filters['disposisi_id']);
        }

        if (!empty($filters['surat_undangan_id'])) {
            $query->where('surat_undangan_id', (string) $filters['surat_undangan_id']);
        }

        // Filter bulan & tahun kalender (kompatibel SQLite & MySQL/PostgreSQL menggunakan rentang tanggal)
        if (!empty($filters['tahun'])) {
            $tahun = (int) $filters['tahun'];
            if (!empty($filters['bulan'])) {
                $bulan = max(1, min(12, (int) $filters['bulan']));
                $startDate = Carbon::create($tahun, $bulan, 1)->startOfMonth()->toDateString();
                $endDate = Carbon::create($tahun, $bulan, 1)->endOfMonth()->toDateString();
                $query->whereBetween('tanggal_rapat', [$startDate, $endDate]);
            } else {
                $query->whereBetween('tanggal_rapat', ["{$tahun}-01-01", "{$tahun}-12-31"]);
            }
        }

        if (!empty($filters['search'])) {
            $keyword = '%' . strtolower(trim((string) $filters['search'])) . '%';
            $query->where(function (Builder $q) use ($keyword) {
                $q->whereRaw('LOWER(judul_rapat) LIKE ?', [$keyword])
                    ->orWhereRaw('LOWER(lokasi) LIKE ?', [$keyword])
                    ->orWhereRaw('LOWER(agenda_pembahasan) LIKE ?', [$keyword])
                    ->orWhereRaw('LOWER(COALESCE(nomor_undangan, \'\')) LIKE ?', [$keyword]);
            });
        }

        $items = $query->orderBy('tanggal_rapat', 'desc')
            ->orderBy('waktu_mulai', 'desc')
            ->get();

        return [
            'summary' => $this->getSummary($user),
            'items' => $items->map(fn (AgendaRapat $r) => $this->formatRapat($r, $user, false))->values()->all(),
        ];
    }

    /**
     * Membuat agenda rapat baru dengan dukungan tautan & prefill otomatis dari Disposisi atau Surat Undangan Opsi 1.
     */
    public function createRapat(User $actor, array $data, string $ip): array
    {
        if (!$actor->canCreateRapat()) {
            throw new AccessDeniedHttpException(
                'Akses ditolak: Akun dengan peran Tamu/Pengawas TPS tidak diizinkan membuat agenda rapat.'
            );
        }

        $disposisi = null;
        if (!empty($data['disposisi_id'])) {
            $disposisi = DisposisiSurat::with('arsip')->findOrFail($data['disposisi_id']);
            if (!$this->disposisiService->canViewDisposisi($actor, $disposisi)) {
                throw new AccessDeniedHttpException('Akses ditolak: Anda tidak berwenang menautkan rapat pada disposisi tersebut.');
            }
        }

        $suratUndangan = null;
        if (!empty($data['surat_undangan_id'])) {
            $suratUndangan = SuratKeluarDraft::findOrFail($data['surat_undangan_id']);
            if (!$this->suratKeluarService->canViewDraft($actor, $suratUndangan)) {
                throw new AccessDeniedHttpException('Akses ditolak: Anda tidak berwenang mengonversi surat undangan tersebut.');
            }
        }

        // Prefill cerdas dari meta_surat Surat Undangan (Opsi 1) atau Disposisi apabila field tidak dikirim eksplisit
        $metaUndangan = is_array($suratUndangan?->meta_surat) ? $suratUndangan->meta_surat : [];

        $judulRapat = trim((string) ($data['judul_rapat'] ?? ''));
        if ($judulRapat === '' && $suratUndangan) {
            $judulRapat = trim((string) ($metaUndangan['acara'] ?? $suratUndangan->perihal));
        }
        if ($judulRapat === '' && $disposisi) {
            $judulRapat = 'Rapat Tindak Lanjut: ' . ($disposisi->arsip?->perihal ?? 'Disposisi Surat Masuk');
        }
        if ($judulRapat === '') {
            throw new UnprocessableEntityHttpException('Judul rapat wajib diisi.');
        }

        $nomorUndangan = isset($data['nomor_undangan']) && trim((string) $data['nomor_undangan']) !== ''
            ? trim((string) $data['nomor_undangan'])
            : ($suratUndangan?->nomor_surat_resmi ?: ($disposisi?->arsip?->no_surat ?: null));

        $tanggalRapat = !empty($data['tanggal_rapat'])
            ? Carbon::parse($data['tanggal_rapat'])->toDateString()
            : (!empty($metaUndangan['hari_tanggal'])
                ? Carbon::parse($metaUndangan['hari_tanggal'])->toDateString()
                : Carbon::now()->timezone('Asia/Jakarta')->toDateString());

        $waktuMulai = !empty($data['waktu_mulai'])
            ? trim((string) $data['waktu_mulai'])
            : (!empty($metaUndangan['waktu_mulai']) ? trim((string) $metaUndangan['waktu_mulai']) : '09:00');

        $waktuSelesai = isset($data['waktu_selesai']) && trim((string) $data['waktu_selesai']) !== ''
            ? trim((string) $data['waktu_selesai'])
            : (!empty($metaUndangan['waktu_selesai']) ? trim((string) $metaUndangan['waktu_selesai']) : null);

        $lokasi = trim((string) ($data['lokasi'] ?? ''));
        if ($lokasi === '') {
            $lokasi = trim((string) ($metaUndangan['tempat'] ?? 'Ruang Rapat Bawaslu Kota Cimahi'));
        }

        $agendaPembahasan = trim((string) ($data['agenda_pembahasan'] ?? ''));
        if ($agendaPembahasan === '' && $suratUndangan) {
            $agendaPembahasan = trim((string) ($metaUndangan['acara'] ?? $suratUndangan->isi_surat));
        }
        if ($agendaPembahasan === '' && $disposisi) {
            $agendaPembahasan = 'Pembahasan dan koordinasi tindak lanjut atas instruksi disposisi: ' . $disposisi->instruksi;
        }
        if ($agendaPembahasan === '') {
            $agendaPembahasan = $judulRapat;
        }

        $sifat = strtoupper(trim((string) ($data['sifat'] ?? ($suratUndangan?->sifat ?? AgendaRapat::SIFAT_BIASA))));
        if (!in_array($sifat, AgendaRapat::SIFAT_LIST, true)) {
            $sifat = AgendaRapat::SIFAT_BIASA;
        }
        // Cegah penurunan tingkat kerahasiaan apabila bersumber dari Disposisi atau Surat Undangan RAHASIA
        if (($disposisi && $disposisi->isRahasia()) || ($suratUndangan && $suratUndangan->isRahasia())) {
            $sifat = AgendaRapat::SIFAT_RAHASIA;
        }

        $kategori = strtoupper(trim((string) ($data['kategori_rapat'] ?? AgendaRapat::KATEGORI_KOORDINASI_INTERNAL)));
        if (!in_array($kategori, AgendaRapat::KATEGORI_LIST, true)) {
            $kategori = AgendaRapat::KATEGORI_KOORDINASI_INTERNAL;
        }

        $divisiId = $data['divisi_id']
            ?? $suratUndangan?->divisi_id
            ?? $actor->divisi_id
            ?? Divisi::query()->value('divisi_id');

        if (!$divisiId) {
            throw new UnprocessableEntityHttpException('Divisi penyelenggara rapat tidak ditemukan.');
        }

        $pimpinanRapatId = !empty($data['pimpinan_rapat_id']) ? (string) $data['pimpinan_rapat_id'] : null;
        $notulisId = !empty($data['notulis_id']) ? (string) $data['notulis_id'] : $actor->user_id;
        $now = Carbon::now();

        $rapat = DB::transaction(function () use (
            $actor,
            $disposisi,
            $suratUndangan,
            $divisiId,
            $pimpinanRapatId,
            $notulisId,
            $judulRapat,
            $nomorUndangan,
            $kategori,
            $sifat,
            $tanggalRapat,
            $waktuMulai,
            $waktuSelesai,
            $lokasi,
            $data,
            $agendaPembahasan,
            $now
        ) {
            $created = AgendaRapat::create([
                'rapat_id' => (string) Str::uuid(),
                'disposisi_id' => $disposisi?->id,
                'surat_undangan_id' => $suratUndangan?->draft_id,
                'divisi_id' => $divisiId,
                'pembuat_id' => $actor->user_id,
                'pimpinan_rapat_id' => $pimpinanRapatId,
                'notulis_id' => $notulisId,
                'judul_rapat' => $judulRapat,
                'nomor_undangan' => $nomorUndangan,
                'kategori_rapat' => $kategori,
                'sifat' => $sifat,
                'tanggal_rapat' => $tanggalRapat,
                'waktu_mulai' => $waktuMulai,
                'waktu_selesai' => $waktuSelesai,
                'lokasi' => $lokasi,
                'tautan_daring' => isset($data['tautan_daring']) && trim((string) $data['tautan_daring']) !== ''
                    ? trim((string) $data['tautan_daring'])
                    : null,
                'agenda_pembahasan' => $agendaPembahasan,
                'status' => AgendaRapat::STATUS_TERJADWAL,
            ]);

            // Susun peserta internal unik tanpa duplikasi user_id
            $internalMap = [];
            if ($pimpinanRapatId) {
                $internalMap[$pimpinanRapatId] = PesertaRapat::PERAN_PIMPINAN;
            }
            if ($notulisId && !isset($internalMap[$notulisId])) {
                $internalMap[$notulisId] = PesertaRapat::PERAN_NOTULIS;
            }
            if (!isset($internalMap[$actor->user_id])) {
                $internalMap[$actor->user_id] = PesertaRapat::PERAN_PESERTA;
            }

            if (!empty($data['peserta_internal']) && is_array($data['peserta_internal'])) {
                foreach ($data['peserta_internal'] as $entry) {
                    if (is_string($entry) && $entry !== '') {
                        if (!isset($internalMap[$entry])) {
                            $internalMap[$entry] = PesertaRapat::PERAN_PESERTA;
                        }
                    } elseif (is_array($entry) && !empty($entry['user_id'])) {
                        $uid = (string) $entry['user_id'];
                        $peran = strtoupper((string) ($entry['peran_rapat'] ?? PesertaRapat::PERAN_PESERTA));
                        if (!in_array($peran, PesertaRapat::PERAN_LIST, true)) {
                            $peran = PesertaRapat::PERAN_PESERTA;
                        }
                        if (!isset($internalMap[$uid])) {
                            $internalMap[$uid] = $peran;
                        }
                    }
                }
            }

            if (!empty($internalMap)) {
                $users = User::whereIn('user_id', array_keys($internalMap))->get()->keyBy('user_id');
                foreach ($internalMap as $uid => $peran) {
                    $u = $users->get($uid);
                    if (!$u) {
                        continue;
                    }
                    PesertaRapat::create([
                        'id' => (string) Str::uuid(),
                        'rapat_id' => $created->rapat_id,
                        'user_id' => $u->user_id,
                        'jabatan_peserta' => $u->role,
                        'peran_rapat' => $peran,
                        'status_kehadiran' => PesertaRapat::STATUS_BELUM_KONFIRMASI,
                    ]);
                }
            }

            // Tambahkan peserta eksternal apabila disertakan
            if (!empty($data['peserta_eksternal']) && is_array($data['peserta_eksternal'])) {
                foreach ($data['peserta_eksternal'] as $ext) {
                    if (!is_array($ext) || trim((string) ($ext['nama_eksternal'] ?? '')) === '') {
                        continue;
                    }
                    $peran = strtoupper((string) ($ext['peran_rapat'] ?? PesertaRapat::PERAN_PESERTA));
                    if (!in_array($peran, PesertaRapat::PERAN_LIST, true)) {
                        $peran = PesertaRapat::PERAN_PESERTA;
                    }
                    PesertaRapat::create([
                        'id' => (string) Str::uuid(),
                        'rapat_id' => $created->rapat_id,
                        'user_id' => null,
                        'nama_eksternal' => trim((string) $ext['nama_eksternal']),
                        'instansi_eksternal' => isset($ext['instansi_eksternal']) ? trim((string) $ext['instansi_eksternal']) : null,
                        'jabatan_peserta' => isset($ext['jabatan_peserta']) ? trim((string) $ext['jabatan_peserta']) : null,
                        'peran_rapat' => $peran,
                        'status_kehadiran' => PesertaRapat::STATUS_BELUM_KONFIRMASI,
                    ]);
                }
            }

            // Catat jejak non-destruktif di riwayat_disposisi jika rapat dijadwalkan dari tiket Disposisi
            if ($disposisi) {
                RiwayatDisposisi::create([
                    'id' => (string) Str::uuid(),
                    'disposisi_id' => $disposisi->id,
                    'actor_id' => $actor->user_id,
                    'status_lama' => $disposisi->status,
                    'status_baru' => $disposisi->status,
                    'keterangan' => sprintf(
                        'Agenda rapat tindak lanjut "%s" dijadwalkan pada %s pukul %s WIB oleh %s.',
                        Str::limit($judulRapat, 120),
                        Carbon::parse($tanggalRapat)->format('d/m/Y'),
                        $waktuMulai,
                        $actor->getDisplayName()
                    ),
                    'created_at' => $now,
                ]);
            }

            return $created;
        });

        $this->recordAuditLog(
            $actor,
            'CREATE_AGENDA_RAPAT',
            'rapat:' . $rapat->rapat_id,
            sprintf('Membuat agenda rapat "%s" (Tanggal: %s %s, Sifat: %s)', Str::limit($rapat->judul_rapat, 100), $tanggalRapat, $waktuMulai, $sifat),
            $ip
        );

        // Kirim undangan WA non-blocking ke peserta internal rapat
        $waMeta = $this->notifyInternalParticipants($rapat, 'UNDANGAN');

        return [
            'rapat' => $this->getDetail($actor, $rapat->rapat_id),
            'meta' => $waMeta,
        ];
    }

    /**
     * Mengambil detail lengkap satu agenda rapat beserta peserta, notulensi, dan action items.
     */
    public function getDetail(User $user, string $rapatId): array
    {
        $rapat = AgendaRapat::with([
            'divisi',
            'pembuat.divisi',
            'pimpinanRapat.divisi',
            'notulis.divisi',
            'disposisi.arsip',
            'suratUndangan.arsip',
            'peserta.user.divisi',
            'notulensi.notulis.divisi',
            'notulensi.finalizedBy.divisi',
            'notulensi.arsip.signedBy',
            'actionItems.pic.divisi',
        ])->findOrFail($rapatId);

        if (!$this->canViewRapat($user, $rapat)) {
            throw new AccessDeniedHttpException(
                'Akses ditolak: Agenda rapat ini bersifat RAHASIA dan hanya dapat diakses oleh peserta terdaftar, pimpinan rapat, notulis, atau Super Admin.'
            );
        }

        return $this->formatRapat($rapat, $user, true);
    }

    /**
     * Memperbarui metadata agenda rapat (ditolak jika rapat sudah dibatalkan atau notulensi sudah final).
     */
    public function updateRapat(User $actor, string $rapatId, array $data, string $ip): array
    {
        $rapat = AgendaRapat::with('notulensi')->findOrFail($rapatId);

        if (!$this->canManageRapat($actor, $rapat)) {
            throw new AccessDeniedHttpException('Akses ditolak: Anda tidak berwenang mengubah agenda rapat ini.');
        }

        if ($rapat->status === AgendaRapat::STATUS_DIBATALKAN) {
            throw new UnprocessableEntityHttpException('Agenda rapat yang sudah dibatalkan tidak dapat diubah.');
        }

        if ($rapat->notulensi && $rapat->notulensi->isFinalized()) {
            throw new UnprocessableEntityHttpException('Agenda rapat dengan notulensi terverifikasi QR tidak dapat diubah lagi.');
        }

        $payload = [];
        foreach ([
            'judul_rapat',
            'nomor_undangan',
            'kategori_rapat',
            'sifat',
            'tanggal_rapat',
            'waktu_mulai',
            'waktu_selesai',
            'lokasi',
            'tautan_daring',
            'agenda_pembahasan',
            'pimpinan_rapat_id',
            'notulis_id',
            'divisi_id',
        ] as $field) {
            if (array_key_exists($field, $data)) {
                $val = $data[$field];
                if (in_array($field, ['kategori_rapat', 'sifat'], true) && $val !== null) {
                    $val = strtoupper(trim((string) $val));
                } elseif (is_string($val)) {
                    $val = trim($val);
                    if ($val === '' && in_array($field, ['nomor_undangan', 'waktu_selesai', 'tautan_daring', 'pimpinan_rapat_id', 'notulis_id'], true)) {
                        $val = null;
                    }
                }
                $payload[$field] = $val;
            }
        }

        $rapat->update($payload);

        // Pastikan pimpinan rapat / notulis baru otomatis terdaftar dalam daftar peserta rapat
        foreach ([
            'pimpinan_rapat_id' => PesertaRapat::PERAN_PIMPINAN,
            'notulis_id' => PesertaRapat::PERAN_NOTULIS,
        ] as $col => $peran) {
            $uid = $rapat->{$col};
            if ($uid && !PesertaRapat::where('rapat_id', $rapat->rapat_id)->where('user_id', $uid)->exists()) {
                $u = User::find($uid);
                if ($u) {
                    PesertaRapat::create([
                        'id' => (string) Str::uuid(),
                        'rapat_id' => $rapat->rapat_id,
                        'user_id' => $u->user_id,
                        'jabatan_peserta' => $u->role,
                        'peran_rapat' => $peran,
                        'status_kehadiran' => PesertaRapat::STATUS_BELUM_KONFIRMASI,
                    ]);
                }
            }
        }

        $this->recordAuditLog(
            $actor,
            'UPDATE_AGENDA_RAPAT',
            'rapat:' . $rapat->rapat_id,
            sprintf('Memperbarui agenda rapat "%s"', Str::limit($rapat->judul_rapat, 100)),
            $ip
        );

        return $this->getDetail($actor, $rapat->rapat_id);
    }

    /**
     * Mengubah status siklus hidup rapat (TERJADWAL -> BERLANGSUNG -> SELESAI | DIBATALKAN).
     */
    public function updateStatus(User $actor, string $rapatId, string $statusBaru, ?string $catatanPembatalan, string $ip): array
    {
        $rapat = AgendaRapat::with('notulensi')->findOrFail($rapatId);

        if (!$this->canManageRapat($actor, $rapat)) {
            throw new AccessDeniedHttpException('Akses ditolak: Anda tidak berwenang mengubah status rapat ini.');
        }

        $statusBaru = strtoupper(trim($statusBaru));
        if (!in_array($statusBaru, AgendaRapat::STATUS_LIST, true)) {
            throw new UnprocessableEntityHttpException('Status agenda rapat tidak valid.');
        }

        if ($rapat->status === AgendaRapat::STATUS_DIBATALKAN) {
            throw new UnprocessableEntityHttpException('Agenda rapat yang sudah dibatalkan tidak dapat diubah statusnya.');
        }

        if ($statusBaru === AgendaRapat::STATUS_DIBATALKAN) {
            if ($rapat->notulensi && $rapat->notulensi->isFinalized()) {
                throw new UnprocessableEntityHttpException('Rapat dengan notulensi terverifikasi QR tidak dapat dibatalkan.');
            }
            if (trim((string) $catatanPembatalan) === '' || mb_strlen(trim((string) $catatanPembatalan)) < 5) {
                throw new UnprocessableEntityHttpException('Alasan pembatalan rapat wajib diisi minimal 5 karakter.');
            }
        }

        $statusLama = $rapat->status;
        $rapat->update([
            'status' => $statusBaru,
            'catatan_pembatalan' => $statusBaru === AgendaRapat::STATUS_DIBATALKAN
                ? trim((string) $catatanPembatalan)
                : $rapat->catatan_pembatalan,
        ]);

        $this->recordAuditLog(
            $actor,
            'UPDATE_STATUS_RAPAT',
            'rapat:' . $rapat->rapat_id,
            sprintf('Mengubah status rapat "%s" dari %s menjadi %s', Str::limit($rapat->judul_rapat, 90), $statusLama, $statusBaru),
            $ip
        );

        return $this->getDetail($actor, $rapat->rapat_id);
    }

    /**
     * Menambahkan peserta internal maupun eksternal ke agenda rapat.
     */
    public function addPeserta(User $actor, string $rapatId, array $data, string $ip): array
    {
        $rapat = AgendaRapat::findOrFail($rapatId);

        if (!$this->canManageRapat($actor, $rapat)) {
            throw new AccessDeniedHttpException('Akses ditolak: Anda tidak berwenang menambahkan peserta pada rapat ini.');
        }

        if ($rapat->status === AgendaRapat::STATUS_DIBATALKAN) {
            throw new UnprocessableEntityHttpException('Tidak dapat menambah peserta pada rapat yang telah dibatalkan.');
        }

        $peran = strtoupper((string) ($data['peran_rapat'] ?? PesertaRapat::PERAN_PESERTA));
        if (!in_array($peran, PesertaRapat::PERAN_LIST, true)) {
            $peran = PesertaRapat::PERAN_PESERTA;
        }

        if (!empty($data['user_id'])) {
            $targetUser = User::findOrFail($data['user_id']);
            $already = PesertaRapat::where('rapat_id', $rapat->rapat_id)
                ->where('user_id', $targetUser->user_id)
                ->exists();
            if ($already) {
                throw new UnprocessableEntityHttpException('Pegawai tersebut sudah terdaftar sebagai peserta rapat.');
            }

            PesertaRapat::create([
                'id' => (string) Str::uuid(),
                'rapat_id' => $rapat->rapat_id,
                'user_id' => $targetUser->user_id,
                'jabatan_peserta' => trim((string) ($data['jabatan_peserta'] ?? $targetUser->role)),
                'peran_rapat' => $peran,
                'status_kehadiran' => PesertaRapat::STATUS_BELUM_KONFIRMASI,
            ]);

            $labelPeserta = $targetUser->getDisplayName();
        } else {
            $namaExt = trim((string) ($data['nama_eksternal'] ?? ''));
            if ($namaExt === '') {
                throw new UnprocessableEntityHttpException('Pilih pegawai internal atau isi nama peserta eksternal.');
            }

            PesertaRapat::create([
                'id' => (string) Str::uuid(),
                'rapat_id' => $rapat->rapat_id,
                'user_id' => null,
                'nama_eksternal' => $namaExt,
                'instansi_eksternal' => isset($data['instansi_eksternal']) ? trim((string) $data['instansi_eksternal']) : null,
                'jabatan_peserta' => isset($data['jabatan_peserta']) ? trim((string) $data['jabatan_peserta']) : null,
                'peran_rapat' => $peran,
                'status_kehadiran' => PesertaRapat::STATUS_BELUM_KONFIRMASI,
            ]);

            $labelPeserta = $namaExt;
        }

        $this->recordAuditLog(
            $actor,
            'ADD_PESERTA_RAPAT',
            'rapat:' . $rapat->rapat_id,
            sprintf('Menambahkan peserta "%s" (%s) pada rapat "%s"', $labelPeserta, $peran, Str::limit($rapat->judul_rapat, 80)),
            $ip
        );

        return $this->getDetail($actor, $rapat->rapat_id);
    }

    /**
     * Menghapus peserta dari daftar peserta rapat.
     */
    public function removePeserta(User $actor, string $rapatId, string $pesertaId, string $ip): array
    {
        $rapat = AgendaRapat::findOrFail($rapatId);

        if (!$this->canManageRapat($actor, $rapat)) {
            throw new AccessDeniedHttpException('Akses ditolak: Anda tidak berwenang menghapus peserta rapat ini.');
        }

        $peserta = PesertaRapat::with('user')
            ->where('rapat_id', $rapat->rapat_id)
            ->findOrFail($pesertaId);

        $nama = $peserta->getDisplayName();
        $peserta->delete();

        $this->recordAuditLog(
            $actor,
            'REMOVE_PESERTA_RAPAT',
            'rapat:' . $rapat->rapat_id,
            sprintf('Menghapus peserta "%s" dari rapat "%s"', $nama, Str::limit($rapat->judul_rapat, 80)),
            $ip
        );

        return $this->getDetail($actor, $rapat->rapat_id);
    }

    /**
     * Memperbarui presensi kehadiran peserta (konfirmasi mandiri HADIR/IZIN atau penandaan penuh oleh panitia/notulis).
     */
    public function updatePresensi(User $actor, string $rapatId, array $data, string $ip): array
    {
        $rapat = AgendaRapat::findOrFail($rapatId);

        if (!$this->canViewRapat($actor, $rapat)) {
            throw new AccessDeniedHttpException('Akses ditolak: Anda tidak berwenang mengakses rapat ini.');
        }

        if ($actor->isTamu()) {
            throw new AccessDeniedHttpException('Akses ditolak: Akun Tamu tidak dapat mengisi presensi rapat.');
        }

        if ($rapat->status === AgendaRapat::STATUS_DIBATALKAN) {
            throw new UnprocessableEntityHttpException('Presensi tidak dapat diisi karena agenda rapat telah dibatalkan.');
        }

        $isManager = $this->canManageRapat($actor, $rapat);
        $statusKehadiran = strtoupper(trim((string) $data['status_kehadiran']));

        if (!in_array($statusKehadiran, PesertaRapat::STATUS_KEHADIRAN_LIST, true)) {
            throw new UnprocessableEntityHttpException('Status kehadiran tidak valid.');
        }

        if (!empty($data['peserta_id'])) {
            $peserta = PesertaRapat::with('user')
                ->where('rapat_id', $rapat->rapat_id)
                ->findOrFail($data['peserta_id']);
        } else {
            // Mode konfirmasi diri sendiri oleh peserta internal
            $peserta = PesertaRapat::with('user')
                ->where('rapat_id', $rapat->rapat_id)
                ->where('user_id', $actor->user_id)
                ->first();
            if (!$peserta) {
                throw new AccessDeniedHttpException('Anda tidak terdaftar sebagai peserta pada agenda rapat ini.');
            }
        }

        $isSelf = $peserta->user_id === $actor->user_id;

        if (!$isManager && !$isSelf) {
            throw new AccessDeniedHttpException('Akses ditolak: Anda hanya dapat mengonfirmasi kehadiran diri sendiri.');
        }

        if (!$isManager && !in_array($statusKehadiran, [PesertaRapat::STATUS_HADIR, PesertaRapat::STATUS_IZIN], true)) {
            throw new UnprocessableEntityHttpException('Konfirmasi mandiri hanya mendukung status HADIR atau IZIN.');
        }

        $now = Carbon::now();
        $peserta->update([
            'status_kehadiran' => $statusKehadiran,
            'waktu_hadir' => $statusKehadiran === PesertaRapat::STATUS_HADIR ? ($peserta->waktu_hadir ?? $now) : null,
            'catatan_kehadiran' => array_key_exists('catatan_kehadiran', $data)
                ? (trim((string) ($data['catatan_kehadiran'] ?? '')) ?: null)
                : $peserta->catatan_kehadiran,
        ]);

        $this->recordAuditLog(
            $actor,
            'UPDATE_PRESENSI_RAPAT',
            'rapat:' . $rapat->rapat_id,
            sprintf('Memperbarui presensi %s menjadi %s pada rapat "%s"', $peserta->getDisplayName(), $statusKehadiran, Str::limit($rapat->judul_rapat, 80)),
            $ip
        );

        return $this->getDetail($actor, $rapat->rapat_id);
    }

    /**
     * Menyimpan atau memperbarui draft E-Notulensi (ditolak 422 apabila notulensi sudah FINAL_TERVERIFIKASI).
     */
    public function saveNotulensi(User $actor, string $rapatId, array $data, string $ip): array
    {
        $rapat = AgendaRapat::with('notulensi')->findOrFail($rapatId);

        if (!$this->canManageRapat($actor, $rapat)) {
            throw new AccessDeniedHttpException('Akses ditolak: Anda tidak berwenang menyusun atau mengubah notulensi rapat ini.');
        }

        if ($rapat->status === AgendaRapat::STATUS_DIBATALKAN) {
            throw new UnprocessableEntityHttpException('Notulensi tidak dapat disusun pada rapat yang telah dibatalkan.');
        }

        $existing = $rapat->notulensi;
        if ($existing && $existing->isFinalized()) {
            throw new UnprocessableEntityHttpException(
                'Notulensi sudah berstatus FINAL_TERVERIFIKASI (tersegel QR SHA-256) dan bersifat terkunci (immutable).'
            );
        }

        $ringkasan = trim((string) ($data['ringkasan_pembahasan'] ?? ''));
        $keputusan = trim((string) ($data['keputusan_rapat'] ?? ''));
        $catatan = isset($data['catatan_tambahan']) && trim((string) $data['catatan_tambahan']) !== ''
            ? trim((string) $data['catatan_tambahan'])
            : null;

        if ($existing) {
            $existing->update([
                'notulis_id' => $rapat->notulis_id ?: $actor->user_id,
                'ringkasan_pembahasan' => $ringkasan,
                'keputusan_rapat' => $keputusan,
                'catatan_tambahan' => $catatan,
            ]);
        } else {
            NotulensiRapat::create([
                'notulensi_id' => (string) Str::uuid(),
                'rapat_id' => $rapat->rapat_id,
                'notulis_id' => $rapat->notulis_id ?: $actor->user_id,
                'ringkasan_pembahasan' => $ringkasan,
                'keputusan_rapat' => $keputusan,
                'catatan_tambahan' => $catatan,
                'status' => NotulensiRapat::STATUS_DRAFT,
            ]);
        }

        $this->recordAuditLog(
            $actor,
            'SAVE_DRAFT_NOTULENSI',
            'rapat:' . $rapat->rapat_id,
            sprintf('Menyimpan draft E-Notulensi rapat "%s"', Str::limit($rapat->judul_rapat, 90)),
            $ip
        );

        return $this->getDetail($actor, $rapat->rapat_id);
    }

    /**
     * Menghasilkan pratinjau PDF Notulensi & Daftar Hadir (ber-watermark DRAFT jika belum final, atau PDF ber-QR final jika sudah terbit).
     *
     * @return array{pdf_binary: string, filename: string, is_signed: bool, document_hash: ?string, qr_token: ?string}
     */
    public function getNotulensiPreviewPdf(User $user, string $rapatId): array
    {
        $rapat = AgendaRapat::with([
            'divisi',
            'pembuat.divisi',
            'pimpinanRapat.divisi',
            'notulis.divisi',
            'peserta.user.divisi',
            'notulensi.notulis.divisi',
            'notulensi.arsip',
            'actionItems.pic.divisi',
            'disposisi.arsip',
            'suratUndangan',
        ])->findOrFail($rapatId);

        if (!$this->canViewRapat($user, $rapat)) {
            throw new AccessDeniedHttpException('Akses ditolak: Anda tidak berwenang melihat pratinjau notulensi rapat RAHASIA ini.');
        }

        $notulensi = $rapat->notulensi;
        $safeJudul = preg_replace('/[^A-Za-z0-9_-]/', '_', Str::limit($rapat->judul_rapat, 40, ''));

        if (
            $notulensi
            && $notulensi->isFinalized()
            && $notulensi->signed_file_path
            && Storage::disk('public')->exists($notulensi->signed_file_path)
        ) {
            return [
                'pdf_binary' => (string) Storage::disk('public')->get($notulensi->signed_file_path),
                'filename' => "NOTULENSI_TERVERIFIKASI_QR_{$safeJudul}.pdf",
                'is_signed' => true,
                'document_hash' => $notulensi->arsip?->document_hash,
                'qr_token' => $notulensi->arsip?->qr_verification_token,
            ];
        }

        $pdfBinary = $this->notulensiPdfService->renderDraftPreviewPdf($rapat, $notulensi);

        return [
            'pdf_binary' => $pdfBinary,
            'filename' => "DRAFT_NOTULENSI_{$safeJudul}.pdf",
            'is_signed' => false,
            'document_hash' => null,
            'qr_token' => null,
        ];
    }

    /**
     * Mengambil path file PDF Notulensi resmi ber-QR SHA-256 untuk diunduh utuh (lolos Tamper Check 100%).
     *
     * @return array{full_path: string, filename: string, document_hash: string, qr_token: string}
     */
    public function getNotulensiSignedDownloadInfo(User $user, string $rapatId, string $ip): array
    {
        $rapat = AgendaRapat::with('notulensi.arsip')->findOrFail($rapatId);

        if (!$this->canViewRapat($user, $rapat)) {
            throw new AccessDeniedHttpException('Akses ditolak: Anda tidak berwenang mengunduh notulensi rapat RAHASIA ini.');
        }

        $notulensi = $rapat->notulensi;
        if (
            !$notulensi
            || !$notulensi->isFinalized()
            || !$notulensi->signed_file_path
            || !Storage::disk('public')->exists($notulensi->signed_file_path)
        ) {
            abort(404, 'Berkas PDF Notulensi terverifikasi QR belum tersedia.');
        }

        $this->recordAuditLog(
            $user,
            'DOWNLOAD_ARSIP',
            $notulensi->arsip_id ? ('arsip:' . $notulensi->arsip_id) : ('rapat:' . $rapat->rapat_id),
            'Unduh PDF Notulensi Rapat terverifikasi QR SHA-256: ' . Str::limit($rapat->judul_rapat, 90),
            $ip
        );

        $safeNo = preg_replace('/[^A-Za-z0-9_-]/', '_', (string) ($notulensi->arsip?->no_surat ?: $rapat->rapat_id));

        return [
            'full_path' => Storage::disk('public')->path($notulensi->signed_file_path),
            'filename' => "NOTULENSI_QR_{$safeNo}.pdf",
            'document_hash' => (string) ($notulensi->arsip?->document_hash ?? ''),
            'qr_token' => (string) ($notulensi->arsip?->qr_verification_token ?? ''),
        ];
    }

    /**
     * Finalisasi & Pengesahan Resmi E-Notulensi dalam transaksi DB atomik:
     * 1) Validasi ringkasan_pembahasan & keputusan_rapat tidak kosong.
     * 2) Render PDF Notulensi & Daftar Hadir berkop dinas resmi via DomPDF.
     * 3) Arsipkan otomatis ke arsip_dokumen (is_locked = true) + Stamping QR SHA-256 via WatermarkService.
     * 4) Ubah status rapat -> SELESAI & notulensi -> FINAL_TERVERIFIKASI.
     * 5) Integrasi Disposisi: tautkan PDF Notulensi sah sebagai bukti & catat riwayat_disposisi (jika ada disposisi_id).
     * 6) Catat audit_log_trail & kirim notif WA non-blocking ke peserta rapat.
     */
    public function finalisasiNotulensi(User $actor, string $rapatId, array $options, string $ip): array
    {
        $rapat = AgendaRapat::with([
            'divisi',
            'pembuat.divisi',
            'pimpinanRapat.divisi',
            'notulis.divisi',
            'peserta.user.divisi',
            'notulensi.notulis.divisi',
            'actionItems.pic.divisi',
            'disposisi.arsip',
            'suratUndangan',
        ])->findOrFail($rapatId);

        if (!$this->canFinalizeNotulensi($actor, $rapat)) {
            throw new AccessDeniedHttpException(
                'Akses ditolak: Hanya Notulis, Pimpinan Rapat, Ketua Bawaslu, Koordinator Sekretariat, atau Super Admin yang berwenang memfinalisasi notulensi.'
            );
        }

        if ($rapat->status === AgendaRapat::STATUS_DIBATALKAN) {
            throw new UnprocessableEntityHttpException('Tidak dapat memfinalisasi notulensi untuk rapat yang telah dibatalkan.');
        }

        $notulensi = $rapat->notulensi;
        if ($notulensi && $notulensi->isFinalized()) {
            throw new UnprocessableEntityHttpException('Notulensi rapat ini sudah difinalisasi dan terverifikasi QR SHA-256.');
        }

        $ringkasan = trim((string) ($options['ringkasan_pembahasan'] ?? $notulensi?->ringkasan_pembahasan ?? ''));
        $keputusan = trim((string) ($options['keputusan_rapat'] ?? $notulensi?->keputusan_rapat ?? ''));
        $catatan = array_key_exists('catatan_tambahan', $options)
            ? (trim((string) ($options['catatan_tambahan'] ?? '')) ?: null)
            : $notulensi?->catatan_tambahan;

        if ($ringkasan === '' || $keputusan === '') {
            throw new UnprocessableEntityHttpException(
                'Ringkasan pembahasan dan keputusan rapat wajib diisi sebelum finalisasi notulensi.'
            );
        }

        $autoAttachDisposisi = array_key_exists('auto_attach_disposisi', $options)
            ? (bool) $options['auto_attach_disposisi']
            : true;

        $now = Carbon::now();
        $signedAtWib = $now->copy()->timezone('Asia/Jakarta')->format('d/m/Y H:i:s') . ' WIB';
        $frontendBase = rtrim((string) config('app.frontend_url', 'http://localhost:4200'), '/');

        $txResult = DB::transaction(function () use (
            $rapat,
            $notulensi,
            $actor,
            $ringkasan,
            $keputusan,
            $catatan,
            $autoAttachDisposisi,
            $now,
            $signedAtWib,
            $frontendBase,
            $ip
        ) {
            // 1. Pastikan entri notulensi tersimpan terbaru
            if (!$notulensi) {
                $notulensi = NotulensiRapat::create([
                    'notulensi_id' => (string) Str::uuid(),
                    'rapat_id' => $rapat->rapat_id,
                    'notulis_id' => $rapat->notulis_id ?: $actor->user_id,
                    'ringkasan_pembahasan' => $ringkasan,
                    'keputusan_rapat' => $keputusan,
                    'catatan_tambahan' => $catatan,
                    'status' => NotulensiRapat::STATUS_DRAFT,
                ]);
            } else {
                $notulensi->update([
                    'ringkasan_pembahasan' => $ringkasan,
                    'keputusan_rapat' => $keputusan,
                    'catatan_tambahan' => $catatan,
                ]);
            }

            $notulensi->load('notulis.divisi');

            // 2. Bangkitkan nomor dokumen notulensi unik
            $nomorNotulensi = $this->generateUniqueNotulensiNumber($now);

            // 3. Render PDF Notulensi & Daftar Hadir resmi via DomPDF
            $rawPdfBinary = $this->notulensiPdfService->renderOfficialPdf(
                $rapat,
                $notulensi,
                $nomorNotulensi,
                $actor,
                $now
            );
            $rawRelPath = 'arsip/notulensi/' . $notulensi->notulensi_id . '_raw.pdf';
            Storage::disk('public')->put($rawRelPath, $rawPdfBinary);

            // 4. Arsipkan otomatis ke tabel arsip_dokumen (is_locked = true)
            $arsipId = (string) Str::uuid();
            $arsipPayload = [
                'id' => $arsipId,
                'divisi_id' => $rapat->divisi_id,
                'created_by' => $notulensi->notulis_id,
                'no_surat' => $nomorNotulensi,
                'tgl_surat' => $rapat->tanggal_rapat?->toDateString() ?? $now->toDateString(),
                'perihal' => 'Notulensi Rapat: ' . $rapat->judul_rapat,
                'kategori' => 'Notulensi Rapat',
                'klasifikasi' => $rapat->getKlasifikasiArsipLabel(),
                'file_path' => $rawRelPath,
                'version' => 'v1.0',
                'is_locked' => true,
                'is_deleted' => false,
                'created_at' => $now,
            ];
            if (Schema::hasColumn('arsip_dokumen', 'pengirim')) {
                $arsipPayload['pengirim'] = 'Bawaslu Kota Cimahi';
            }
            $arsip = Arsip::create($arsipPayload);

            // 5. Stamping QR-Code Kriptografis SHA-256 via WatermarkService
            $qrToken = (string) Str::uuid();
            $verifyUrl = $frontendBase . '/verify-doc/' . $qrToken;

            $stampResult = $this->watermarkService->applyCryptographicQrStamp(
                Storage::disk('public')->path($rawRelPath),
                $verifyUrl,
                [
                    'no_surat' => $nomorNotulensi,
                    'kategori' => 'Notulensi Rapat',
                    'signed_by_name' => $actor->getDisplayName(),
                    'signed_by_role' => (string) $actor->role,
                    'signed_at_wib' => $signedAtWib,
                    'token' => $qrToken,
                ]
            );

            $signedRelPath = 'arsip/signed/' . $arsip->id . '_' . $qrToken . '.pdf';
            Storage::disk('public')->put($signedRelPath, $stampResult['pdf_binary']);
            $documentHash = $stampResult['document_hash'];

            $arsip->update([
                'document_hash' => $documentHash,
                'qr_verification_token' => $qrToken,
                'signed_at' => $now,
                'signed_by_id' => $actor->user_id,
                'signed_file_url' => $signedRelPath,
                'is_locked' => true,
            ]);

            QrVerifikasiDokumen::create([
                'id' => (string) Str::uuid(),
                'arsip_id' => $arsip->id,
                'jenis_dokumen' => 'Notulensi Rapat',
                'qr_verification_token' => $qrToken,
                'document_hash' => $documentHash,
                'signed_file_path' => $signedRelPath,
                'signed_by_id' => $actor->user_id,
                'signed_at' => $now,
                'verified_count' => 0,
                'is_active' => true,
                'metadata' => [
                    'no_surat' => $nomorNotulensi,
                    'perihal' => 'Notulensi Rapat: ' . $rapat->judul_rapat,
                    'tgl_surat' => $rapat->tanggal_rapat?->toDateString() ?? $now->toDateString(),
                    'kategori' => 'Notulensi Rapat',
                    'klasifikasi' => $rapat->getKlasifikasiArsipLabel(),
                    'pengirim' => 'Bawaslu Kota Cimahi',
                    'divisi' => $rapat->divisi?->nama_divisi ?? 'Bawaslu Kota Cimahi',
                    'rapat_id' => $rapat->rapat_id,
                    'judul_rapat' => $rapat->judul_rapat,
                ],
            ]);

            // 6. Perbarui notulensi menjadi FINAL_TERVERIFIKASI & rapat menjadi SELESAI
            $notulensi->update([
                'status' => NotulensiRapat::STATUS_FINAL_TERVERIFIKASI,
                'arsip_id' => $arsip->id,
                'signed_file_path' => $signedRelPath,
                'finalized_at' => $now,
                'finalized_by_id' => $actor->user_id,
            ]);

            $rapat->update([
                'status' => AgendaRapat::STATUS_SELESAI,
            ]);

            // 7. Integrasi ke Modul Disposisi (tanpa merusak state machine disposisi)
            $attachedToDisposisi = false;
            if ($rapat->disposisi_id && $rapat->disposisi && $rapat->disposisi->status !== DisposisiSurat::STATUS_CANCELLED) {
                if ($autoAttachDisposisi) {
                    $rapat->disposisi->update([
                        'file_bukti_url' => $signedRelPath,
                    ]);
                    $attachedToDisposisi = true;
                }

                RiwayatDisposisi::create([
                    'id' => (string) Str::uuid(),
                    'disposisi_id' => $rapat->disposisi_id,
                    'actor_id' => $actor->user_id,
                    'status_lama' => $rapat->disposisi->status,
                    'status_baru' => $rapat->disposisi->status,
                    'keterangan' => sprintf(
                        'Notulensi rapat resmi (%s — "%s") telah difinalisasi & terverifikasi QR SHA-256%s.',
                        $nomorNotulensi,
                        Str::limit($rapat->judul_rapat, 90),
                        $attachedToDisposisi ? ' serta ditautkan otomatis sebagai lampiran bukti tindak lanjut' : ''
                    ),
                    'created_at' => $now,
                ]);
            }

            // 8. Catat audit_log_trail immutable
            $this->recordAuditLog(
                $actor,
                'FINALIZE_NOTULENSI_RAPAT',
                'rapat:' . $rapat->rapat_id,
                sprintf('Finalisasi Notulensi Rapat %s ("%s") & auto-QR SHA-256 (Hash: %s...)', $nomorNotulensi, Str::limit($rapat->judul_rapat, 80), substr($documentHash, 0, 16)),
                $ip
            );

            $this->recordAuditLog(
                $actor,
                'SIGN_QR_ARSIP',
                'arsip:' . $arsip->id,
                sprintf('Pengesahan otomatis QR-Code SHA-256 dari E-Notulensi %s (Token: %s)', $nomorNotulensi, $qrToken),
                $ip
            );

            return [
                'nomor_notulensi' => $nomorNotulensi,
                'arsip_id' => $arsip->id,
                'qr_verification_token' => $qrToken,
                'document_hash' => $documentHash,
                'verify_url' => $verifyUrl,
                'attached_to_disposisi' => $attachedToDisposisi,
                'page_count' => $stampResult['page_count'],
            ];
        });

        // Kirim notifikasi WA non-blocking ke peserta internal rapat bahwa notulensi resmi telah terbit
        $waMeta = $this->notifyInternalParticipants($rapat, 'NOTULENSI_FINAL', $txResult['verify_url']);

        return [
            'rapat' => $this->getDetail($actor, $rapat->rapat_id),
            'meta' => array_merge($waMeta, $txResult),
        ];
    }

    /**
     * Menambahkan action item tindak lanjut hasil rapat.
     */
    public function addActionItem(User $actor, string $rapatId, array $data, string $ip): array
    {
        $rapat = AgendaRapat::findOrFail($rapatId);

        if (!$this->canManageRapat($actor, $rapat)) {
            throw new AccessDeniedHttpException('Akses ditolak: Anda tidak berwenang menambahkan action item pada rapat ini.');
        }

        if ($rapat->status === AgendaRapat::STATUS_DIBATALKAN) {
            throw new UnprocessableEntityHttpException('Tidak dapat menambah action item pada rapat yang dibatalkan.');
        }

        $pic = User::findOrFail($data['pic_user_id']);
        if ($pic->isTamu()) {
            throw new UnprocessableEntityHttpException('Akun Tamu tidak dapat ditunjuk sebagai PIC action item.');
        }

        $item = RapatActionItem::create([
            'id' => (string) Str::uuid(),
            'rapat_id' => $rapat->rapat_id,
            'pic_user_id' => $pic->user_id,
            'uraian_tugas' => trim((string) $data['uraian_tugas']),
            'batas_waktu' => !empty($data['batas_waktu']) ? Carbon::parse($data['batas_waktu'])->toDateString() : null,
            'status' => RapatActionItem::STATUS_TODO,
            'catatan_hasil' => isset($data['catatan_hasil']) && trim((string) $data['catatan_hasil']) !== ''
                ? trim((string) $data['catatan_hasil'])
                : null,
        ]);

        $this->recordAuditLog(
            $actor,
            'ADD_RAPAT_ACTION_ITEM',
            'rapat:' . $rapat->rapat_id,
            sprintf('Menambahkan action item "%s" untuk PIC %s', Str::limit($item->uraian_tugas, 80), $pic->getDisplayName()),
            $ip
        );

        return $this->getDetail($actor, $rapat->rapat_id);
    }

    /**
     * Memperbarui progres status action item (TODO -> IN_PROGRESS -> DONE) & catatan hasil.
     * Hanya PIC terkait, pembuat, pimpinan rapat, notulis, Pimpinan, atau Super Admin yang berwenang.
     */
    public function updateActionItem(User $actor, string $rapatId, string $itemId, array $data, string $ip): array
    {
        $rapat = AgendaRapat::findOrFail($rapatId);

        if (!$this->canViewRapat($actor, $rapat)) {
            throw new AccessDeniedHttpException('Akses ditolak: Anda tidak berwenang mengakses rapat ini.');
        }

        $item = RapatActionItem::where('rapat_id', $rapat->rapat_id)->findOrFail($itemId);

        $canUpdate = $item->pic_user_id === $actor->user_id || $this->canManageRapat($actor, $rapat);
        if (!$canUpdate || $actor->isTamu()) {
            throw new AccessDeniedHttpException(
                'Akses ditolak: Hanya PIC terkait, pembuat/pimpinan/notulis rapat, atau Super Admin yang berwenang memperbarui action item.'
            );
        }

        $payload = [];
        if (isset($data['status'])) {
            $statusBaru = strtoupper(trim((string) $data['status']));
            if (!in_array($statusBaru, RapatActionItem::STATUS_LIST, true)) {
                throw new UnprocessableEntityHttpException('Status action item tidak valid.');
            }
            $payload['status'] = $statusBaru;
            $payload['completed_at'] = $statusBaru === RapatActionItem::STATUS_DONE ? Carbon::now() : null;
        }

        if (array_key_exists('catatan_hasil', $data)) {
            $payload['catatan_hasil'] = trim((string) ($data['catatan_hasil'] ?? '')) ?: null;
        }
        if (array_key_exists('uraian_tugas', $data) && $this->canManageRapat($actor, $rapat)) {
            $payload['uraian_tugas'] = trim((string) $data['uraian_tugas']);
        }
        if (array_key_exists('batas_waktu', $data) && $this->canManageRapat($actor, $rapat)) {
            $payload['batas_waktu'] = !empty($data['batas_waktu']) ? Carbon::parse($data['batas_waktu'])->toDateString() : null;
        }

        $item->update($payload);

        $this->recordAuditLog(
            $actor,
            'UPDATE_RAPAT_ACTION_ITEM',
            'rapat:' . $rapat->rapat_id,
            sprintf('Memperbarui action item "%s" -> status %s', Str::limit($item->uraian_tugas, 80), $item->status),
            $ip
        );

        return $this->getDetail($actor, $rapat->rapat_id);
    }

    /**
     * Menghapus action item dari agenda rapat.
     */
    public function deleteActionItem(User $actor, string $rapatId, string $itemId, string $ip): array
    {
        $rapat = AgendaRapat::findOrFail($rapatId);

        if (!$this->canManageRapat($actor, $rapat)) {
            throw new AccessDeniedHttpException('Akses ditolak: Anda tidak berwenang menghapus action item pada rapat ini.');
        }

        $item = RapatActionItem::where('rapat_id', $rapat->rapat_id)->findOrFail($itemId);
        $uraian = $item->uraian_tugas;
        $item->delete();

        $this->recordAuditLog(
            $actor,
            'DELETE_RAPAT_ACTION_ITEM',
            'rapat:' . $rapat->rapat_id,
            sprintf('Menghapus action item "%s" dari rapat "%s"', Str::limit($uraian, 80), Str::limit($rapat->judul_rapat, 70)),
            $ip
        );

        return $this->getDetail($actor, $rapat->rapat_id);
    }

    /**
     * Mengirim notifikasi WA non-blocking (try-catch) ke peserta internal rapat yang memiliki nomor WhatsApp.
     *
     * @return array{whatsapp_sent_count: int, whatsapp_attempted: int}
     */
    protected function notifyInternalParticipants(AgendaRapat $rapat, string $eventType, ?string $verifyUrl = null): array
    {
        $rapat->loadMissing(['peserta.user']);
        $frontendBase = rtrim((string) config('app.frontend_url', 'http://localhost:4200'), '/');

        $tanggalLabel = $rapat->tanggal_rapat
            ? Carbon::parse($rapat->tanggal_rapat)->format('d/m/Y')
            : '-';
        $waktuLabel = $rapat->waktu_mulai . ($rapat->waktu_selesai ? (' - ' . $rapat->waktu_selesai) : '') . ' WIB';

        $attempted = 0;
        $sent = 0;

        foreach ($rapat->peserta as $p) {
            $phone = trim((string) ($p->user?->whatsapp_number ?? ''));
            if ($phone === '') {
                continue;
            }
            $attempted++;
            try {
                $res = $this->fonnteService->sendRapatAlert($phone, [
                    'event_type' => $eventType,
                    'sifat' => $rapat->sifat,
                    'judul_rapat' => $rapat->judul_rapat,
                    'kategori_label' => $rapat->getKategoriLabel(),
                    'tanggal_label' => $tanggalLabel,
                    'waktu_label' => $waktuLabel,
                    'lokasi' => $rapat->lokasi,
                    'verify_url' => $verifyUrl ?? '',
                    'app_url' => $frontendBase . '/dashboard/rapat',
                ]);
                if (!empty($res['success'])) {
                    $sent++;
                }
            } catch (\Throwable $e) {
                Log::warning("Pengiriman WA rapat [{$eventType}] ke {$phone} diabaikan (non-blocking): " . $e->getMessage());
            }
        }

        return [
            'whatsapp_sent_count' => $sent,
            'whatsapp_attempted' => $attempted,
        ];
    }

    /**
     * Menghasilkan nomor dokumen notulensi unik format NOT/XXX/BAWASLU-CMH/MM/YYYY.
     */
    protected function generateUniqueNotulensiNumber(Carbon $date): string
    {
        $local = $date->copy()->timezone('Asia/Jakarta');
        $mm = $local->format('m');
        $yyyy = $local->format('Y');
        $seq = Arsip::where('kategori', 'Notulensi Rapat')->count() + 1;

        while (true) {
            $candidate = sprintf('NOT/%03d/BAWASLU-CMH/%s/%s', $seq, $mm, $yyyy);
            if (!Arsip::where('no_surat', $candidate)->exists()) {
                return $candidate;
            }
            $seq++;
        }
    }

    /**
     * Pencatatan jejak audit ke tabel audit_log_trail eksisting secara aman.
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
            Log::warning("Gagal mencatat audit_log_trail [{$action}]: " . $e->getMessage());
        }
    }

    /**
     * Memformat entitas AgendaRapat beserta relasi & hak akses kontekstual ke payload JSON konsisten.
     */
    public function formatRapat(AgendaRapat $r, User $viewer, bool $includeFullDetails = false): array
    {
        $frontendBase = rtrim((string) config('app.frontend_url', 'http://localhost:4200'), '/');

        $pesertaCollection = $r->relationLoaded('peserta') ? $r->peserta : collect();
        $actionCollection = $r->relationLoaded('actionItems') ? $r->actionItems : collect();
        $myPeserta = $pesertaCollection->first(fn (PesertaRapat $p) => $p->user_id === $viewer->user_id);

        $notulensi = $r->relationLoaded('notulensi') ? $r->notulensi : null;
        $notulensiFinal = $notulensi && $notulensi->isFinalized();
        $qrToken = $notulensi?->arsip?->qr_verification_token;

        $canManage = $this->canManageRapat($viewer, $r);
        $canFinalize = $this->canFinalizeNotulensi($viewer, $r)
            && !$notulensiFinal
            && $r->status !== AgendaRapat::STATUS_DIBATALKAN;

        $payload = [
            'rapat_id' => $r->rapat_id,
            'disposisi_id' => $r->disposisi_id,
            'surat_undangan_id' => $r->surat_undangan_id,
            'divisi_id' => $r->divisi_id,
            'pembuat_id' => $r->pembuat_id,
            'pimpinan_rapat_id' => $r->pimpinan_rapat_id,
            'notulis_id' => $r->notulis_id,
            'judul_rapat' => $r->judul_rapat,
            'nomor_undangan' => $r->nomor_undangan,
            'kategori_rapat' => $r->kategori_rapat,
            'kategori_label' => $r->getKategoriLabel(),
            'sifat' => $r->sifat,
            'tanggal_rapat' => $r->tanggal_rapat?->toDateString(),
            'waktu_mulai' => $r->waktu_mulai,
            'waktu_selesai' => $r->waktu_selesai,
            'lokasi' => $r->lokasi,
            'tautan_daring' => $r->tautan_daring,
            'agenda_pembahasan' => $r->agenda_pembahasan,
            'status' => $r->status,
            'reminder_h1_sent_at' => $r->reminder_h1_sent_at?->toIso8601String(),
            'catatan_pembatalan' => $r->catatan_pembatalan,
            'created_at' => $r->created_at?->toIso8601String(),
            'updated_at' => $r->updated_at?->toIso8601String(),
            'divisi' => $r->relationLoaded('divisi') && $r->divisi ? [
                'divisi_id' => $r->divisi->divisi_id,
                'nama_divisi' => $r->divisi->nama_divisi,
            ] : null,
            'pembuat' => $r->relationLoaded('pembuat') && $r->pembuat ? [
                'user_id' => $r->pembuat->user_id,
                'name' => $r->pembuat->getDisplayName(),
                'role' => $r->pembuat->role,
            ] : null,
            'pimpinan_rapat' => $r->relationLoaded('pimpinanRapat') && $r->pimpinanRapat ? [
                'user_id' => $r->pimpinanRapat->user_id,
                'name' => $r->pimpinanRapat->getDisplayName(),
                'role' => $r->pimpinanRapat->role,
            ] : null,
            'notulis' => $r->relationLoaded('notulis') && $r->notulis ? [
                'user_id' => $r->notulis->user_id,
                'name' => $r->notulis->getDisplayName(),
                'role' => $r->notulis->role,
            ] : null,
            'disposisi' => $r->relationLoaded('disposisi') && $r->disposisi ? [
                'id' => $r->disposisi->id,
                'status' => $r->disposisi->status,
                'sifat' => $r->disposisi->sifat,
                'instruksi' => $r->disposisi->instruksi,
                'no_surat_masuk' => $r->disposisi->arsip?->no_surat,
                'perihal_surat_masuk' => $r->disposisi->arsip?->perihal,
            ] : null,
            'surat_undangan' => $r->relationLoaded('suratUndangan') && $r->suratUndangan ? [
                'draft_id' => $r->suratUndangan->draft_id,
                'nomor_surat_resmi' => $r->suratUndangan->nomor_surat_resmi,
                'perihal' => $r->suratUndangan->perihal,
                'status' => $r->suratUndangan->status,
                'qr_verification_token' => $r->suratUndangan->arsip?->qr_verification_token,
            ] : null,
            'stats' => [
                'total_peserta' => $pesertaCollection->count(),
                'hadir_count' => $pesertaCollection->where('status_kehadiran', PesertaRapat::STATUS_HADIR)->count(),
                'izin_count' => $pesertaCollection->where('status_kehadiran', PesertaRapat::STATUS_IZIN)->count(),
                'total_action_items' => $actionCollection->count(),
                'done_action_items' => $actionCollection->where('status', RapatActionItem::STATUS_DONE)->count(),
            ],
            'my_presensi' => $myPeserta ? [
                'peserta_id' => $myPeserta->id,
                'peran_rapat' => $myPeserta->peran_rapat,
                'status_kehadiran' => $myPeserta->status_kehadiran,
                'waktu_hadir' => $myPeserta->waktu_hadir?->toIso8601String(),
            ] : null,
            'notulensi_summary' => $notulensi ? [
                'notulensi_id' => $notulensi->notulensi_id,
                'status' => $notulensi->status,
                'arsip_id' => $notulensi->arsip_id,
                'nomor_notulensi' => $notulensi->arsip?->no_surat,
                'qr_verification_token' => $qrToken,
                'document_hash' => $notulensi->arsip?->document_hash,
                'verify_url' => $qrToken ? ($frontendBase . '/verify-doc/' . $qrToken) : null,
                'finalized_at' => $notulensi->finalized_at?->toIso8601String(),
            ] : null,
            'permissions' => [
                'can_manage' => $canManage,
                'can_edit_rapat' => $canManage && !$notulensiFinal && $r->status !== AgendaRapat::STATUS_DIBATALKAN,
                'can_edit_notulensi' => $canManage && !$notulensiFinal && $r->status !== AgendaRapat::STATUS_DIBATALKAN,
                'can_finalize_notulensi' => $canFinalize,
                'can_self_checkin' => $myPeserta !== null && !$viewer->isTamu() && $r->status !== AgendaRapat::STATUS_DIBATALKAN,
            ],
        ];

        if ($includeFullDetails) {
            $payload['peserta'] = $pesertaCollection->map(fn (PesertaRapat $p) => [
                'id' => $p->id,
                'user_id' => $p->user_id,
                'is_eksternal' => $p->user_id === null,
                'nama' => $p->getDisplayName(),
                'nama_eksternal' => $p->nama_eksternal,
                'instansi' => $p->getInstansiLabel(),
                'instansi_eksternal' => $p->instansi_eksternal,
                'jabatan_peserta' => $p->jabatan_peserta ?: ($p->user?->role ?? '-'),
                'peran_rapat' => $p->peran_rapat,
                'status_kehadiran' => $p->status_kehadiran,
                'waktu_hadir' => $p->waktu_hadir?->toIso8601String(),
                'catatan_kehadiran' => $p->catatan_kehadiran,
            ])->values()->all();

            $payload['notulensi'] = $notulensi ? [
                'notulensi_id' => $notulensi->notulensi_id,
                'notulis_id' => $notulensi->notulis_id,
                'notulis_nama' => $notulensi->notulis?->getDisplayName(),
                'ringkasan_pembahasan' => $notulensi->ringkasan_pembahasan,
                'keputusan_rapat' => $notulensi->keputusan_rapat,
                'catatan_tambahan' => $notulensi->catatan_tambahan,
                'status' => $notulensi->status,
                'arsip_id' => $notulensi->arsip_id,
                'nomor_notulensi' => $notulensi->arsip?->no_surat,
                'document_hash' => $notulensi->arsip?->document_hash,
                'qr_verification_token' => $qrToken,
                'verify_url' => $qrToken ? ($frontendBase . '/verify-doc/' . $qrToken) : null,
                'finalized_at' => $notulensi->finalized_at?->toIso8601String(),
                'finalized_by' => $notulensi->finalizedBy ? [
                    'user_id' => $notulensi->finalizedBy->user_id,
                    'name' => $notulensi->finalizedBy->getDisplayName(),
                    'role' => $notulensi->finalizedBy->role,
                ] : null,
                'updated_at' => $notulensi->updated_at?->toIso8601String(),
            ] : null;

            $payload['action_items'] = $actionCollection->map(fn (RapatActionItem $a) => [
                'id' => $a->id,
                'pic_user_id' => $a->pic_user_id,
                'pic' => $a->pic ? [
                    'user_id' => $a->pic->user_id,
                    'name' => $a->pic->getDisplayName(),
                    'role' => $a->pic->role,
                    'divisi' => $a->pic->divisi?->nama_divisi,
                ] : null,
                'uraian_tugas' => $a->uraian_tugas,
                'batas_waktu' => $a->batas_waktu?->toDateString(),
                'status' => $a->status,
                'catatan_hasil' => $a->catatan_hasil,
                'completed_at' => $a->completed_at?->toIso8601String(),
                'can_update' => !$viewer->isTamu() && ($a->pic_user_id === $viewer->user_id || $canManage),
                'can_delete' => $canManage,
            ])->values()->all();
        }

        return $payload;
    }
}
