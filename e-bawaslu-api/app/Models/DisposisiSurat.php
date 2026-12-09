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

    // Klasifikasi status tenggat waktu disposisi untuk indikator UI dan scheduler pengingat
    public const DEADLINE_NONE = 'NONE';
    public const DEADLINE_ON_TRACK = 'ON_TRACK';
    public const DEADLINE_DUE_SOON = 'DUE_SOON';
    public const DEADLINE_OVERDUE = 'OVERDUE';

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
        'reminder_h1_sent_at',
        'reminder_overdue_sent_at',
    ];

    protected $casts = [
        'batas_waktu' => 'datetime',
        'read_at' => 'datetime',
        'completed_at' => 'datetime',
        'cancelled_at' => 'datetime',
        'reminder_h1_sent_at' => 'datetime',
        'reminder_overdue_sent_at' => 'datetime',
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

    // Relasi ke draft atau surat keluar balasan/tindak lanjut yang terhubung ke disposisi ini
    public function suratKeluarDrafts(): HasMany
    {
        return $this->hasMany(SuratKeluarDraft::class, 'disposisi_id', 'id')->orderBy('created_at', 'desc');
    }

    // Relasi ke agenda rapat yang dijadwalkan sebagai tindak lanjut dari disposisi ini (Opsi 4)
    public function agendaRapats(): HasMany
    {
        return $this->hasMany(AgendaRapat::class, 'disposisi_id', 'id')->orderBy('tanggal_rapat', 'desc');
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

    // Cek apakah disposisi aktif sedang mendekati tenggat waktu (default dalam 24 jam / H-1)
    public function isDueSoon(int $hoursThreshold = 24): bool
    {
        if (!$this->batas_waktu) {
            return false;
        }

        if (in_array($this->status, [self::STATUS_COMPLETED, self::STATUS_CANCELLED], true)) {
            return false;
        }

        if ($this->batas_waktu->isPast()) {
            return false;
        }

        $remainingSeconds = now()->diffInSeconds($this->batas_waktu, false);

        return $remainingSeconds > 0 && $remainingSeconds <= ($hoursThreshold * 3600);
    }

    // Mengembalikan status tenggat waktu terstruktur: OVERDUE | DUE_SOON | ON_TRACK | NONE
    public function getDeadlineStatus(int $hoursThreshold = 24): string
    {
        if (!$this->batas_waktu || in_array($this->status, [self::STATUS_COMPLETED, self::STATUS_CANCELLED], true)) {
            return self::DEADLINE_NONE;
        }

        if ($this->isOverdue()) {
            return self::DEADLINE_OVERDUE;
        }

        if ($this->isDueSoon($hoursThreshold)) {
            return self::DEADLINE_DUE_SOON;
        }

        return self::DEADLINE_ON_TRACK;
    }
}
