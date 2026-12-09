<?php

namespace App\Services;

use App\Models\AgendaRapat;
use App\Models\Arsip;
use App\Models\AuditLog;
use App\Models\DisposisiSurat;
use App\Models\Divisi;
use App\Models\KodeKlasifikasiSurat;
use App\Models\QrVerifikasiDokumen;
use App\Models\RiwayatDisposisi;
use App\Models\RiwayatParafSurat;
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
 * Layanan inti Modul E-Drafting, Penomoran Surat Otomatis (Perbawaslu No. 11/2020),
 * dan Alur Paraf Berjenjang Surat Keluar (Bottom-Up Approval-to-Sign Workflow).
 */
class SuratKeluarService
{
    protected NomorSuratService $nomorSuratService;
    protected DisposisiService $disposisiService;
    protected WatermarkService $watermarkService;
    protected FonnteService $fonnteService;

    public function __construct(
        NomorSuratService $nomorSuratService,
        DisposisiService $disposisiService,
        WatermarkService $watermarkService,
        FonnteService $fonnteService
    ) {
        $this->nomorSuratService = $nomorSuratService;
        $this->disposisiService = $disposisiService;
        $this->watermarkService = $watermarkService;
        $this->fonnteService = $fonnteService;
    }

    /**
     * Memeriksa hak akses pengguna terhadap satu draft surat keluar (proteksi Anti-IDOR surat RAHASIA).
     */
    public function canViewDraft(User $user, SuratKeluarDraft $draft): bool
    {
        if ($user->isSuperAdmin()) {
            return true;
        }

        if ($user->isPengawasTps()) {
            return false;
        }

        $isOwner = $draft->pembuat_id === $user->user_id;
        $isCurrentReviewer = $draft->current_reviewer_id === $user->user_id;

        // Surat bersifat RAHASIA hanya dapat dilihat Pembuat, Reviewer aktif, rantai paraf terkait, Ketua, & Super Admin
        if ($draft->isRahasia()) {
            if ($isOwner || $isCurrentReviewer || $user->isKetuaBawaslu()) {
                return true;
            }

            return $draft->riwayatParaf()->where('actor_id', $user->user_id)->exists();
        }

        // Draft mentah (belum diajukan) hanya untuk pembuat, Kordiv divisinya, Pimpinan, & Super Admin
        if ($draft->status === SuratKeluarDraft::STATUS_DRAFT) {
            return $isOwner
                || $user->isPimpinan()
                || ($user->isKepalaDivisi() && $draft->divisi_id === $user->divisi_id);
        }

        // Surat non-rahasia yang sudah diajukan/terbit dapat dipantau aparatur internal
        return true;
    }

    /**
     * Menerapkan penyaringan keamanan query agar daftar draft tidak membocorkan naskah RAHASIA atau DRAFT privat.
     */
    protected function applyVisibilityScope(Builder $query, User $user): Builder
    {
        if ($user->isSuperAdmin()) {
            return $query;
        }

        return $query->where(function (Builder $q) use ($user) {
            // 1. Draft RAHASIA hanya terlihat bagi pihak berwenang
            $q->where(function (Builder $qRahasia) use ($user) {
                $qRahasia->where('sifat', SuratKeluarDraft::SIFAT_RAHASIA);
                if (!$user->isKetuaBawaslu()) {
                    $qRahasia->where(function (Builder $sub) use ($user) {
                        $sub->where('pembuat_id', $user->user_id)
                            ->orWhere('current_reviewer_id', $user->user_id)
                            ->orWhereHas('riwayatParaf', function (Builder $rp) use ($user) {
                                $rp->where('actor_id', $user->user_id);
                            });
                    });
                }
            })
            // 2. Draft NON-RAHASIA: bila masih DRAFT hanya untuk pembuat/Kordiv divisi/Pimpinan; selain itu terlihat internal
            ->orWhere(function (Builder $qNormal) use ($user) {
                $qNormal->where('sifat', '!=', SuratKeluarDraft::SIFAT_RAHASIA)
                    ->where(function (Builder $sub) use ($user) {
                        $sub->where('status', '!=', SuratKeluarDraft::STATUS_DRAFT)
                            ->orWhere('pembuat_id', $user->user_id);

                        if ($user->isPimpinan()) {
                            $sub->orWhere('status', SuratKeluarDraft::STATUS_DRAFT);
                        } elseif ($user->isKepalaDivisi() && $user->divisi_id) {
                            $sub->orWhere(function (Builder $kadiv) use ($user) {
                                $kadiv->where('status', SuratKeluarDraft::STATUS_DRAFT)
                                    ->where('divisi_id', $user->divisi_id);
                            });
                        }
                    });
            });
        });
    }

    /**
     * Scope daftar draft yang sedang berada pada antrean paraf/persetujuan pengguna yang sedang login.
     */
    protected function applyNeedMyParafScope(Builder $query, User $user): Builder
    {
        if ($user->isSuperAdmin()) {
            return $query->whereIn('status', [
                SuratKeluarDraft::STATUS_MENUNGGU_PARAF_KADIV,
                SuratKeluarDraft::STATUS_MENUNGGU_PARAF_KOORSEK,
                SuratKeluarDraft::STATUS_MENUNGGU_PERSETUJUAN_KETUA,
            ]);
        }

        if ($user->isKetuaBawaslu()) {
            return $query->where('status', SuratKeluarDraft::STATUS_MENUNGGU_PERSETUJUAN_KETUA);
        }

        if ($user->isKoordinatorSekretariat()) {
            return $query->where('status', SuratKeluarDraft::STATUS_MENUNGGU_PARAF_KOORSEK);
        }

        if ($user->isKepalaDivisi()) {
            return $query->where('status', SuratKeluarDraft::STATUS_MENUNGGU_PARAF_KADIV)
                ->where(function (Builder $q) use ($user) {
                    $q->where('current_reviewer_id', $user->user_id);
                    if ($user->divisi_id) {
                        $q->orWhere(function (Builder $divQ) use ($user) {
                            $divQ->whereNull('current_reviewer_id')
                                ->where('divisi_id', $user->divisi_id);
                        });
                    }
                });
        }

        // Staf/Tamu tidak memiliki antrean paraf struktural
        return $query->whereRaw('1 = 0');
    }

    /**
     * Memeriksa apakah aktor berhak melakukan paraf/revisi pada status draft saat ini.
     */
    public function canActAsCurrentReviewer(User $user, SuratKeluarDraft $draft): bool
    {
        if ($user->isTamu() || $user->isPengawasTps()) {
            return false;
        }

        return match ($draft->status) {
            SuratKeluarDraft::STATUS_MENUNGGU_PARAF_KADIV => $user->isSuperAdmin()
                || ($user->isKepalaDivisi() && (
                    $draft->current_reviewer_id === $user->user_id
                    || ($draft->current_reviewer_id === null && $draft->divisi_id === $user->divisi_id)
                )),
            SuratKeluarDraft::STATUS_MENUNGGU_PARAF_KOORSEK => $user->canParafKoorsek(),
            SuratKeluarDraft::STATUS_MENUNGGU_PERSETUJUAN_KETUA => $user->canPublishSuratKeluar(),
            default => false,
        };
    }

    /**
     * Mengambil daftar Master Kode Klasifikasi Perbawaslu No. 11/2020.
     */
    public function getKlasifikasiList(bool $activeOnly = false): array
    {
        $query = KodeKlasifikasiSurat::query()->orderBy('kode', 'asc');
        if ($activeOnly) {
            $query->where('is_active', true);
        }

        return $query->get()->map(fn (KodeKlasifikasiSurat $k) => [
            'id' => $k->id,
            'kode' => $k->kode,
            'nama_klasifikasi' => $k->nama_klasifikasi,
            'deskripsi' => $k->deskripsi,
            'is_active' => $k->is_active,
        ])->all();
    }

    /**
     * Menambahkan Kode Klasifikasi baru (khusus Admin / Super Admin).
     */
    public function storeKlasifikasi(User $actor, array $data, string $ip): array
    {
        if (!$actor->isSuperAdmin()) {
            throw new AccessDeniedHttpException(
                'Akses ditolak: Hanya Super Administrator yang berwenang mengelola master kode klasifikasi surat.'
            );
        }

        $klasifikasi = KodeKlasifikasiSurat::create([
            'id' => (string) Str::uuid(),
            'kode' => strtoupper(trim((string) $data['kode'])),
            'nama_klasifikasi' => trim((string) $data['nama_klasifikasi']),
            'deskripsi' => isset($data['deskripsi']) ? trim((string) $data['deskripsi']) : null,
            'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true,
        ]);

        $this->recordAuditLog(
            $actor,
            'CREATE_KLASIFIKASI_SURAT',
            'klasifikasi:' . $klasifikasi->id,
            sprintf('Menambahkan kode klasifikasi Perbawaslu %s (%s)', $klasifikasi->kode, $klasifikasi->nama_klasifikasi),
            $ip
        );

        return [
            'id' => $klasifikasi->id,
            'kode' => $klasifikasi->kode,
            'nama_klasifikasi' => $klasifikasi->nama_klasifikasi,
            'deskripsi' => $klasifikasi->deskripsi,
            'is_active' => $klasifikasi->is_active,
        ];
    }

