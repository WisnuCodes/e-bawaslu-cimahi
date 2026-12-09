<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NotulensiRapat extends Model
{
    // Tabel E-Notulensi rapat dan status finalisasi verifikasi QR SHA-256
    protected $table = 'notulensi_rapat';

    protected $primaryKey = 'notulensi_id';
    public $incrementing = false;
    protected $keyType = 'string';

    // Siklus status E-Notulensi
    public const STATUS_DRAFT = 'DRAFT';
    public const STATUS_FINAL_TERVERIFIKASI = 'FINAL_TERVERIFIKASI';

    public const STATUS_LIST = [
        self::STATUS_DRAFT,
        self::STATUS_FINAL_TERVERIFIKASI,
    ];

    protected $fillable = [
        'notulensi_id',
        'rapat_id',
        'notulis_id',
        'ringkasan_pembahasan',
        'keputusan_rapat',
        'catatan_tambahan',
        'status',
        'arsip_id',
        'signed_file_path',
        'finalized_at',
        'finalized_by_id',
    ];

    protected $casts = [
        'finalized_at' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    // Relasi ke agenda rapat terkait
    public function rapat(): BelongsTo
    {
        return $this->belongsTo(AgendaRapat::class, 'rapat_id', 'rapat_id');
    }

    // Relasi ke akun notulis penyusun notulensi
    public function notulis(): BelongsTo
    {
        return $this->belongsTo(User::class, 'notulis_id', 'user_id');
    }

    // Relasi ke pejabat yang memfinalisasi & mengesahkan notulensi
    public function finalizedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'finalized_by_id', 'user_id');
    }

    // Relasi ke rekaman arsip resmi di tabel arsip_dokumen setelah finalisasi
    public function arsip(): BelongsTo
    {
        return $this->belongsTo(Arsip::class, 'arsip_id', 'id');
    }

    // Cek apakah notulensi telah difinalisasi & terkunci (immutable)
    public function isFinalized(): bool
    {
        return $this->status === self::STATUS_FINAL_TERVERIFIKASI;
    }
}
