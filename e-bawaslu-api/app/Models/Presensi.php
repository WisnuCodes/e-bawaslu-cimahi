<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Model Presensi (presensi_wfh)
 * Menyimpan data riwayat absensi masuk, pulang, izin/sakit, koordinat GPS, dan bukti swafoto pegawai.
 */
class Presensi extends Model
{
    // Nama tabel database yang merekam data presensi WFH, WFO, dan penugasan lapangan
    protected $table = 'presensi_wfh';

    // Primary key menggunakan format UUID string non-inkremental
    protected $primaryKey = 'presensi_id';
    public $incrementing = false;
    protected $keyType = 'string';
    public $timestamps = false; 

    // Kolom-kolom yang dapat diisi secara mass-assignment
    protected $fillable = [
        'presensi_id',
        'user_id',
        'timestamp_checkin',
        'selfie_masuk_url',
        'status_ci',
        'status_co',
        'tipe_kehadiran',
        'timestamp_checkout',
        'selfie_keluar_url',
        'gps_koordinat',
        'liveness_score',
        'keterangan_izin',
        'lampiran_izin'
    ];

    // Konversi tipe data otomatis saat diakses dari model
    protected $casts = [
        'timestamp_checkin' => 'datetime',
        'timestamp_checkout' => 'datetime'
    ];

    /**
     * Menghitung jarak antara dua koordinat GPS menggunakan formula Haversine
     * dan memeriksa apakah jarak tersebut masih berada di dalam batas radius yang diizinkan (geofencing).
     *
     * @param float $lat1 Latitude titik acuan
     * @param float $lon1 Longitude titik acuan
     * @param float $lat2 Latitude lokasi aktual pegawai
     * @param float $lon2 Longitude lokasi aktual pegawai
     * @param float $maxRadius Radius batas maksimal dalam meter (default 1000m)
     * @return bool True jika berada di dalam radius, False jika di luar radius
     */
    public static function isWithinGeofence(float $lat1, float $lon1, float $lat2, float $lon2, float $maxRadius = 1000): bool
    {
        $earthRadius = 6371000; // Radius rata-rata bumi dalam satuan meter

        $latDelta = deg2rad($lat2 - $lat1);
        $lonDelta = deg2rad($lon2 - $lon1);

        // Rumus trigonometri Haversine untuk menghitung kelengkungan permukaan bumi
        $a = sin($latDelta / 2) * sin($latDelta / 2) +
            cos(deg2rad($lat1)) * cos(deg2rad($lat2)) *
            sin($lonDelta / 2) * sin($lonDelta / 2);

        $c = 2 * atan2(sqrt($a), sqrt(1 - $a));
        $distance = $earthRadius * $c;

        // Validasi apakah jarak aktual pegawai berada di dalam batas toleransi radius
        return $distance <= $maxRadius;
    }
}