    /**
     * Mengambil daftar pejabat reviewer (Kordiv, Koordinator Sekretariat, Ketua) & daftar pegawai untuk Surat Tugas.
     */
    public function getReviewersAndStaff(User $actor): array
    {
        if (!$actor->canAccessSuratKeluar()) {
            throw new AccessDeniedHttpException('Akses ditolak: Akun Anda tidak berwenang mengakses modul E-Surat Keluar.');
        }

        $activeUsers = User::with('divisi')
            ->where('status_aktif', true)
            ->orderBy('role')
            ->orderBy('username')
            ->get()
            ->filter(fn (User $u) => !$u->isTamu() && !$u->isPengawasTps())
            ->values();

        $mapper = fn (User $u) => [
            'user_id' => $u->user_id,
            'name' => $u->getDisplayName(),
            'username' => $u->username,
            'email' => $u->email,
            'role' => $u->role,
            'divisi_id' => $u->divisi_id,
            'nama_divisi' => $u->divisi?->nama_divisi ?? 'Bawaslu Kota Cimahi',
            'has_whatsapp' => !empty($u->whatsapp_number),
            'same_divisi' => $actor->divisi_id && $u->divisi_id === $actor->divisi_id,
        ];

        return [
            'kadiv' => $activeUsers->filter(fn (User $u) => $u->isKepalaDivisi())->map($mapper)->values()->all(),
            'koorsek' => $activeUsers->filter(fn (User $u) => $u->isKoordinatorSekretariat())->map($mapper)->values()->all(),
            'ketua' => $activeUsers->filter(fn (User $u) => $u->isKetuaBawaslu())->map($mapper)->values()->all(),
            'pegawai' => $activeUsers->map($mapper)->values()->all(),
        ];
    }

    /**
     * Menghitung ringkasan counter antrean paraf & status draft untuk Sidebar badge dan Dashboard Home.
     */
    public function getSummary(User $user): array
    {
        if (!$user->canAccessSuratKeluar()) {
            return [
                'draft_saya' => 0,
                'perlu_revisi_saya' => 0,
                'sedang_diproses_saya' => 0,
                'menunggu_paraf_saya' => 0,
                'terbit_count' => 0,
                'total_visible' => 0,
                'badge_count' => 0,
            ];
        }

        $draftSaya = SuratKeluarDraft::where('pembuat_id', $user->user_id)
            ->where('status', SuratKeluarDraft::STATUS_DRAFT)
            ->count();

        $perluRevisiSaya = SuratKeluarDraft::where('pembuat_id', $user->user_id)
            ->where('status', SuratKeluarDraft::STATUS_PERLU_REVISI)
            ->count();

        $sedangDiprosesSaya = SuratKeluarDraft::where('pembuat_id', $user->user_id)
            ->whereIn('status', [
                SuratKeluarDraft::STATUS_MENUNGGU_PARAF_KADIV,
                SuratKeluarDraft::STATUS_MENUNGGU_PARAF_KOORSEK,
                SuratKeluarDraft::STATUS_MENUNGGU_PERSETUJUAN_KETUA,
            ])
            ->count();

        $menungguParafSaya = $this->applyNeedMyParafScope(
            $this->applyVisibilityScope(SuratKeluarDraft::query(), $user),
            $user
        )->count();

        $terbitCount = $this->applyVisibilityScope(SuratKeluarDraft::query(), $user)
            ->where('status', SuratKeluarDraft::STATUS_TERBIT_TERVERIFIKASI)
            ->count();

        $totalVisible = $this->applyVisibilityScope(SuratKeluarDraft::query(), $user)->count();

        return [
            'draft_saya' => $draftSaya,
            'perlu_revisi_saya' => $perluRevisiSaya,
            'sedang_diproses_saya' => $sedangDiprosesSaya,
            'menunggu_paraf_saya' => $menungguParafSaya,
            'terbit_count' => $terbitCount,
            'total_visible' => $totalVisible,
            // Badge Sidebar menyorot tugas aktif user: antrean paraf + draft yang dikembalikan untuk revisi
            'badge_count' => $menungguParafSaya + $perluRevisiSaya,
        ];
    }

    /**
     * Mengambil daftar draft surat keluar dengan filter tab, jenis naskah, sifat, status, disposisi, dan pencarian.
     */
    public function getList(User $user, array $filters = []): array
    {
        if (!$user->canAccessSuratKeluar()) {
            throw new AccessDeniedHttpException('Akses ditolak: Akun Anda tidak berwenang mengakses modul E-Surat Keluar.');
        }

        $tab = strtolower(trim((string) ($filters['tab'] ?? 'all')));

        $listRelations = [
            'klasifikasi',
            'divisi',
            'pembuat.divisi',
            'currentReviewer.divisi',
            'disposisi.arsip',
            'arsip.signedBy',
            'riwayatParaf.actor',
        ];
        if (Schema::hasTable('agenda_rapat')) {
            $listRelations[] = 'agendaRapats.notulensi.arsip';
        }
        $query = SuratKeluarDraft::with($listRelations);

        $this->applyVisibilityScope($query, $user);

        if ($tab === 'my_drafts') {
            $query->where('pembuat_id', $user->user_id);
        } elseif ($tab === 'need_my_paraf') {
            $this->applyNeedMyParafScope($query, $user);
        } elseif ($tab === 'need_revision') {
            $query->where('pembuat_id', $user->user_id)
                ->where('status', SuratKeluarDraft::STATUS_PERLU_REVISI);
        } elseif ($tab === 'published') {
            $query->where('status', SuratKeluarDraft::STATUS_TERBIT_TERVERIFIKASI);
        } else {
            $tab = 'all';
        }

        if (!empty($filters['jenis_naskah'])) {
            $query->where('jenis_naskah', strtoupper(trim((string) $filters['jenis_naskah'])));
        }

        if (!empty($filters['sifat'])) {
            $query->where('sifat', strtoupper(trim((string) $filters['sifat'])));
        }

        if (!empty($filters['status'])) {
            $query->where('status', strtoupper(trim((string) $filters['status'])));
        }

        if (!empty($filters['disposisi_id'])) {
            $query->where('disposisi_id', trim((string) $filters['disposisi_id']));
        }

        if (!empty($filters['search'])) {
            $keyword = '%' . strtolower(trim((string) $filters['search'])) . '%';
            $query->where(function (Builder $q) use ($keyword) {
                $q->whereRaw('LOWER(perihal) LIKE ?', [$keyword])
                    ->orWhereRaw('LOWER(tujuan_penerima) LIKE ?', [$keyword])
                    ->orWhereRaw('LOWER(COALESCE(nomor_surat_resmi, \'\')) LIKE ?', [$keyword])
                    ->orWhereHas('klasifikasi', function (Builder $qk) use ($keyword) {
                        $qk->whereRaw('LOWER(kode) LIKE ?', [$keyword])
                            ->orWhereRaw('LOWER(nama_klasifikasi) LIKE ?', [$keyword]);
                    });
            });
        }

        $items = $query->orderBy('updated_at', 'desc')->get();

        return [
            'tab' => $tab,
            'summary' => $this->getSummary($user),
            'items' => $items->map(fn (SuratKeluarDraft $d) => $this->formatDraft($d, $user, false))->values()->all(),
        ];
    }

    /**
     * Mengambil detail lengkap satu draft surat keluar beserta stepper dan riwayat paraf kronologis.
     */
    public function getDetail(User $user, string $draftId): array
    {
        $detailRelations = [
            'klasifikasi',
            'divisi',
            'pembuat.divisi',
            'currentReviewer.divisi',
            'disposisi.arsip',
            'disposisi.pengirim',
            'disposisi.penerima',
            'arsip.signedBy',
            'riwayatParaf.actor.divisi',
        ];
        if (Schema::hasTable('agenda_rapat')) {
            $detailRelations[] = 'agendaRapats.notulensi.arsip';
        }
        $draft = SuratKeluarDraft::with($detailRelations)->findOrFail($draftId);

        if (!$this->canViewDraft($user, $draft)) {
            throw new AccessDeniedHttpException(
                'Akses ditolak: Draft surat keluar ini bersifat terbatas/RAHASIA dan tidak dapat diakses oleh akun Anda.'
            );
        }

        return $this->formatDraft($draft, $user, true);
    }

