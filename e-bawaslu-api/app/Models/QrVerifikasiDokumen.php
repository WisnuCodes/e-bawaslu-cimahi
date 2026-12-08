<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QrVerifikasiDokumen extends Model
{
    // Tabel registri verifikasi QR-Code kriptografis (SHA-256) untuk surat keluar dan lembar disposisi
    protected $table = 'qr_verifikasi_dokumen';

    protected $primaryKey = 'id';
    public $incrementing = false;
    protected $keyType = 'string';

    protected $fillable = [
        'id',
        'arsip_id',
        'jenis_dokumen',
        'qr_verification_token',
        'document_hash',
        'signed_file_path',
        'signed_by_id',
        'signed_at',
        'verified_count',
        'last_verified_at',
        'is_active',
        'metadata',
    ];

    protected $casts = [
        'signed_at' => 'datetime',
        'last_verified_at' => 'datetime',
        'is_active' => 'boolean',
        'verified_count' => 'integer',
        'metadata' => 'array',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    // Relasi ke dokumen pada tabel arsip_dokumen
    public function arsip(): BelongsTo
    {
        return $this->belongsTo(Arsip::class, 'arsip_id', 'id');
    }

    // Relasi ke pejabat yang melakukan pengesahan elektronik
    public function penandatangan(): BelongsTo
    {
        return $this->belongsTo(User::class, 'signed_by_id', 'user_id');
    }
}
