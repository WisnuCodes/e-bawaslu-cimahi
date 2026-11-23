<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Model Worklog (daily_worklog)
 * Menyimpan data laporan kinerja harian pegawai beserta bukti dokumen dan status persetujuan atasan.
 */
class Worklog extends Model
{
    // Nama tabel database untuk pencatatan laporan kerja harian
    protected $table = 'daily_worklog';

    // Primary key menggunakan format UUID string non-inkremental
    protected $primaryKey = 'worklog_id';
    public $incrementing = false;
    protected $keyType = 'string';
    public $timestamps = false; // Berdasarkan skema basis data, tabel hanya menyediakan kolom created_at

    // Kolom-kolom yang dapat diisi secara mass-assignment
    protected $fillable = [
        'worklog_id',
        'user_id',
        'approved_by',
        'tgl_kerja',
        'rincian_aktivitas',
        'attachment_url',
        'status_approval',
        'catatan_revisi',
        'created_at'
    ];

    // Konversi tipe data otomatis saat diakses dari model
    protected $casts = [
        'tgl_kerja' => 'date:Y-m-d',
        'created_at' => 'datetime'
    ];
}