    /**
     * Membuat draft surat keluar baru (opsional terhubung ke tiket Disposisi untuk surat balasan).
     */
    public function createDraft(User $actor, array $data, string $ip): array
    {
        if (!$actor->canCreateSuratKeluar()) {
            throw new AccessDeniedHttpException(
                'Akses ditolak: Akun dengan peran Tamu atau Pengawas TPS tidak diizinkan membuat draft surat keluar.'
            );
        }

        $klasifikasi = KodeKlasifikasiSurat::findOrFail($data['klasifikasi_id']);
        if (!$klasifikasi->is_active) {
            throw new UnprocessableEntityHttpException('Kode klasifikasi surat yang dipilih sedang tidak aktif.');
        }

        $sifat = strtoupper(trim((string) $data['sifat']));
        $metaSurat = is_array($data['meta_surat'] ?? null) ? $data['meta_surat'] : [];
        $disposisi = null;

        if (!empty($data['disposisi_id'])) {
            $disposisi = DisposisiSurat::with('arsip')->findOrFail($data['disposisi_id']);
            if (!$this->disposisiService->canViewDisposisi($actor, $disposisi)) {
                throw new AccessDeniedHttpException(
                    'Akses ditolak: Anda tidak memiliki kewenangan menautkan draft pada disposisi bersifat RAHASIA ini.'
                );
            }
            if ($disposisi->status === DisposisiSurat::STATUS_CANCELLED) {
                throw new UnprocessableEntityHttpException(
                    'Disposisi yang sudah dibatalkan tidak dapat dibuatkan surat balasan.'
                );
            }
            // Jangan turunkan klasifikasi kerahasiaan dari disposisi RAHASIA
            if ($disposisi->isRahasia()) {
                $sifat = SuratKeluarDraft::SIFAT_RAHASIA;
            }
            // Prefill metadata rujukan surat masuk jika jenis naskah adalah SURAT_BALASAN
            if (
                strtoupper((string) $data['jenis_naskah']) === SuratKeluarDraft::JENIS_SURAT_BALASAN
                && $disposisi->arsip
            ) {
                $metaSurat['nomor_surat_rujukan'] = $metaSurat['nomor_surat_rujukan'] ?? $disposisi->arsip->no_surat;
                $metaSurat['tanggal_surat_rujukan'] = $metaSurat['tanggal_surat_rujukan'] ?? $disposisi->arsip->tgl_surat;
            }
        }

        $divisiId = !empty($data['divisi_id'])
            ? (string) $data['divisi_id']
            : ($actor->divisi_id ?: Divisi::query()->value('divisi_id'));

        if (!$divisiId) {
            throw new UnprocessableEntityHttpException('Divisi asal surat wajib tersedia sebelum membuat draft.');
        }

        $now = Carbon::now();

        $draft = DB::transaction(function () use ($actor, $klasifikasi, $disposisi, $divisiId, $data, $sifat, $metaSurat, $now) {
            $created = SuratKeluarDraft::create([
                'draft_id' => (string) Str::uuid(),
                'disposisi_id' => $disposisi?->id,
                'klasifikasi_id' => $klasifikasi->id,
                'divisi_id' => $divisiId,
                'pembuat_id' => $actor->user_id,
                'jenis_naskah' => strtoupper(trim((string) $data['jenis_naskah'])),
                'sifat' => $sifat,
                'tujuan_penerima' => trim((string) $data['tujuan_penerima']),
                'alamat_tujuan' => isset($data['alamat_tujuan']) && trim((string) $data['alamat_tujuan']) !== ''
                    ? trim((string) $data['alamat_tujuan'])
                    : null,
                'perihal' => trim((string) $data['perihal']),
                'lampiran' => isset($data['lampiran']) && trim((string) $data['lampiran']) !== ''
                    ? trim((string) $data['lampiran'])
                    : null,
                'tanggal_surat' => Carbon::parse($data['tanggal_surat'])->toDateString(),
                'isi_surat' => trim((string) $data['isi_surat']),
                'tembusan' => isset($data['tembusan']) && trim((string) $data['tembusan']) !== ''
                    ? trim((string) $data['tembusan'])
                    : null,
                'meta_surat' => !empty($metaSurat) ? $metaSurat : null,
                'status' => SuratKeluarDraft::STATUS_DRAFT,
                'versi_revisi' => 1,
                'current_reviewer_id' => $actor->user_id,
            ]);

            $catatanAwal = $disposisi
                ? sprintf(
                    'Draft %s dibuat oleh %s (%s) sebagai tindak lanjut disposisi surat %s.',
                    $created->getJenisNaskahLabel(),
                    $actor->getDisplayName(),
                    $actor->role,
                    $disposisi->arsip?->no_surat ?? '-'
                )
                : sprintf(
                    'Draft %s dibuat oleh %s (%s) dengan kode klasifikasi %s.',
                    $created->getJenisNaskahLabel(),
                    $actor->getDisplayName(),
                    $actor->role,
                    $klasifikasi->kode
                );

            RiwayatParafSurat::create([
                'id' => (string) Str::uuid(),
                'draft_id' => $created->draft_id,
                'actor_id' => $actor->user_id,
                'aksi' => RiwayatParafSurat::AKSI_BUAT_DRAFT,
                'status_lama' => null,
                'status_baru' => SuratKeluarDraft::STATUS_DRAFT,
                'versi_revisi' => 1,
                'catatan' => $catatanAwal,
                'created_at' => $now,
            ]);

            return $created;
        });

        $this->recordAuditLog(
            $actor,
            'CREATE_SURAT_DRAFT',
            'surat_keluar:' . $draft->draft_id,
            sprintf('Membuat draft %s "%s" (Kode: %s, Sifat: %s)', $draft->jenis_naskah, Str::limit($draft->perihal, 120), $klasifikasi->kode, $sifat),
            $ip
        );

        return $this->getDetail($actor, $draft->draft_id);
    }

    /**
     * Memperbarui konten draft surat keluar (hanya diizinkan oleh pembuat atau Super Admin saat DRAFT / PERLU_REVISI).
     */
    public function updateDraft(User $actor, string $draftId, array $data, string $ip): array
    {
        $draft = SuratKeluarDraft::with('disposisi')->findOrFail($draftId);

        if ($draft->pembuat_id !== $actor->user_id && !$actor->isSuperAdmin()) {
            throw new AccessDeniedHttpException(
                'Akses ditolak: Hanya pembuat draft atau Super Admin yang dapat mengubah isi draft ini.'
            );
        }

        if (!$draft->isEditable()) {
            throw new UnprocessableEntityHttpException(
                'Draft tidak dapat diubah karena sedang berada dalam proses paraf atau telah diterbitkan.'
            );
        }

        if (isset($data['klasifikasi_id'])) {
            $kl = KodeKlasifikasiSurat::findOrFail($data['klasifikasi_id']);
            if (!$kl->is_active) {
                throw new UnprocessableEntityHttpException('Kode klasifikasi yang dipilih sedang tidak aktif.');
            }
        }

        $payload = [];
        foreach ([
            'klasifikasi_id',
            'divisi_id',
            'jenis_naskah',
            'sifat',
            'tujuan_penerima',
            'alamat_tujuan',
            'perihal',
            'lampiran',
            'tanggal_surat',
            'isi_surat',
            'tembusan',
            'meta_surat',
        ] as $field) {
            if (array_key_exists($field, $data)) {
                $val = $data[$field];
                if (in_array($field, ['jenis_naskah', 'sifat'], true) && is_string($val)) {
                    $val = strtoupper(trim($val));
                } elseif ($field === 'tanggal_surat' && !empty($val)) {
                    $val = Carbon::parse($val)->toDateString();
                } elseif (is_string($val)) {
                    $val = trim($val) !== '' ? trim($val) : null;
                }
                $payload[$field] = $val;
            }
        }

        // Jaga agar sifat surat balasan dari disposisi RAHASIA tidak diturunkan
        if ($draft->disposisi && $draft->disposisi->isRahasia()) {
            $payload['sifat'] = SuratKeluarDraft::SIFAT_RAHASIA;
        }

        $draft->update($payload);

        $this->recordAuditLog(
            $actor,
            'UPDATE_SURAT_DRAFT',
            'surat_keluar:' . $draft->draft_id,
            sprintf('Memperbarui konten draft "%s" (Status: %s, Versi: v%d)', Str::limit($draft->perihal, 120), $draft->status, $draft->versi_revisi),
            $ip
        );

        return $this->getDetail($actor, $draft->draft_id);
    }

    /**
     * Mengajukan draft surat keluar ke jenjang paraf berikutnya sesuai peran pembuat.
     * - Staf -> MENUNGGU_PARAF_KADIV
     * - Kordiv/Kepala Divisi -> MENUNGGU_PARAF_KOORSEK
     * - Koordinator Sekretariat / Ketua -> MENUNGGU_PERSETUJUAN_KETUA
     */
    public function ajukanParaf(User $actor, string $draftId, array $options, string $ip): array
    {
        $draft = SuratKeluarDraft::with(['pembuat', 'klasifikasi', 'divisi'])->findOrFail($draftId);

        if ($draft->pembuat_id !== $actor->user_id && !$actor->isSuperAdmin()) {
            throw new AccessDeniedHttpException(
                'Akses ditolak: Hanya pembuat draft atau Super Admin yang dapat mengajukan paraf.'
            );
        }

        if (!$draft->isEditable()) {
            throw new UnprocessableEntityHttpException(
                'Draft hanya dapat diajukan paraf apabila berstatus DRAFT atau PERLU_REVISI.'
            );
        }

        $pembuat = $draft->pembuat ?? $actor;
        $requestedReviewerId = !empty($options['reviewer_id']) ? (string) $options['reviewer_id'] : null;

        // Tentukan jenjang tujuan awal secara bottom-up
        if ($pembuat->isKetuaBawaslu()) {
            $statusBaru = SuratKeluarDraft::STATUS_MENUNGGU_PERSETUJUAN_KETUA;
            $targetReviewer = $pembuat;
        } elseif ($pembuat->isKoordinatorSekretariat()) {
            $statusBaru = SuratKeluarDraft::STATUS_MENUNGGU_PERSETUJUAN_KETUA;
            $targetReviewer = $this->resolveKetuaReviewer($requestedReviewerId);
        } elseif ($pembuat->isKepalaDivisi()) {
            $statusBaru = SuratKeluarDraft::STATUS_MENUNGGU_PARAF_KOORSEK;
            $targetReviewer = $this->resolveKoorsekReviewer($requestedReviewerId);
        } else {
            $statusBaru = SuratKeluarDraft::STATUS_MENUNGGU_PARAF_KADIV;
            $targetReviewer = $this->resolveKadivReviewer($draft->divisi_id, $requestedReviewerId);
        }

        $statusLama = $draft->status;
        $isResubmit = $statusLama === SuratKeluarDraft::STATUS_PERLU_REVISI;
        $versiBaru = $isResubmit ? ($draft->versi_revisi + 1) : $draft->versi_revisi;
        $aksi = $isResubmit ? RiwayatParafSurat::AKSI_REVISI_DIAJUKAN : RiwayatParafSurat::AKSI_AJUKAN_PARAF;
        $catatanUser = isset($options['catatan']) ? trim((string) $options['catatan']) : '';
        $catatanLog = $catatanUser !== ''
            ? $catatanUser
            : ($isResubmit
                ? sprintf('Draft revisi v%d diajukan kembali oleh %s kepada %s.', $versiBaru, $actor->getDisplayName(), $targetReviewer?->getDisplayName() ?? 'Reviewer')
                : sprintf('Draft diajukan untuk paraf oleh %s kepada %s.', $actor->getDisplayName(), $targetReviewer?->getDisplayName() ?? 'Reviewer'));

        $now = Carbon::now();

        DB::transaction(function () use ($draft, $actor, $statusLama, $statusBaru, $versiBaru, $aksi, $catatanLog, $targetReviewer, $now) {
            $draft->update([
                'status' => $statusBaru,
                'versi_revisi' => $versiBaru,
                'current_reviewer_id' => $targetReviewer?->user_id,
            ]);

            RiwayatParafSurat::create([
                'id' => (string) Str::uuid(),
                'draft_id' => $draft->draft_id,
                'actor_id' => $actor->user_id,
                'aksi' => $aksi,
                'status_lama' => $statusLama,
                'status_baru' => $statusBaru,
                'versi_revisi' => $versiBaru,
                'catatan' => $catatanLog,
                'created_at' => $now,
            ]);
        });

        $draft->refresh()->load(['klasifikasi', 'pembuat', 'currentReviewer']);

        $this->recordAuditLog(
            $actor,
            'AJUKAN_PARAF_SURAT',
            'surat_keluar:' . $draft->draft_id,
            sprintf('Mengajukan paraf draft "%s" (%s -> %s, v%d)', Str::limit($draft->perihal, 110), $statusLama, $statusBaru, $versiBaru),
            $ip
        );

        $waMeta = $this->notifyReviewerViaWhatsApp($draft, $targetReviewer, $actor, 'PENGAJUAN_PARAF', $catatanLog);

        return [
            'draft' => $this->getDetail($actor, $draft->draft_id),
            'meta' => $waMeta,
        ];
    }

