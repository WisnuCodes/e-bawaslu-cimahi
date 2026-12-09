<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class AgendaRapat extends Model
{
    // Tabel Agenda Rapat Bawaslu Kota Cimahi (Modul Opsi 4)
    protected $table = 'agenda_rapat';

    protected $primaryKey = 'rapat_id';
    public $incrementing = false;
    protected $keyType = 'string';

    // Kategori rapat dinas yang didukung
    public const KATEGORI_PLENO = 'PLENO';
    public const KATEGORI_KOORDINASI_INTERNAL = 'KOORDINASI_INTERNAL';
    public const KATEGORI_GAKKUMDU = 'GAKKUMDU';
    public const KATEGORI_EKSTERNAL = 'EKSTERNAL';
    public const KATEGORI_LAINNYA = 'LAINNYA';

    public const KATEGORI_LIST = [
        self::KATEGORI_PLENO,
        self::KATEGORI_KOORDINASI_INTERNAL,
        self::KATEGORI_GAKKUMDU,
        self::KATEGORI_EKSTERNAL,
        self::KATEGORI_LAINNYA,
    ];

    // Klasifikasi sifat kerahasiaan rapat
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

    // Siklus hidup status agenda rapat
    public const STATUS_TERJADWAL = 'TERJADWAL';
    public const STATUS_BERLANGSUNG = 'BERLANGSUNG';
    public const STATUS_SELESAI = 'SELESAI';
    public const STATUS_DIBATALKAN = 'DIBATALKAN';

    public const STATUS_LIST = [
        self::STATUS_TERJADWAL,
        self::STATUS_BERLANGSUNG,
        self::STATUS_SELESAI,
        self::STATUS_DIBATALKAN,
    ];

    protected $fillable = [
        'rapat_id',
        'disposisi_id',
        'surat_undangan_id',
        'divisi_id',
        'pembuat_id',
        'pimpinan_rapat_id',
        'notulis_id',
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
        'status',
        'reminder_h1_sent_at',
        'catatan_pembatalan',
    ];

    protected $casts = [
        'tanggal_rapat' => 'date:Y-m-d',
        'reminder_h1_sent_at' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    // Relasi ke tiket Disposisi Surat Masuk apabila rapat dijadwalkan dari disposisi
    public function disposisi(): BelongsTo
    {
        return $this->belongsTo(DisposisiSurat::class, 'disposisi_id', 'id');
    }

    // Relasi ke Surat Undangan Opsi 1 apabila rapat dikonversi 1-klik dari surat keluar
    public function suratUndangan(): BelongsTo
    {
        return $this->belongsTo(SuratKeluarDraft::class, 'surat_undangan_id', 'draft_id');
    }

    // Relasi ke divisi penyelenggara rapat
    public function divisi(): BelongsTo
    {
        return $this->belongsTo(Divisi::class, 'divisi_id', 'divisi_id');
    }

    // Relasi ke pengguna pembuat agenda rapat
    public function pembuat(): BelongsTo
    {
        return $this->belongsTo(User::class, 'pembuat_id', 'user_id');
    }

    // Relasi ke pimpinan rapat (opsional)
    public function pimpinanRapat(): BelongsTo
    {
        return $this->belongsTo(User::class, 'pimpinan_rapat_id', 'user_id');
    }

    // Relasi ke notulis rapat (opsional)
    public function notulis(): BelongsTo
    {
        return $this->belongsTo(User::class, 'notulis_id', 'user_id');
    }

    // Relasi ke daftar peserta internal & eksternal rapat
    public function peserta(): HasMany
    {
        return $this->hasMany(PesertaRapat::class, 'rapat_id', 'rapat_id')->orderBy('created_at', 'asc');
    }

    // Relasi 1:1 ke dokumen E-Notulensi rapat
    public function notulensi(): HasOne
    {
        return $this->hasOne(NotulensiRapat::class, 'rapat_id', 'rapat_id');
    }

    // Relasi ke daftar tindak lanjut (Action Item Tracker) rapat
    public function actionItems(): HasMany
    {
        return $this->hasMany(RapatActionItem::class, 'rapat_id', 'rapat_id')->orderBy('created_at', 'asc');
    }

    // Cek apakah agenda rapat bersifat RAHASIA (memerlukan pembatasan akses ketat anti-IDOR)
    public function isRahasia(): bool
    {
        return strtoupper((string) $this->sifat) === self::SIFAT_RAHASIA;
    }

    // Pemetaan sifat rapat ke label klasifikasi standar E-Arsip
    public function getKlasifikasiArsipLabel(): string
    {
        return match (strtoupper((string) $this->sifat)) {
            self::SIFAT_RAHASIA => 'Rahasia',
            self::SIFAT_PENTING, self::SIFAT_SEGERA => 'Penting',
            default => 'Biasa',
        };
    }

    // Label ramah baca untuk kategori rapat
    public function getKategoriLabel(): string
    {
        return match ($this->kategori_rapat) {
            self::KATEGORI_PLENO => 'Rapat Pleno',
            self::KATEGORI_KOORDINASI_INTERNAL => 'Koordinasi Internal',
            self::KATEGORI_GAKKUMDU => 'Sentra Gakkumdu',
            self::KATEGORI_EKSTERNAL => 'Rapat Eksternal',
            default => 'Lainnya',
        };
    }
}
