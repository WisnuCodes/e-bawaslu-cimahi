<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class KodeKlasifikasiSurat extends Model
{
    // Master kode klasifikasi Tata Naskah Dinas Bawaslu sesuai Perbawaslu No. 11 Tahun 2020
    protected $table = 'kode_klasifikasi_surat';

    protected $primaryKey = 'id';
    public $incrementing = false;
    protected $keyType = 'string';

    protected $fillable = [
        'id',
        'kode',
        'nama_klasifikasi',
        'deskripsi',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    // Relasi ke seluruh draft surat keluar yang menggunakan kode klasifikasi ini
    public function drafts(): HasMany
    {
        return $this->hasMany(SuratKeluarDraft::class, 'klasifikasi_id', 'id');
    }
}