    /**
     * Memproses paraf berjenjang:
     * - Kordiv/Kepala Divisi: MENUNGGU_PARAF_KADIV -> MENUNGGU_PARAF_KOORSEK
     * - Koordinator Sekretariat: MENUNGGU_PARAF_KOORSEK -> MENUNGGU_PERSETUJUAN_KETUA
     */
    public function parafDraft(User $actor, string $draftId, array $options, string $ip): array
    {
        $draft = SuratKeluarDraft::with(['pembuat', 'klasifikasi', 'divisi'])->findOrFail($draftId);

        $statusLama = $draft->status;

        if ($statusLama === SuratKeluarDraft::STATUS_MENUNGGU_PARAF_KADIV) {
            if (!$this->canActAsCurrentReviewer($actor, $draft)) {
                throw new AccessDeniedHttpException(
                    'Akses ditolak: Tahap ini hanya dapat diparaf oleh Kepala Divisi / Kordiv terkait atau Super Admin.'
                );
            }

            $statusBaru = SuratKeluarDraft::STATUS_MENUNGGU_PARAF_KOORSEK;
            $nextReviewer = $this->resolveKoorsekReviewer(!empty($options['next_reviewer_id']) ? (string) $options['next_reviewer_id'] : null);
            $aksi = RiwayatParafSurat::AKSI_PARAF_KADIV;
            $auditAction = 'PARAF_SURAT_KADIV';
            $defaultNote = sprintf('Paraf Kordiv/Kepala Divisi disetujui oleh %s dan diteruskan ke Koordinator Sekretariat.', $actor->getDisplayName());
        } elseif ($statusLama === SuratKeluarDraft::STATUS_MENUNGGU_PARAF_KOORSEK) {
            if (!$this->canActAsCurrentReviewer($actor, $draft)) {
                throw new AccessDeniedHttpException(
                    'Akses ditolak: Tahap ini hanya dapat diparaf oleh Koordinator Sekretariat atau Super Admin.'
                );
            }

            $statusBaru = SuratKeluarDraft::STATUS_MENUNGGU_PERSETUJUAN_KETUA;
            $nextReviewer = $this->resolveKetuaReviewer(!empty($options['next_reviewer_id']) ? (string) $options['next_reviewer_id'] : null);
            $aksi = RiwayatParafSurat::AKSI_PARAF_KOORSEK;
            $auditAction = 'PARAF_SURAT_KOORSEK';
            $defaultNote = sprintf('Paraf Koordinator Sekretariat disetujui oleh %s dan diteruskan kepada Ketua Bawaslu untuk persetujuan final.', $actor->getDisplayName());
        } elseif ($statusLama === SuratKeluarDraft::STATUS_MENUNGGU_PERSETUJUAN_KETUA) {
            if (!$actor->canPublishSuratKeluar()) {
                throw new AccessDeniedHttpException(
                    'Akses ditolak: Tahap persetujuan akhir hanya dapat diproses oleh Ketua Bawaslu atau Super Admin.'
                );
            }
            throw new UnprocessableEntityHttpException(
                'Draft sudah berada pada tahap persetujuan Ketua. Gunakan aksi "Setujui & Terbitkan" untuk membangkitkan nomor surat resmi & segel QR SHA-256.'
            );
        } else {
            if (!$actor->canParafKadiv() && !$actor->canParafKoorsek()) {
                throw new AccessDeniedHttpException(
                    'Akses ditolak: Peran Anda tidak memiliki kewenangan memaraf surat keluar.'
                );
            }
            throw new UnprocessableEntityHttpException(
                sprintf('Draft dengan status %s tidak berada pada tahap paraf berjenjang.', $statusLama)
            );
        }

        $catatanUser = isset($options['catatan']) ? trim((string) $options['catatan']) : '';
        $catatanLog = $catatanUser !== '' ? $catatanUser : $defaultNote;
        $now = Carbon::now();

        DB::transaction(function () use ($draft, $actor, $statusLama, $statusBaru, $aksi, $catatanLog, $nextReviewer, $now) {
            $draft->update([
                'status' => $statusBaru,
                'current_reviewer_id' => $nextReviewer?->user_id,
            ]);

            RiwayatParafSurat::create([
                'id' => (string) Str::uuid(),
                'draft_id' => $draft->draft_id,
                'actor_id' => $actor->user_id,
                'aksi' => $aksi,
                'status_lama' => $statusLama,
                'status_baru' => $statusBaru,
                'versi_revisi' => $draft->versi_revisi,
                'catatan' => $catatanLog,
                'created_at' => $now,
            ]);
        });

        $draft->refresh()->load(['klasifikasi', 'pembuat', 'currentReviewer']);

        $this->recordAuditLog(
            $actor,
            $auditAction,
            'surat_keluar:' . $draft->draft_id,
            sprintf('Paraf draft "%s" (%s -> %s)', Str::limit($draft->perihal, 110), $statusLama, $statusBaru),
            $ip
        );

        $waMeta = $this->notifyReviewerViaWhatsApp($draft, $nextReviewer, $actor, 'PARAF_DITERUSKAN', $catatanLog);

        return [
            'draft' => $this->getDetail($actor, $draft->draft_id),
            'meta' => $waMeta,
        ];
    }

    /**
     * Mengembalikan draft surat kepada pembuat untuk direvisi dengan catatan revisi wajib.
     */
    public function kembalikanRevisi(User $actor, string $draftId, string $catatan, string $ip): array
    {
        $draft = SuratKeluarDraft::with(['pembuat', 'klasifikasi'])->findOrFail($draftId);

        $inReviewStage = in_array($draft->status, [
            SuratKeluarDraft::STATUS_MENUNGGU_PARAF_KADIV,
            SuratKeluarDraft::STATUS_MENUNGGU_PARAF_KOORSEK,
            SuratKeluarDraft::STATUS_MENUNGGU_PERSETUJUAN_KETUA,
        ], true);

        if (!$inReviewStage) {
            if (!$actor->canParafKadiv() && !$actor->canParafKoorsek() && !$actor->canPublishSuratKeluar()) {
                throw new AccessDeniedHttpException('Akses ditolak: Anda tidak memiliki kewenangan mengembalikan revisi.');
            }
            throw new UnprocessableEntityHttpException(
                sprintf('Draft dengan status %s tidak dapat dikembalikan untuk revisi.', $draft->status)
            );
        }

        if (!$this->canActAsCurrentReviewer($actor, $draft)) {
            throw new AccessDeniedHttpException(
                'Akses ditolak: Hanya pejabat pemeriksa pada tahap aktif saat ini atau Super Admin yang dapat mengembalikan revisi.'
            );
        }

        $statusLama = $draft->status;
        $catatanClean = trim($catatan);
        $now = Carbon::now();

        DB::transaction(function () use ($draft, $actor, $statusLama, $catatanClean, $now) {
            $draft->update([
                'status' => SuratKeluarDraft::STATUS_PERLU_REVISI,
                'catatan_revisi_terakhir' => $catatanClean,
                'current_reviewer_id' => $draft->pembuat_id,
            ]);

            RiwayatParafSurat::create([
                'id' => (string) Str::uuid(),
                'draft_id' => $draft->draft_id,
                'actor_id' => $actor->user_id,
                'aksi' => RiwayatParafSurat::AKSI_KEMBALIKAN_REVISI,
                'status_lama' => $statusLama,
                'status_baru' => SuratKeluarDraft::STATUS_PERLU_REVISI,
                'versi_revisi' => $draft->versi_revisi,
                'catatan' => $catatanClean,
                'created_at' => $now,
            ]);
        });

        $draft->refresh()->load(['klasifikasi', 'pembuat']);

        $this->recordAuditLog(
            $actor,
            'REVISI_SURAT_DRAFT',
            'surat_keluar:' . $draft->draft_id,
            sprintf('Draft "%s" dikembalikan untuk revisi (v%d): %s', Str::limit($draft->perihal, 100), $draft->versi_revisi, Str::limit($catatanClean, 160)),
            $ip
        );

        $waMeta = $this->notifyReviewerViaWhatsApp($draft, $draft->pembuat, $actor, 'PERLU_REVISI', $catatanClean);

        return [
            'draft' => $this->getDetail($actor, $draft->draft_id),
            'meta' => $waMeta,
        ];
    }

