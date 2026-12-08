<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DisposisiSurat extends Model
{
    // Nama tabel penyimpanan instruksi disposisi persuratan berjenjang
    protected $table = 'disposisi_surat';

    protected $primaryKey = 'id';
    public $incrementing = false;
    protected $keyType = 'string';

    // Daftar klasifikasi sifat urgensi disposisi sesuai tata naskah dinas Bawaslu
    public const SIFAT_BIASA = 'BIASA';
    public const SIFAT_PENTING = 'PENTING';
    public const SIFAT_SEGERA = 'SEGERA';
    public const SIFAT_SANGAT_SEGERA = 'SANGAT_SEGERA';
    public const SIFAT_RAHASIA = 'RAHASIA';

    public const SIFAT_LIST = [
        self::SIFAT_BIASA,
        self::SIFAT_PENTING,
        self::SIFAT_SEGERA,
        self::SIFAT_SANGAT_SEGERA,
        self::SIFAT_RAHASIA,
    ];

    // Daftar status siklus hidup disposisi
    public const STATUS_PENDING = 'PENDING';
    public const STATUS_READ = 'READ';
    public const STATUS_IN_PROGRESS = 'IN_PROGRESS';
    public const STATUS_COMPLETED = 'COMPLETED';
    public const STATUS_CANCELLED = 'CANCELLED';

    public const STATUS_LIST = [
        self::STATUS_PENDING,
        self::STATUS_READ,
        self::STATUS_IN_PROGRESS,
        self::STATUS_COMPLETED,
        self::STATUS_CANCELLED,
    ];

    protected $fillable = [
        'id',
        'arsip_id',
        'parent_id',
        'pengirim_id',
        'penerima_id',
        'instruksi',
        'catatan_pimpinan',
        'sifat',
        'status',
        'batas_waktu',
        'laporan_tindak_lanjut',
        'file_bukti_url',
        'read_at',
        'completed_at',
        'cancelled_at',
        'alasan_batal',
    ];

    protected $casts = [
        'batas_waktu' => 'datetime',
        'read_at' => 'datetime',
        'completed_at' => 'datetime',
        'cancelled_at' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    // Relasi ke dokumen Surat Masuk pada tabel arsip_dokumen
    public function arsip(): BelongsTo
    {
        return $this->belongsTo(Arsip::class, 'arsip_id', 'id');
    }

    // Relasi ke disposisi induk (jika merupakan sub-disposisi berjenjang)
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id', 'id');
    }

    // Relasi ke sub-disposisi turunan yang diteruskan ke jenjang di bawahnya
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id', 'id')->orderBy('created_at', 'asc');
    }

    // Relasi ke pejabat pengirim disposisi
    public function pengirim(): BelongsTo
    {
        return $this->belongsTo(User::class, 'pengirim_id', 'user_id');
    }

    // Relasi ke pegawai/pejabat penerima disposisi
    public function penerima(): BelongsTo
    {
        return $this->belongsTo(User::class, 'penerima_id', 'user_id');
    }

    // Relasi ke riwayat jejak audit (append-only) milik disposisi ini
    public function riwayat(): HasMany
    {
        return $this->hasMany(RiwayatDisposisi::class, 'disposisi_id', 'id')->orderBy('created_at', 'asc');
    }

    // Cek apakah disposisi bersifat rahasia (pembatasan akses ketat)
    public function isRahasia(): bool
    {
        return strtoupper((string) $this->sifat) === self::SIFAT_RAHASIA;
    }

    // Cek apakah tenggat waktu disposisi sudah terlewati dan belum selesai/dibatalkan
    public function isOverdue(): bool
    {
        if (!$this->batas_waktu) {
            return false;
        }

        if (in_array($this->status, [self::STATUS_COMPLETED, self::STATUS_CANCELLED], true)) {
            return false;
        }

        return $this->batas_waktu->isPast();
    }
}
