<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SuratKeluarDraft extends Model
{
    // Tabel E-Drafting Naskah Dinas & Alur Paraf Berjenjang Surat Keluar
    protected $table = 'surat_keluar_draft';

    protected $primaryKey = 'draft_id';
    public $incrementing = false;
    protected $keyType = 'string';

    // Jenis naskah dinas keluar yang didukung sesuai Perbawaslu No. 11/2020
    public const JENIS_SURAT_BALASAN = 'SURAT_BALASAN';
    public const JENIS_SURAT_TUGAS = 'SURAT_TUGAS';
    public const JENIS_SURAT_UNDANGAN = 'SURAT_UNDANGAN';
    public const JENIS_NOTA_DINAS = 'NOTA_DINAS';

    public const JENIS_LIST = [
        self::JENIS_SURAT_BALASAN,
        self::JENIS_SURAT_TUGAS,
        self::JENIS_SURAT_UNDANGAN,
        self::JENIS_NOTA_DINAS,
    ];

    // Klasifikasi sifat surat keluar
    public const SIFAT_BIASA = 'BIASA';
    public const SIFAT_PENTING = 'PENTING';
    public const SIFAT_SEGERA = 'SEGERA';
    public const SIFAT_RAHASIA = 'RAHASIA';

    public const SIFAT_LIST = [
        self::SIFAT_BIASA,
        self::SIFAT_PENTING,
        self::SIFAT_SEGERA,
        self::SIFAT_RAHASIA,
    ];

    // State machine ketat alur paraf berjenjang bottom-up
    public const STATUS_DRAFT = 'DRAFT';
    public const STATUS_MENUNGGU_PARAF_KADIV = 'MENUNGGU_PARAF_KADIV';
    public const STATUS_MENUNGGU_PARAF_KOORSEK = 'MENUNGGU_PARAF_KOORSEK';
    public const STATUS_MENUNGGU_PERSETUJUAN_KETUA = 'MENUNGGU_PERSETUJUAN_KETUA';
    public const STATUS_PERLU_REVISI = 'PERLU_REVISI';
    public const STATUS_TERBIT_TERVERIFIKASI = 'TERBIT_TERVERIFIKASI';
    public const STATUS_DIBATALKAN = 'DIBATALKAN';

    public const STATUS_LIST = [
        self::STATUS_DRAFT,
        self::STATUS_MENUNGGU_PARAF_KADIV,
        self::STATUS_MENUNGGU_PARAF_KOORSEK,
        self::STATUS_MENUNGGU_PERSETUJUAN_KETUA,
        self::STATUS_PERLU_REVISI,
        self::STATUS_TERBIT_TERVERIFIKASI,
        self::STATUS_DIBATALKAN,
    ];

    protected $fillable = [
        'draft_id',
        'disposisi_id',
        'klasifikasi_id',
        'divisi_id',
        'pembuat_id',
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
        'status',
        'versi_revisi',
        'current_reviewer_id',
        'nomor_surat_resmi',
        'arsip_id',
        'signed_file_path',
        'catatan_revisi_terakhir',
        'published_at',
    ];

    protected $casts = [
        'tanggal_surat' => 'date:Y-m-d',
        'meta_surat' => 'array',
        'versi_revisi' => 'integer',
        'published_at' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    // Relasi ke tiket Disposisi jika draft dibuat sebagai surat balasan / tindak lanjut
    public function disposisi(): BelongsTo
    {
        return $this->belongsTo(DisposisiSurat::class, 'disposisi_id', 'id');
    }

    // Relasi ke master Kode Klasifikasi Perbawaslu 11/2020
    public function klasifikasi(): BelongsTo
    {
        return $this->belongsTo(KodeKlasifikasiSurat::class, 'klasifikasi_id', 'id');
    }

    // Relasi ke divisi asal pembuat surat
    public function divisi(): BelongsTo
    {
        return $this->belongsTo(Divisi::class, 'divisi_id', 'divisi_id');
    }

    // Relasi ke akun pegawai/pejabat pembuat draft
    public function pembuat(): BelongsTo
    {
        return $this->belongsTo(User::class, 'pembuat_id', 'user_id');
    }

    // Relasi ke reviewer yang sedang memegang antrean paraf/persetujuan saat ini
    public function currentReviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'current_reviewer_id', 'user_id');
    }

    // Relasi ke rekaman arsip resmi di tabel arsip_dokumen setelah surat terbit
    public function arsip(): BelongsTo
    {
        return $this->belongsTo(Arsip::class, 'arsip_id', 'id');
    }

    // Relasi ke riwayat paraf berjenjang (append-only immutable) secara kronologis
    public function riwayatParaf(): HasMany
    {
        return $this->hasMany(RiwayatParafSurat::class, 'draft_id', 'draft_id')->orderBy('created_at', 'asc');
    }

    // Relasi ke agenda rapat hasil konversi 1-klik dari Surat Undangan (Opsi 4)
    public function agendaRapats(): HasMany
    {
        return $this->hasMany(AgendaRapat::class, 'surat_undangan_id', 'draft_id')->orderBy('tanggal_rapat', 'desc');
    }

    // Cek apakah draft bersifat rahasia (memerlukan proteksi akses anti-IDOR ketat)
    public function isRahasia(): bool
    {
        return strtoupper((string) $this->sifat) === self::SIFAT_RAHASIA;
    }

    // Cek apakah draft masih dapat diedit oleh pembuatnya
    public function isEditable(): bool
    {
        return in_array($this->status, [self::STATUS_DRAFT, self::STATUS_PERLU_REVISI], true);
    }

    // Cek apakah surat sudah terbit resmi dan terverifikasi QR-Code SHA-256
    public function isPublished(): bool
    {
        return $this->status === self::STATUS_TERBIT_TERVERIFIKASI;
    }

    // Pemetaan jenis_naskah ke kategori standar pada tabel arsip_dokumen
    public function getKategoriArsip(): string
    {
        return $this->jenis_naskah === self::JENIS_NOTA_DINAS ? 'Nota Dinas' : 'Surat Keluar';
    }

    // Pemetaan sifat draft ke label klasifikasi standar E-Arsip
    public function getKlasifikasiArsipLabel(): string
    {
        return match (strtoupper((string) $this->sifat)) {
            self::SIFAT_RAHASIA => 'Rahasia',
            self::SIFAT_PENTING, self::SIFAT_SEGERA => 'Penting',
            default => 'Biasa',
        };
    }

    // Label manusiawi untuk jenis naskah dinas
    public function getJenisNaskahLabel(): string
    {
        return match ($this->jenis_naskah) {
            self::JENIS_SURAT_BALASAN => 'Surat Balasan / Dinas',
            self::JENIS_SURAT_TUGAS => 'Surat Tugas',
            self::JENIS_SURAT_UNDANGAN => 'Surat Undangan',
            self::JENIS_NOTA_DINAS => 'Nota Dinas',
            default => (string) $this->jenis_naskah,
        };
    }
}