    /**
     * Persetujuan final & penerbitan surat keluar oleh Ketua Bawaslu / Super Admin secara atomik:
     * 1) Generate Nomor Surat Otomatis Anti-Duplikat (Perbawaslu 11/2020 + lockForUpdate)
     * 2) Render PDF Naskah Dinas Resmi Bawaslu Kota Cimahi
     * 3) Simpan otomatis ke arsip_dokumen (E-Arsip)
     * 4) Stamping QR-Code Kriptografis SHA-256 + simpan ke qr_verifikasi_dokumen + kunci arsip
     * 5) Tautkan log penerbitan pada riwayat_disposisi jika terhubung ke tiket disposisi
     * 6) Rekam riwayat_paraf_surat & audit_log_trail + kirim notifikasi WA non-blocking
     */
    public function terbitkanSurat(User $actor, string $draftId, array $options, string $ip): array
    {
        if (!$actor->canPublishSuratKeluar()) {
            throw new AccessDeniedHttpException(
                'Akses ditolak: Hanya Ketua Bawaslu atau Super Administrator yang berwenang menyetujui final dan menerbitkan nomor surat resmi.'
            );
        }

        $draft = SuratKeluarDraft::with([
            'klasifikasi',
            'divisi',
            'pembuat.divisi',
            'disposisi.arsip',
            'riwayatParaf.actor',
        ])->findOrFail($draftId);

        if ($draft->status !== SuratKeluarDraft::STATUS_MENUNGGU_PERSETUJUAN_KETUA) {
            throw new UnprocessableEntityHttpException(
                'Surat hanya dapat diterbitkan setelah menyelesaikan jenjang paraf dan berstatus MENUNGGU_PERSETUJUAN_KETUA.'
            );
        }

        $catatanKetua = isset($options['catatan']) && trim((string) $options['catatan']) !== ''
            ? trim((string) $options['catatan'])
            : 'Disetujui untuk diterbitkan secara resmi dengan penomoran otomatis dan segel QR-Code SHA-256.';

        $now = Carbon::now();
        $signedAtWib = $now->copy()->timezone('Asia/Jakarta')->format('d/m/Y H:i:s') . ' WIB';
        $frontendBase = rtrim((string) config('app.frontend_url', 'http://localhost:4200'), '/');

        $txResult = DB::transaction(function () use ($draft, $actor, $catatanKetua, $now, $signedAtWib, $frontendBase, $ip) {
            // 1. Bangkitkan Nomor Surat Otomatis Atomik Anti-Duplikat (lockForUpdate)
            $numbering = $this->nomorSuratService->generateNextNumber(
                $draft->klasifikasi,
                $draft->jenis_naskah,
                $draft->tanggal_surat
            );
            $nomorResmi = $numbering['nomor_surat'];

            // 2. Bangkitkan PDF Naskah Dinas Resmi (DomPDF via NaskahDinasPdfService bila tersedia, atau fallback FPDF)
            $rawPdfBinary = $this->renderPublishedPdfBinary($draft, $nomorResmi, $actor, $now);
            $rawRelPath = 'arsip/surat-keluar/' . $draft->draft_id . '_raw.pdf';
            Storage::disk('public')->put($rawRelPath, $rawPdfBinary);

            // 3. Buat entri resmi pada tabel arsip_dokumen (E-Arsip)
            $arsipId = (string) Str::uuid();
            $kategoriArsip = $draft->getKategoriArsip();
            $arsipPayload = [
                'id' => $arsipId,
                'divisi_id' => $draft->divisi_id,
                'created_by' => $draft->pembuat_id,
                'no_surat' => $nomorResmi,
                'tgl_surat' => $draft->tanggal_surat?->toDateString() ?? $now->toDateString(),
                'perihal' => $draft->perihal,
                'kategori' => $kategoriArsip,
                'klasifikasi' => $draft->getKlasifikasiArsipLabel(),
                'file_path' => $rawRelPath,
                'version' => 'v' . $draft->versi_revisi . '.0',
                'is_locked' => true,
                'is_deleted' => false,
                'created_at' => $now,
            ];
            if (Schema::hasColumn('arsip_dokumen', 'pengirim')) {
                $arsipPayload['pengirim'] = 'Bawaslu Kota Cimahi';
            }
            $arsip = Arsip::create($arsipPayload);

            // 4. Stamping QR-Code Kriptografis SHA-256 via WatermarkService eksisting
            $qrToken = (string) Str::uuid();
            $verifyUrl = $frontendBase . '/verify-doc/' . $qrToken;

            $stampResult = $this->watermarkService->applyCryptographicQrStamp(
                Storage::disk('public')->path($rawRelPath),
                $verifyUrl,
                [
                    'no_surat' => $nomorResmi,
                    'kategori' => $kategoriArsip,
                    'signed_by_name' => $actor->getDisplayName(),
                    'signed_by_role' => (string) $actor->role,
                    'signed_at_wib' => $signedAtWib,
                    'token' => $qrToken,
                ]
            );

            $signedRelPath = 'arsip/signed/' . $arsip->id . '_' . $qrToken . '.pdf';
            Storage::disk('public')->put($signedRelPath, $stampResult['pdf_binary']);
            $documentHash = $stampResult['document_hash'];

            // Perbarui arsip_dokumen dengan sidik jari SHA-256 & token verifikasi QR
            $arsip->update([
                'document_hash' => $documentHash,
                'qr_verification_token' => $qrToken,
                'signed_at' => $now,
                'signed_by_id' => $actor->user_id,
                'signed_file_url' => $signedRelPath,
                'is_locked' => true,
            ]);

            // Simpan ke pusat registri publik qr_verifikasi_dokumen
            QrVerifikasiDokumen::create([
                'id' => (string) Str::uuid(),
                'arsip_id' => $arsip->id,
                'jenis_dokumen' => $kategoriArsip,
                'qr_verification_token' => $qrToken,
                'document_hash' => $documentHash,
                'signed_file_path' => $signedRelPath,
                'signed_by_id' => $actor->user_id,
                'signed_at' => $now,
                'verified_count' => 0,
                'is_active' => true,
                'metadata' => [
                    'no_surat' => $nomorResmi,
                    'perihal' => $draft->perihal,
                    'tgl_surat' => $draft->tanggal_surat?->toDateString() ?? $now->toDateString(),
                    'kategori' => $kategoriArsip,
                    'klasifikasi' => $draft->getKlasifikasiArsipLabel(),
                    'pengirim' => 'Bawaslu Kota Cimahi',
                    'tujuan_penerima' => $draft->tujuan_penerima,
                    'kode_klasifikasi' => $draft->klasifikasi?->kode,
                    'jenis_naskah' => $draft->jenis_naskah,
                    'divisi' => $draft->divisi?->nama_divisi ?? 'Bawaslu Kota Cimahi',
                    'draft_id' => $draft->draft_id,
                ],
            ]);

            // 5. Perbarui status draft menjadi TERBIT_TERVERIFIKASI
            $draft->update([
                'status' => SuratKeluarDraft::STATUS_TERBIT_TERVERIFIKASI,
                'nomor_surat_resmi' => $nomorResmi,
                'arsip_id' => $arsip->id,
                'signed_file_path' => $signedRelPath,
                'current_reviewer_id' => null,
                'published_at' => $now,
            ]);

            // 6. Catat riwayat paraf final (append-only)
            RiwayatParafSurat::create([
                'id' => (string) Str::uuid(),
                'draft_id' => $draft->draft_id,
                'actor_id' => $actor->user_id,
                'aksi' => RiwayatParafSurat::AKSI_SETUJUI_TERBITKAN,
                'status_lama' => SuratKeluarDraft::STATUS_MENUNGGU_PERSETUJUAN_KETUA,
                'status_baru' => SuratKeluarDraft::STATUS_TERBIT_TERVERIFIKASI,
                'versi_revisi' => $draft->versi_revisi,
                'catatan' => sprintf('%s [Nomor Resmi: %s | Token QR: %s]', $catatanKetua, $nomorResmi, $qrToken),
                'created_at' => $now,
            ]);

            // 7. Jika terhubung dengan Disposisi, catat ke riwayat_disposisi bahwa surat balasan resmi telah terbit
            if ($draft->disposisi_id && $draft->disposisi) {
                RiwayatDisposisi::create([
                    'id' => (string) Str::uuid(),
                    'disposisi_id' => $draft->disposisi_id,
                    'actor_id' => $actor->user_id,
                    'status_lama' => $draft->disposisi->status,
                    'status_baru' => $draft->disposisi->status,
                    'keterangan' => sprintf(
                        'Surat balasan/tindak lanjut resmi bernomor %s (%s) telah disetujui Ketua dan terverifikasi QR-Code SHA-256.',
                        $nomorResmi,
                        $draft->perihal
                    ),
                    'created_at' => $now,
                ]);
            }

            // 8. Catat audit_log_trail untuk penerbitan & pengesahan QR
            $this->recordAuditLog(
                $actor,
                'PUBLISH_SURAT_KELUAR',
                'surat_keluar:' . $draft->draft_id,
                sprintf('Penerbitan surat keluar resmi %s (%s) & integrasi E-Arsip + QR SHA-256 (Hash: %s...)', $nomorResmi, Str::limit($draft->perihal, 90), substr($documentHash, 0, 16)),
                $ip
            );

            $this->recordAuditLog(
                $actor,
                'SIGN_QR_ARSIP',
                'arsip:' . $arsip->id,
                sprintf('Pengesahan otomatis QR-Code & SHA-256 dari E-Drafting untuk dokumen %s (Token: %s)', $nomorResmi, $qrToken),
                $ip
            );

            return [
                'nomor_surat_resmi' => $nomorResmi,
                'arsip_id' => $arsip->id,
                'qr_verification_token' => $qrToken,
                'document_hash' => $documentHash,
                'verify_url' => $verifyUrl,
                'page_count' => $stampResult['page_count'],
            ];
        });

        $draft->refresh()->load(['klasifikasi', 'pembuat']);

        // Kirim notifikasi WA non-blocking kepada pembuat surat bahwa surat sudah terbit & siap unduh
        $waMeta = $this->notifyReviewerViaWhatsApp(
            $draft,
            $draft->pembuat,
            $actor,
            'TERBIT_TERVERIFIKASI',
            sprintf('Nomor Resmi: %s — Verifikasi QR: %s', $txResult['nomor_surat_resmi'], $txResult['verify_url'])
        );

        return [
            'draft' => $this->getDetail($actor, $draft->draft_id),
            'meta' => array_merge($waMeta, $txResult),
        ];
    }

