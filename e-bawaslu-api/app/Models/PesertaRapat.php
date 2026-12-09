<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PesertaRapat extends Model
{
    // Tabel daftar peserta dan presensi kehadiran rapat
    protected $table = 'peserta_rapat';

    protected $primaryKey = 'id';
    public $incrementing = false;
    protected $keyType = 'string';

    // Peran peserta dalam rapat
    public const PERAN_PIMPINAN = 'PIMPINAN';
    public const PERAN_NOTULIS = 'NOTULIS';
    public const PERAN_PESERTA = 'PESERTA';
    public const PERAN_NARASUMBER = 'NARASUMBER';

    public const PERAN_LIST = [
        self::PERAN_PIMPINAN,
        self::PERAN_NOTULIS,
        self::PERAN_PESERTA,
        self::PERAN_NARASUMBER,
    ];

    // Status kehadiran peserta rapat
    public const STATUS_BELUM_KONFIRMASI = 'BELUM_KONFIRMASI';
    public const STATUS_HADIR = 'HADIR';
    public const STATUS_IZIN = 'IZIN';
    public const STATUS_TIDAK_HADIR = 'TIDAK_HADIR';

    public const STATUS_KEHADIRAN_LIST = [
        self::STATUS_BELUM_KONFIRMASI,
        self::STATUS_HADIR,
        self::STATUS_IZIN,
        self::STATUS_TIDAK_HADIR,
    ];

    protected $fillable = [
        'id',
        'rapat_id',
        'user_id',
        'nama_eksternal',
        'instansi_eksternal',
        'jabatan_peserta',
        'peran_rapat',
        'status_kehadiran',
        'waktu_hadir',
        'catatan_kehadiran',
    ];

    protected $casts = [
        'waktu_hadir' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    // Relasi ke agenda rapat induk
    public function rapat(): BelongsTo
    {
        return $this->belongsTo(AgendaRapat::class, 'rapat_id', 'rapat_id');
    }

    // Relasi ke akun pegawai internal Bawaslu (null jika peserta eksternal)
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'user_id');
    }

    // Mengambil nama tampilan peserta (internal maupun eksternal)
    public function getDisplayName(): string
    {
        if ($this->user_id && $this->relationLoaded('user') && $this->user) {
            return $this->user->getDisplayName();
        }

        return trim((string) ($this->nama_eksternal ?: 'Peserta Rapat'));
    }

    // Mengambil label instansi / divisi peserta
    public function getInstansiLabel(): string
    {
        if ($this->user_id && $this->relationLoaded('user') && $this->user) {
            return $this->user->divisi?->nama_divisi ?? 'Bawaslu Kota Cimahi';
        }

        return trim((string) ($this->instansi_eksternal ?: 'Eksternal'));
    }
}
