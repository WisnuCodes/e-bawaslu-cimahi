<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class NomorSuratCounter extends Model
{
    // Tabel counter sequence atomik per (tahun, jenis_naskah) untuk penomoran surat anti-duplikat
    protected $table = 'nomor_surat_counter';

    protected $primaryKey = 'id';
    public $incrementing = false;
    protected $keyType = 'string';

    protected $fillable = [
        'id',
        'tahun',
        'jenis_naskah',
        'last_number',
    ];

    protected $casts = [
        'tahun' => 'integer',
        'last_number' => 'integer',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];
}