    /**
     * Membatalkan draft surat keluar dengan alasan wajib (ditolak jika sudah TERBIT_TERVERIFIKASI).
     */
    public function batalkanDraft(User $actor, string $draftId, string $alasan, string $ip): array
    {
        $draft = SuratKeluarDraft::findOrFail($draftId);

        $canCancel = $actor->isSuperAdmin()
            || $actor->isKetuaBawaslu()
            || $draft->pembuat_id === $actor->user_id;

        if (!$canCancel) {
            throw new AccessDeniedHttpException(
                'Akses ditolak: Hanya pembuat draft, Ketua Bawaslu, atau Super Admin yang berwenang membatalkan draft.'
            );
        }

        if ($draft->isPublished()) {
            throw new UnprocessableEntityHttpException(
                'Surat yang sudah terbit resmi dan terverifikasi QR-Code tidak dapat dibatalkan.'
            );
        }

        if ($draft->status === SuratKeluarDraft::STATUS_DIBATALKAN) {
            throw new UnprocessableEntityHttpException('Draft ini sudah berstatus DIBATALKAN.');
        }

        $statusLama = $draft->status;
        $alasanClean = trim($alasan);
        $now = Carbon::now();

        DB::transaction(function () use ($draft, $actor, $statusLama, $alasanClean, $now) {
            $draft->update([
                'status' => SuratKeluarDraft::STATUS_DIBATALKAN,
                'current_reviewer_id' => null,
                'catatan_revisi_terakhir' => $alasanClean,
            ]);

            RiwayatParafSurat::create([
                'id' => (string) Str::uuid(),
                'draft_id' => $draft->draft_id,
                'actor_id' => $actor->user_id,
                'aksi' => RiwayatParafSurat::AKSI_BATALKAN,
                'status_lama' => $statusLama,
                'status_baru' => SuratKeluarDraft::STATUS_DIBATALKAN,
                'versi_revisi' => $draft->versi_revisi,
                'catatan' => $alasanClean,
                'created_at' => $now,
            ]);
        });

        $this->recordAuditLog(
            $actor,
            'CANCEL_SURAT_DRAFT',
            'surat_keluar:' . $draft->draft_id,
            sprintf('Draft "%s" dibatalkan. Alasan: %s', Str::limit($draft->perihal, 100), $alasanClean),
            $ip
        );

        return $this->getDetail($actor, $draft->draft_id);
    }

    /**
     * Menghasilkan biner PDF pratinjau draft (atau PDF final ber-QR jika sudah terbit) dengan cek Anti-IDOR.
     *
     * @return array{pdf_binary: string, filename: string, is_signed: bool, document_hash: ?string, qr_token: ?string}
     */
    public function getPreviewPdf(User $user, string $draftId): array
    {
        $draft = SuratKeluarDraft::with([
            'klasifikasi',
            'divisi',
            'pembuat.divisi',
            'arsip.signedBy',
            'riwayatParaf.actor',
        ])->findOrFail($draftId);

        if (!$this->canViewDraft($user, $draft)) {
            throw new AccessDeniedHttpException(
                'Akses ditolak: Anda tidak berwenang melihat pratinjau PDF draft bersifat terbatas/RAHASIA ini.'
            );
        }

        // Jika sudah terbit & file final ber-QR tersedia, kembalikan berkas asli utuh tanpa modifikasi
        if (
            $draft->isPublished()
            && $draft->signed_file_path
            && Storage::disk('public')->exists($draft->signed_file_path)
        ) {
            $safeNo = preg_replace('/[^A-Za-z0-9_-]/', '_', (string) ($draft->nomor_surat_resmi ?: $draft->draft_id));

            return [
                'pdf_binary' => (string) Storage::disk('public')->get($draft->signed_file_path),
                'filename' => "TERVERIFIKASI_QR_{$safeNo}.pdf",
                'is_signed' => true,
                'document_hash' => $draft->arsip?->document_hash,
                'qr_token' => $draft->arsip?->qr_verification_token,
            ];
        }

        // Render pratinjau PDF draft berkop dinas dengan penanda [DRAFT - BELUM BERNOMOR RESMI]
        $pdfBinary = $this->renderDraftPreviewPdfBinary($draft);
        $safePerihal = preg_replace('/[^A-Za-z0-9_-]/', '_', Str::limit($draft->perihal, 40, ''));

        return [
            'pdf_binary' => $pdfBinary,
            'filename' => "DRAFT_{$safePerihal}_v{$draft->versi_revisi}.pdf",
            'is_signed' => false,
            'document_hash' => null,
            'qr_token' => null,
        ];
    }

    /**
     * Mengambil file PDF final ber-QR utuh untuk diunduh (harus sudah TERBIT_TERVERIFIKASI).
     *
     * @return array{full_path: string, filename: string, document_hash: string, qr_token: string}
     */
    public function getSignedDownloadInfo(User $user, string $draftId, string $ip): array
    {
        $draft = SuratKeluarDraft::with('arsip')->findOrFail($draftId);

        if (!$this->canViewDraft($user, $draft)) {
            throw new AccessDeniedHttpException(
                'Akses ditolak: Anda tidak berwenang mengunduh surat keluar bersifat RAHASIA ini.'
            );
        }

        if (!$draft->isPublished() || !$draft->signed_file_path || !Storage::disk('public')->exists($draft->signed_file_path)) {
            abort(404, 'Berkas PDF terverifikasi QR-Code belum tersedia untuk draft ini.');
        }

        $this->recordAuditLog(
            $user,
            'DOWNLOAD_ARSIP',
            $draft->arsip_id ? ('arsip:' . $draft->arsip_id) : ('surat_keluar:' . $draft->draft_id),
            'Unduh PDF surat keluar terverifikasi QR SHA-256: ' . ($draft->nomor_surat_resmi ?? $draft->draft_id),
            $ip
        );

        $safeNo = preg_replace('/[^A-Za-z0-9_-]/', '_', (string) ($draft->nomor_surat_resmi ?: $draft->draft_id));

        return [
            'full_path' => Storage::disk('public')->path($draft->signed_file_path),
            'filename' => "TERVERIFIKASI_QR_{$safeNo}.pdf",
            'document_hash' => (string) ($draft->arsip?->document_hash ?? ''),
            'qr_token' => (string) ($draft->arsip?->qr_verification_token ?? ''),
        ];
    }

    /**
     * Merender biner PDF Naskah Dinas final menggunakan NaskahDinasPdfService (DomPDF) jika tersedia.
     */
    protected function renderPublishedPdfBinary(
        SuratKeluarDraft $draft,
        string $nomorResmi,
        User $ketua,
        Carbon $publishedAt
    ): string {
        if (class_exists(NaskahDinasPdfService::class)) {
            return app(NaskahDinasPdfService::class)->renderOfficialPdf($draft, $nomorResmi, $ketua, $publishedAt);
        }

        return $this->buildFallbackPdfBinary($draft, $nomorResmi, false);
    }

    /**
     * Merender biner PDF pratinjau draft menggunakan NaskahDinasPdfService (DomPDF) jika tersedia.
     */
    protected function renderDraftPreviewPdfBinary(SuratKeluarDraft $draft): string
    {
        if (class_exists(NaskahDinasPdfService::class)) {
            return app(NaskahDinasPdfService::class)->renderDraftPreviewPdf($draft);
        }

        return $this->buildFallbackPdfBinary($draft, '[DRAFT - BELUM BERNOMOR RESMI]', true);
    }

    /**
     * Fallback generator PDF 1.4 valid menggunakan FPDF apabila template Blade belum tersedia.
     */
    protected function buildFallbackPdfBinary(SuratKeluarDraft $draft, string $nomorLabel, bool $isDraft): string
    {
        $pdf = new \FPDF();
        $pdf->AddPage();
        $pdf->SetFont('Arial', 'B', 13);
        $pdf->Cell(0, 8, 'BADAN PENGAWAS PEMILIHAN UMUM KOTA CIMAHI', 0, 1, 'C');
        $pdf->SetFont('Arial', '', 9);
        $pdf->Cell(0, 5, 'Jl. Babakan No. 37, Kel. Cimahi, Kec. Cimahi Tengah, Kota Cimahi 40525', 0, 1, 'C');
        $pdf->Line(15, 26, 195, 26);
        $pdf->Ln(8);

        if ($isDraft) {
            $pdf->SetFont('Arial', 'B', 10);
            $pdf->SetTextColor(185, 28, 28);
            $pdf->Cell(0, 6, '[DRAFT - BELUM BERNOMOR RESMI]', 0, 1, 'C');
            $pdf->SetTextColor(15, 23, 42);
            $pdf->Ln(3);
        }

        $pdf->SetFont('Arial', 'B', 10);
        $pdf->MultiCell(0, 6, $this->sanitizeAscii("Nomor: {$nomorLabel}\nPerihal: {$draft->perihal}\nKepada Yth: {$draft->tujuan_penerima}"), 0, 'L');
        $pdf->Ln(4);
        $pdf->SetFont('Arial', '', 10);
        $pdf->MultiCell(0, 6, $this->sanitizeAscii($draft->isi_surat), 0, 'J');

        return $pdf->Output('S');
    }

    protected function sanitizeAscii(string $text): string
    {
        $replaced = str_replace(['—', '–', '•', '“', '”', '‘', '’'], ['-', '-', '|', '"', '"', "'", "'"], $text);
        $converted = @iconv('UTF-8', 'ISO-8859-1//TRANSLIT//IGNORE', $replaced);

        return $converted !== false ? $converted : preg_replace('/[^\x20-\x7E\r\n]/', '', $replaced);
    }

    /**
     * Memilih reviewer Kepala Divisi / Kordiv (memprioritaskan pilihan eksplisit lalu Kordiv satu divisi).
     */
    protected function resolveKadivReviewer(?string $divisiId, ?string $preferredId = null): ?User
    {
        if ($preferredId) {
            $chosen = User::where('user_id', $preferredId)->where('status_aktif', true)->first();
            if ($chosen && $chosen->isKepalaDivisi()) {
                return $chosen;
            }
            throw new UnprocessableEntityHttpException('Reviewer Kepala Divisi yang dipilih tidak valid atau bukan Kordiv/Kasubag aktif.');
        }

        $candidates = User::where('status_aktif', true)->get()->filter(fn (User $u) => $u->isKepalaDivisi());
        $sameDiv = $divisiId ? $candidates->firstWhere('divisi_id', $divisiId) : null;

        return $sameDiv ?? $candidates->first();
    }

    /**
     * Memilih reviewer Koordinator Sekretariat aktif.
     */
    protected function resolveKoorsekReviewer(?string $preferredId = null): ?User
    {
        if ($preferredId) {
            $chosen = User::where('user_id', $preferredId)->where('status_aktif', true)->first();
            if ($chosen && $chosen->isKoordinatorSekretariat()) {
                return $chosen;
            }
            throw new UnprocessableEntityHttpException('Reviewer Koordinator Sekretariat yang dipilih tidak valid.');
        }

        return User::where('status_aktif', true)->get()->first(fn (User $u) => $u->isKoordinatorSekretariat());
    }

    /**
     * Memilih reviewer Ketua Bawaslu aktif.
     */
    protected function resolveKetuaReviewer(?string $preferredId = null): ?User
    {
        if ($preferredId) {
            $chosen = User::where('user_id', $preferredId)->where('status_aktif', true)->first();
            if ($chosen && $chosen->isKetuaBawaslu()) {
                return $chosen;
            }
            throw new UnprocessableEntityHttpException('Reviewer Ketua Bawaslu yang dipilih tidak valid.');
        }

        return User::where('status_aktif', true)->get()->first(fn (User $u) => $u->isKetuaBawaslu());
    }

    /**
     * Mengirim notifikasi WhatsApp secara asinkron/non-blocking (try-catch) via FonnteService.
     * Kegagalan layanan eksternal TIDAK pernah membatalkan transaksi database.
     */
    protected function notifyReviewerViaWhatsApp(
        SuratKeluarDraft $draft,
        ?User $recipient,
        User $actor,
        string $eventType,
        string $catatan
    ): array {
        $targetPhone = trim((string) ($recipient?->whatsapp_number ?? ''));
        if ($targetPhone === '') {
            return [
                'whatsapp_notified' => false,
                'whatsapp_info' => 'Nomor WhatsApp penerima notifikasi belum terdaftar.',
            ];
        }

        try {
            $frontendBase = rtrim((string) config('app.frontend_url', 'http://localhost:4200'), '/');
            $payload = [
                'event_type' => $eventType,
                'jenis_naskah' => $draft->getJenisNaskahLabel(),
                'kode_klasifikasi' => $draft->klasifikasi?->kode ?? '-',
                'perihal' => $draft->perihal,
                'sifat' => $draft->sifat,
                'status' => $draft->status,
                'versi_revisi' => $draft->versi_revisi,
                'nomor_surat_resmi' => $draft->nomor_surat_resmi,
                'actor_nama' => $actor->getDisplayName(),
                'actor_role' => $actor->role,
                'catatan' => $catatan,
                'app_url' => $frontendBase . '/dashboard/surat-keluar',
            ];

            if (method_exists($this->fonnteService, 'sendParafSuratAlert')) {
                $waResult = $this->fonnteService->sendParafSuratAlert($targetPhone, $payload);
            } else {
                $waResult = $this->fonnteService->sendNotification(
                    $targetPhone,
                    'E-Surat Keluar & Paraf Bawaslu Kota Cimahi',
                    sprintf('[%s] %s — %s (%s)', $eventType, $draft->perihal, $catatan, $payload['app_url'])
                );
            }

            $ok = (bool) ($waResult['success'] ?? false);

            return [
                'whatsapp_notified' => $ok,
                'whatsapp_info' => $ok
                    ? 'Notifikasi WhatsApp berhasil dikirim kepada ' . ($recipient?->getDisplayName() ?? 'penerima') . '.'
                    : (string) ($waResult['message'] ?? 'Notifikasi WhatsApp tidak terkirim (API Fonnte non-aktif).'),
            ];
        } catch (\Throwable $e) {
            Log::warning('Kegagalan pengiriman notifikasi WA E-Surat Keluar diabaikan (non-blocking): ' . $e->getMessage());

            return [
                'whatsapp_notified' => false,
                'whatsapp_info' => 'Notifikasi WhatsApp dilewati karena kendala layanan eksternal.',
            ];
        }
    }

    /**
     * Mencatat jejak audit keamanan ke tabel immutable audit_log_trail.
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
     * Memformat entitas SuratKeluarDraft ke payload JSON konsisten beserta hak aksi UI untuk user aktif.
     */
    public function formatDraft(SuratKeluarDraft $draft, User $viewer, bool $includeRiwayat = false): array
    {
        $isOwner = $draft->pembuat_id === $viewer->user_id;
        $canEdit = $draft->isEditable() && ($isOwner || $viewer->isSuperAdmin());
        $canAjukan = $canEdit;
        $canParaf = in_array($draft->status, [
            SuratKeluarDraft::STATUS_MENUNGGU_PARAF_KADIV,
            SuratKeluarDraft::STATUS_MENUNGGU_PARAF_KOORSEK,
        ], true) && $this->canActAsCurrentReviewer($viewer, $draft);
        $canRevisi = in_array($draft->status, [
            SuratKeluarDraft::STATUS_MENUNGGU_PARAF_KADIV,
            SuratKeluarDraft::STATUS_MENUNGGU_PARAF_KOORSEK,
            SuratKeluarDraft::STATUS_MENUNGGU_PERSETUJUAN_KETUA,
        ], true) && $this->canActAsCurrentReviewer($viewer, $draft);
        $canTerbitkan = $draft->status === SuratKeluarDraft::STATUS_MENUNGGU_PERSETUJUAN_KETUA
            && $viewer->canPublishSuratKeluar();
        $canBatalkan = !$draft->isPublished()
            && $draft->status !== SuratKeluarDraft::STATUS_DIBATALKAN
            && ($isOwner || $viewer->isKetuaBawaslu() || $viewer->isSuperAdmin());

        // Susun ringkasan status 4 tahap stepper paraf berjenjang untuk visualisasi frontend
        $stepper = $this->buildStepperSummary($draft);

        $frontendBase = rtrim((string) config('app.frontend_url', 'http://localhost:4200'), '/');
        $qrToken = $draft->arsip?->qr_verification_token;

        $payload = [
            'draft_id' => $draft->draft_id,
            'disposisi_id' => $draft->disposisi_id,
            'klasifikasi_id' => $draft->klasifikasi_id,
            'divisi_id' => $draft->divisi_id,
            'pembuat_id' => $draft->pembuat_id,
            'jenis_naskah' => $draft->jenis_naskah,
            'jenis_naskah_label' => $draft->getJenisNaskahLabel(),
            'sifat' => $draft->sifat,
            'tujuan_penerima' => $draft->tujuan_penerima,
            'alamat_tujuan' => $draft->alamat_tujuan,
            'perihal' => $draft->perihal,
            'lampiran' => $draft->lampiran,
            'tanggal_surat' => $draft->tanggal_surat?->toDateString(),
            'isi_surat' => $draft->isi_surat,
            'tembusan' => $draft->tembusan,
            'meta_surat' => $draft->meta_surat,
            'status' => $draft->status,
            'versi_revisi' => $draft->versi_revisi,
            'current_reviewer_id' => $draft->current_reviewer_id,
            'nomor_surat_resmi' => $draft->nomor_surat_resmi,
            'arsip_id' => $draft->arsip_id,
            'signed_file_path' => $draft->signed_file_path,
            'catatan_revisi_terakhir' => $draft->catatan_revisi_terakhir,
            'published_at' => $draft->published_at?->toIso8601String(),
            'created_at' => $draft->created_at?->toIso8601String(),
            'updated_at' => $draft->updated_at?->toIso8601String(),
            'klasifikasi' => $draft->relationLoaded('klasifikasi') && $draft->klasifikasi ? [
                'id' => $draft->klasifikasi->id,
                'kode' => $draft->klasifikasi->kode,
                'nama_klasifikasi' => $draft->klasifikasi->nama_klasifikasi,
            ] : null,
            'divisi' => $draft->relationLoaded('divisi') && $draft->divisi ? [
                'divisi_id' => $draft->divisi->divisi_id,
                'nama_divisi' => $draft->divisi->nama_divisi,
            ] : null,
            'pembuat' => $draft->relationLoaded('pembuat') && $draft->pembuat ? [
                'user_id' => $draft->pembuat->user_id,
                'name' => $draft->pembuat->getDisplayName(),
                'role' => $draft->pembuat->role,
                'divisi' => $draft->pembuat->divisi?->nama_divisi,
            ] : null,
            'current_reviewer' => $draft->relationLoaded('currentReviewer') && $draft->currentReviewer ? [
                'user_id' => $draft->currentReviewer->user_id,
                'name' => $draft->currentReviewer->getDisplayName(),
                'role' => $draft->currentReviewer->role,
                'divisi' => $draft->currentReviewer->divisi?->nama_divisi,
            ] : null,
            'disposisi' => $draft->relationLoaded('disposisi') && $draft->disposisi ? [
                'id' => $draft->disposisi->id,
                'status' => $draft->disposisi->status,
                'sifat' => $draft->disposisi->sifat,
                'instruksi' => $draft->disposisi->instruksi,
                'no_surat_masuk' => $draft->disposisi->arsip?->no_surat,
                'perihal_surat_masuk' => $draft->disposisi->arsip?->perihal,
                'tgl_surat_masuk' => $draft->disposisi->arsip?->tgl_surat,
                'pengirim_surat_masuk' => $draft->disposisi->arsip?->pengirim,
            ] : null,
            'arsip' => $draft->relationLoaded('arsip') && $draft->arsip ? [
                'id' => $draft->arsip->id,
                'no_surat' => $draft->arsip->no_surat,
                'kategori' => $draft->arsip->kategori,
                'document_hash' => $draft->arsip->document_hash,
                'qr_verification_token' => $qrToken,
                'verify_url' => $qrToken ? ($frontendBase . '/verify-doc/' . $qrToken) : null,
                'signed_at' => $draft->arsip->signed_at?->toIso8601String(),
                'signed_by_name' => $draft->arsip->signedBy?->getDisplayName(),
                'signed_by_role' => $draft->arsip->signedBy?->role,
                'is_locked' => (bool) $draft->arsip->is_locked,
            ] : null,
            'stepper' => $stepper,
            'agenda_rapat' => $draft->relationLoaded('agendaRapats')
                ? $draft->agendaRapats->map(fn (AgendaRapat $r) => [
                    'rapat_id' => $r->rapat_id,
                    'judul_rapat' => $r->judul_rapat,
                    'tanggal_rapat' => $r->tanggal_rapat?->toDateString(),
                    'waktu_mulai' => $r->waktu_mulai,
                    'status' => $r->status,
                    'notulensi_status' => $r->notulensi?->status,
                    'qr_verification_token' => $r->notulensi?->arsip?->qr_verification_token,
                ])->values()->all()
                : [],
            'permissions' => [
                'can_edit' => $canEdit,
                'can_ajukan' => $canAjukan,
                'can_paraf' => $canParaf,
                'can_revisi' => $canRevisi,
                'can_terbitkan' => $canTerbitkan,
                'can_batalkan' => $canBatalkan,
            ],
        ];

        if ($includeRiwayat && $draft->relationLoaded('riwayatParaf')) {
            $payload['riwayat_paraf'] = $draft->riwayatParaf->map(fn (RiwayatParafSurat $r) => [
                'id' => $r->id,
                'aksi' => $r->aksi,
                'status_lama' => $r->status_lama,
                'status_baru' => $r->status_baru,
                'versi_revisi' => $r->versi_revisi,
                'catatan' => $r->catatan,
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

    /**
     * Menyusun metadata 4-Step Paraf Stepper (Pembuat -> Kordiv -> Koorsek -> Ketua & Auto-QR).
     *
     * @return array<int, array<string, mixed>>
     */
    protected function buildStepperSummary(SuratKeluarDraft $draft): array
    {
        $riwayat = $draft->relationLoaded('riwayatParaf') ? $draft->riwayatParaf : collect();

        $lastKadiv = $riwayat->where('aksi', RiwayatParafSurat::AKSI_PARAF_KADIV)->last();
        $lastKoorsek = $riwayat->where('aksi', RiwayatParafSurat::AKSI_PARAF_KOORSEK)->last();
        $lastKetua = $riwayat->where('aksi', RiwayatParafSurat::AKSI_SETUJUI_TERBITKAN)->last();

        $status = $draft->status;

        $step1State = in_array($status, [SuratKeluarDraft::STATUS_DRAFT, SuratKeluarDraft::STATUS_PERLU_REVISI], true)
            ? ($status === SuratKeluarDraft::STATUS_PERLU_REVISI ? 'revision' : 'active')
            : ($status === SuratKeluarDraft::STATUS_DIBATALKAN ? 'cancelled' : 'completed');

        $step2State = match ($status) {
            SuratKeluarDraft::STATUS_MENUNGGU_PARAF_KADIV => 'active',
            SuratKeluarDraft::STATUS_MENUNGGU_PARAF_KOORSEK,
            SuratKeluarDraft::STATUS_MENUNGGU_PERSETUJUAN_KETUA,
            SuratKeluarDraft::STATUS_TERBIT_TERVERIFIKASI => $lastKadiv ? 'completed' : 'skipped',
            default => 'pending',
        };

        $step3State = match ($status) {
            SuratKeluarDraft::STATUS_MENUNGGU_PARAF_KOORSEK => 'active',
            SuratKeluarDraft::STATUS_MENUNGGU_PERSETUJUAN_KETUA,
            SuratKeluarDraft::STATUS_TERBIT_TERVERIFIKASI => $lastKoorsek ? 'completed' : 'skipped',
            default => 'pending',
        };

        $step4State = match ($status) {
            SuratKeluarDraft::STATUS_MENUNGGU_PERSETUJUAN_KETUA => 'active',
            SuratKeluarDraft::STATUS_TERBIT_TERVERIFIKASI => 'completed',
            default => 'pending',
        };

        return [
            [
                'step' => 1,
                'key' => 'PEMBUAT',
                'label' => 'Pembuat Draft',
                'state' => $step1State,
                'actor_name' => $draft->pembuat?->getDisplayName(),
                'actor_role' => $draft->pembuat?->role,
                'timestamp' => $draft->created_at?->toIso8601String(),
            ],
            [
                'step' => 2,
                'key' => 'KADIV',
                'label' => 'Paraf Kordiv',
                'state' => $step2State,
                'actor_name' => $lastKadiv?->actor?->getDisplayName() ?? ($step2State === 'active' ? $draft->currentReviewer?->getDisplayName() : null),
                'actor_role' => $lastKadiv?->actor?->role ?? ($step2State === 'active' ? $draft->currentReviewer?->role : 'Kepala Divisi / Kordiv'),
                'timestamp' => $lastKadiv?->created_at?->toIso8601String(),
            ],
            [
                'step' => 3,
                'key' => 'KOORSEK',
                'label' => 'Paraf Koorsek',
                'state' => $step3State,
                'actor_name' => $lastKoorsek?->actor?->getDisplayName() ?? ($step3State === 'active' ? $draft->currentReviewer?->getDisplayName() : null),
                'actor_role' => $lastKoorsek?->actor?->role ?? 'Koordinator Sekretariat',
                'timestamp' => $lastKoorsek?->created_at?->toIso8601String(),
            ],
            [
                'step' => 4,
                'key' => 'KETUA',
                'label' => 'Persetujuan Ketua & Auto-QR',
                'state' => $step4State,
                'actor_name' => $lastKetua?->actor?->getDisplayName() ?? ($step4State === 'active' ? $draft->currentReviewer?->getDisplayName() : null),
                'actor_role' => $lastKetua?->actor?->role ?? 'Ketua Bawaslu',
                'timestamp' => $lastKetua?->created_at?->toIso8601String() ?? $draft->published_at?->toIso8601String(),
            ],
        ];
    }
}
