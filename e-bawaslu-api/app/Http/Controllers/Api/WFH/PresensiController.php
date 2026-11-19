<?php

namespace App\Http\Controllers\Api\WFH;

use App\Http\Controllers\Controller;
use App\Models\Presensi;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use App\Services\HolidayService;

class PresensiController extends Controller
{
    // Service untuk mengelola penentuan hari kerja, WFH, dan hari libur nasional
    protected HolidayService $holidayService;

    public function __construct(HolidayService $holidayService)
    {
        $this->holidayService = $holidayService;
    }

    // Mengambil status jadwal dan informasi hari libur untuk hari ini
    public function statusHariIni(Request $request)
    {
        $now = Carbon::now();
        // Cek tipe jadwal hari ini (WFO, WFH, atau Libur)
        $tipe = $this->holidayService->getJadwalType($now);
        // Ambil nama/keterangan hari libur jika tanggal merah
        $keterangan = $this->holidayService->getHolidayInfo($now);

        return response()->json([
            'tipe_kehadiran' => $tipe,
            'is_holiday' => $tipe === 'Libur',
            'keterangan_libur' => $keterangan
        ]);
    }

    // Menghitung jarak antara dua titik koordinat GPS menggunakan formula Haversine (hasil dalam meter)
    private function calculateDistanceInMeters(float|string $lat1, float|string $lon1, float|string $lat2, float|string $lon2): float
    {
        $earthRadius = 6371000; // Radius rata-rata bumi dalam satuan meter

        // Konversi derajat koordinat ke radian
        $lat1 = deg2rad((float)$lat1);
        $lon1 = deg2rad((float)$lon1);
        $lat2 = deg2rad((float)$lat2);
        $lon2 = deg2rad((float)$lon2);

        // Selisih latitude dan longitude
        $latDelta = $lat2 - $lat1;
        $lonDelta = $lon2 - $lon1;

        // Rumus Haversine untuk menghitung kelengkungan permukaan bumi
        $angle = 2 * asin(sqrt(pow(sin($latDelta / 2), 2) +
            cos($lat1) * cos($lat2) * pow(sin($lonDelta / 2), 2)));

        return round($angle * $earthRadius);
    }

    // Menghitung jarak dan mengonversinya ke satuan kilometer
    private function calculateDistance(float|string $lat1, float|string $lon1, float|string $lat2, float|string $lon2): float
    {
        return $this->calculateDistanceInMeters($lat1, $lon1, $lat2, $lon2) / 1000;
    }

    // Menampilkan riwayat presensi berdasarkan hak akses peran (role) dan filter tanggal
    public function index(Request $request)
    {
        $user = $request->user();
        // Join dengan tabel users untuk mengambil informasi nama pegawai dan role
        $query = Presensi::query()
            ->join('users', 'presensi_wfh.user_id', '=', 'users.user_id')
            ->select('presensi_wfh.*', 'users.username as nama_pegawai', 'users.role as role')
            ->orderBy('timestamp_checkin', 'desc');

        // Pengecekan apakah user memiliki hak akses melihat presensi semua pegawai
        $role = strtolower($user->role);
        $isAdmin = str_contains($role, 'admin') || str_contains($role, 'superadmin');
        $isKetua = str_contains($role, 'ketua');
        $isSekretaris = str_contains($role, 'sekretaris') || str_contains($role, 'koordinator sekretariat');
        $isSDMO = str_contains($role, 'sdmo');

        $canManageOther = $isAdmin || $isKetua || $isSekretaris || $isSDMO;

        // Jika bukan pimpinan/admin/SDMO, hanya tampilkan catatan presensi miliknya sendiri
        if (!$canManageOther) {
            $query->where('presensi_wfh.user_id', $user->user_id);
        }

        // Filter berdasarkan rentang tanggal check-in jika dikirimkan oleh request
        if ($request->filled('start_date') && $request->filled('end_date')) {
            $startDate = Carbon::parse($request->start_date)->startOfDay();
            $endDate = Carbon::parse($request->end_date)->endOfDay();
            $query->whereBetween('timestamp_checkin', [$startDate, $endDate]);
        } elseif ($request->filled('start_date')) {
            $startDate = Carbon::parse($request->start_date)->startOfDay();
            $query->where('timestamp_checkin', '>=', $startDate);
        } elseif ($request->filled('end_date')) {
            $endDate = Carbon::parse($request->end_date)->endOfDay();
            $query->where('timestamp_checkin', '<=', $endDate);
        }

        return response()->json([
            'success' => true,
            'data' => $query->get(),
            // Kembalikan juga data presensi user yang bersangkutan untuk hari ini (digunakan di dashboard)
            'today' => Presensi::where('user_id', $user->user_id)
                ->whereDate('timestamp_checkin', Carbon::today())->first()
        ], 200);
    }

    // Memperbarui status catatan presensi (status check-in / status check-out)
    public function update(Request $request, string|int $id)
    {
        $presensi = Presensi::findOrFail($id);

        $user = $request->user();
        $role = strtolower($user->role);
        $isAdmin = str_contains($role, 'admin') || str_contains($role, 'superadmin') || str_contains($role, 'ketua');

        // Otorisasi: hanya pemilik presensi atau Admin/Ketua yang diizinkan mengubah
        if ($presensi->user_id !== $user->user_id && !$isAdmin) {
            return response()->json(['success' => false, 'message' => 'Unauthorized. Hanya Admin/Ketua yang dapat mengedit presensi user lain.'], 403);
        }

        $request->validate([
            'status_ci' => 'sometimes|string',
            'status_co' => 'sometimes|string'
        ]);

        // Perbarui status check-in atau check-out jika ada dalam input request
        if ($request->has('status_ci')) {
            $presensi->status_ci = $request->status_ci;
        }
        if ($request->has('status_co')) {
            $presensi->status_co = $request->status_co;
        }

        $presensi->save();

        return response()->json([
            'success' => true,
            'message' => 'Presensi berhasil diperbarui',
            'data' => $presensi
        ], 200);
    }

    // Menghapus data presensi dengan pengecekan hak akses pimpinan/admin
    public function destroy(Request $request, string|int $id)
    {
        $presensi = Presensi::findOrFail($id);

        $user = $request->user();
        $role = strtolower($user->role);
        $isAdmin = str_contains($role, 'admin');
        $isPimpinan = str_contains($role, 'ketua') || str_contains($role, 'pimpinan') || str_contains($role, 'koordinator sekretariat');
        $isKadiv = str_contains($role, 'kordiv') || str_contains($role, 'kepala divisi') || str_contains($role, 'kasubag') || str_contains($role, 'kabag');
        $canManageOther = $isAdmin || $isPimpinan || $isKadiv;

        // Cegah pengguna biasa menghapus catatan presensi milik orang lain
        if ($presensi->user_id !== $user->user_id && !$canManageOther) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }
        $presensi->delete();

        return response()->json([
            'success' => true,
            'message' => 'Presensi berhasil dihapus'
        ], 200);
    }

    // Menangani pencatatan absensi masuk (Check-in)
    public function checkIn(Request $request)
    {
        // Validasi input selfie, format koordinat GPS, dan nilai deteksi wajah asli (liveness)
        $request->validate([
            'selfie_image' => 'required|file|mimes:jpeg,png,jpg',
            'gps_koordinat' => ['required', new \App\Rules\Coordinates],
            'liveness_score' => 'required|numeric'
        ]);

        // Anti-spoofing: jika skor liveness di bawah 0.8, sistem menolak karena terindikasi foto cetak / layar
        if ($request->liveness_score < 0.8) {
            return response()->json([
                'success' => false,
                'message' => 'Presensi ditolak. Sistem mendeteksi kemungkinan foto cetak atau layar perangkat (Spoofing).'
            ], 403);
        }

        $user = $request->user();
        $userId = $user->user_id;
        $now = Carbon::now();
        $todayDate = $now->format('Y-m-d');

        // Periksa apakah hari ini dijadwalkan WFH, WFO, atau hari Libur
        $tipeJadwal = $this->holidayService->getJadwalType($now);
        $isWfhDay = ($tipeJadwal === 'WFH');

        // Jika hari libur namun pegawai tetap check-in, tandai sebagai Lembur Libur
        $tipeKehadiran = $tipeJadwal;
        if ($tipeJadwal === 'Libur') {
            $tipeKehadiran = 'Lembur Libur';
        }

        // Cegah presensi ganda: tolak jika sudah ada presensi atau pengajuan izin pada hari yang sama
        if (Presensi::where('user_id', $userId)->whereDate('timestamp_checkin', $todayDate)->exists()) {
            return response()->json(['message' => 'Anda sudah memiliki catatan presensi atau izin hari ini.'], 422);
        }

        // Validasi lokasi dan radius Geofencing
        $current = array_map('trim', explode(',', $request->gps_koordinat));
        $role = strtolower($user->role);
        $isFieldSupervisor = str_contains($role, 'pkd') || str_contains($role, 'panwascam') || str_contains($role, 'pengawas tps') || str_contains($role, 'ptps');

        // 1. Validasi khusus Pengawas Lapangan (PKD, Panwascam, PTPS): radius maksimal 1.000 meter dari titik tugasnya
        if ($isFieldSupervisor) {
            if (!$user->koordinat_acuan) {
                return response()->json(['message' => 'Koordinat acuan belum disetting.', 'errors' => ['gps_koordinat' => ['Koordinat acuan tidak ditemukan.']]], 422);
            }
            $acuan = array_map('trim', explode(',', $user->koordinat_acuan));
            if (count($acuan) == 2 && count($current) == 2) {
                $distanceMeters = $this->calculateDistanceInMeters($acuan[0], $acuan[1], $current[0], $current[1]);
                if ($distanceMeters > 1000) { // Toleransi maksimal 1.000 meter untuk penugasan lapangan
                    return response()->json([
                        'success' => false,
                        'message' => "Presensi ditolak. Anda berada di luar radius penugasan lapangan (maksimal 1.000 meter). Jarak terdeteksi: {$distanceMeters} meter."
                    ], 403);
                }
            }
        // 2. Validasi staf saat WFO: radius maksimal 100 meter dari Kantor Bawaslu Kota Cimahi
        // Catatan: Jika jadwal WFH, pembatasan 100 meter kantor dilewati karena pegawai bekerja dari rumah
        } elseif (!$isWfhDay) {
            // Titik koordinat pusat Kantor Bawaslu Kota Cimahi
            $acuan = [-6.871635322140859, 107.54447933887951];

            if (count($current) == 2) {
                $distanceMeters = $this->calculateDistanceInMeters($acuan[0], $acuan[1], $current[0], $current[1]);
                if ($distanceMeters > 100) { // Batas radius maksimal 100 meter dari kantor saat WFO
                    return response()->json([
                        'success' => false,
                        'message' => "Presensi WFO ditolak. Anda berada di luar radius Kantor Bawaslu (maksimal 100 meter dari titik pusat). Lokasi Anda terdeteksi berjarak {$distanceMeters} meter dari Kantor Bawaslu."
                    ], 403);
                }
            }
        }

        // Simpan berkas foto selfie ke direktori storage public/presensi
        $path = $request->file('selfie_image')->store('presensi', 'public');

        // Cek ketepatan waktu: batas waktu presensi tepat waktu adalah pukul 08:30 WIB
        $status_ci = 'Hadir';
        $jamBatas = Carbon::parse($now->format('Y-m-d') . ' 08:30:00');
        if ($now->greaterThan($jamBatas)) {
            $status_ci = 'Terlambat';
        }

        // Buat rekaman data presensi baru ke database
        $presensi = Presensi::create([
            'presensi_id' => (string) Str::uuid(),
            'user_id' => $userId,
            'timestamp_checkin' => $now,
            'selfie_masuk_url' => $path,
            'status_ci' => $status_ci,
            'tipe_kehadiran' => $tipeKehadiran,
            'gps_koordinat' => $request->gps_koordinat,
            'liveness_score' => $request->liveness_score
        ]);

        // Catat aktivitas ke log sistem
        Log::info("NOTIFIKASI: Foto presensi check-in berhasil diunggah oleh user: " . $user->username);

        return response()->json([
            'success' => true,
            'message' => 'Check-in berhasil tercatat.',
            'data' => $presensi
        ], 201);
    }

    // Menangani pengajuan izin atau sakit disertai unggahan dokumen bukti (surat dokter / keterangan)
    public function submitIzin(Request $request)
    {
        // Validasi input izin dan berkas dokumen lampiran (PDF atau gambar maksimal 2MB)
        $validated = $request->validate([
            'jenis_izin' => 'required|in:Sakit,Izin',
            'keterangan_izin' => 'required|string|max:2000',
            'file_lampiran' => 'required|file|mimes:pdf,jpeg,png,jpg|max:2048',
        ]);

        $path = null;
        try {
            // Gunakan transaksi database untuk menjaga integritas data jika terjadi error
            $presensi = DB::transaction(function () use ($request, $validated, &$path) {
                $user = $request->user();
                // Kunci baris user (lockForUpdate) untuk mencegah pengajuan ganda secara simultan (race condition)
                DB::table('users')->where('user_id', $user->user_id)->lockForUpdate()->first();
                $now = Carbon::now();
                // Cek apakah user sudah memiliki data kehadiran atau izin di hari yang sama
                if (Presensi::where('user_id', $user->user_id)->whereDate('timestamp_checkin', $now->toDateString())->exists()) {
                    throw ValidationException::withMessages([
                        'jenis_izin' => 'Anda sudah memiliki catatan presensi atau izin hari ini.',
                    ]);
                }

                // Simpan berkas lampiran ke direktori public/izin
                $path = $request->file('file_lampiran')->store('izin', 'public');
                if (!$path) {
                    throw new \RuntimeException('Lampiran izin gagal disimpan.');
                }
                // Simpan catatan izin ke tabel presensi
                return Presensi::create([
                    'presensi_id' => (string) Str::uuid(),
                    'user_id' => $user->user_id,
                    'timestamp_checkin' => $now,
                    'lampiran_izin' => $path,
                    'status_ci' => $validated['jenis_izin'],
                    'status_co' => $validated['jenis_izin'],
                    'tipe_kehadiran' => $validated['jenis_izin'],
                    'keterangan_izin' => trim($validated['keterangan_izin']),
                ]);
            });
        } catch (\Throwable $exception) {
            // Hapus file dari storage jika proses database gagal (rollback file)
            if ($path) Storage::disk('public')->delete($path);
            throw $exception;
        }

        return response()->json([
            'success' => true,
            'message' => "Pengajuan {$validated['jenis_izin']} berhasil dicatat untuk hari ini.",
            'data' => $presensi,
        ], 201);
    }

    // Menangani pencatatan absensi pulang (Check-out)
    public function checkOut(Request $request)
    {
        // Validasi input presensi_id, foto selfie pulang, koordinat GPS, dan skor liveness
        $request->validate([
            'presensi_id' => 'required|uuid',
            'selfie_image' => 'required|file|mimes:jpeg,png,jpg',
            'gps_koordinat' => ['required', new \App\Rules\Coordinates],
            'liveness_score' => 'required|numeric'
        ]);

        // Pencegahan spoofing foto keluar
        if ($request->liveness_score < 0.8) {
            return response()->json([
                'success' => false,
                'message' => 'Check-out ditolak. Liveness detection gagal.'
            ], 403);
        }

        $presensi = Presensi::findOrFail($request->presensi_id);

        $user = $request->user();

        // Otorisasi: hanya pemilik presensi yang dapat melakukan check-out
        if ($presensi->user_id !== $user->user_id) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }

        // Pegawai yang izin, sakit, atau cuti tidak perlu melakukan check-out
        if (in_array($presensi->status_ci, ['Sakit', 'Izin', 'Cuti'])) {
            return response()->json(['message' => 'Catatan sakit/izin tidak memerlukan check-out.'], 422);
        }

        $now = Carbon::now();
        $todayDate = $now->format('Y-m-d');

        // Cek tipe jadwal hari ini untuk menentukan aturan radius lokasi
        $tipeJadwal = $this->holidayService->getJadwalType($now);
        $isWfhDay = ($tipeJadwal === 'WFH' || $presensi->tipe_kehadiran === 'WFH');

        // Validasi koordinat GPS dan batasan radius Geofencing
        $current = array_map('trim', explode(',', $request->gps_koordinat));
        $role = strtolower($user->role);
        $isFieldSupervisor = str_contains($role, 'pkd') || str_contains($role, 'panwascam') || str_contains($role, 'pengawas tps') || str_contains($role, 'ptps');

        // 1. Geofence Pengawas Lapangan: radius maksimal 1.000 meter dari koordinat acuan penugasan
        if ($isFieldSupervisor) {
            if (!$user->koordinat_acuan) {
                return response()->json(['message' => 'Koordinat acuan belum disetting.', 'errors' => ['gps_koordinat' => ['Koordinat acuan tidak ditemukan.']]], 422);
            }
            $acuan = array_map('trim', explode(',', $user->koordinat_acuan));
            if (count($acuan) == 2 && count($current) == 2) {
                $distanceMeters = $this->calculateDistanceInMeters($acuan[0], $acuan[1], $current[0], $current[1]);
                if ($distanceMeters > 1000) { // Radius maksimal 1.000 meter
                    return response()->json([
                        'success' => false,
                        'message' => "Check-out ditolak. Anda berada di luar radius penugasan lapangan (maksimal 1.000 meter). Jarak terdeteksi: {$distanceMeters} meter."
                    ], 403);
                }
            }
        // 2. Geofence staf saat WFO: radius maksimal 100 meter dari Kantor Bawaslu Kota Cimahi
        } elseif (!$isWfhDay) {
            $acuan = [-6.871635322140859, 107.54447933887951];

            if (count($current) == 2) {
                $distanceMeters = $this->calculateDistanceInMeters($acuan[0], $acuan[1], $current[0], $current[1]);
                if ($distanceMeters > 100) { // Radius maksimal 100 meter dari kantor
                    return response()->json([
                        'success' => false,
                        'message' => "Check-out WFO ditolak. Anda berada di luar radius Kantor Bawaslu (maksimal 100 meter dari titik pusat). Lokasi Anda terdeteksi berjarak {$distanceMeters} meter dari Kantor Bawaslu."
                    ], 403);
                }
            }
        }

        // Aturan jam pulang: check-out baru diizinkan mulai pukul 16:00 WIB
        $jamBukaCheckout = Carbon::parse($now->format('Y-m-d') . ' 16:00:00');

        if ($now->lessThan($jamBukaCheckout)) {
            return response()->json([
                'success' => false,
                'message' => 'Sistem check-out belum dibuka. Anda baru bisa check-out mulai pukul 16:00.'
            ], 403);
        }

        $status_co = 'Hadir';

        // Simpan foto selfie pulang ke folder storage
        $path = $request->file('selfie_image')->store('presensi', 'public');

        // Perbarui data presensi dengan waktu pulang dan bukti selfie keluar
        $presensi->update([
            'timestamp_checkout' => $now,
            'selfie_keluar_url' => $path,
            'status_co' => $status_co,
        ]);

        // Catat aktivitas check-out ke log sistem
        Log::info("NOTIFIKASI: Foto presensi check-out berhasil diunggah oleh user: " . $user->username);

        return response()->json([
            'success' => true,
            'message' => 'Check-out berhasil.',
            'data' => $presensi
        ], 200);
    }
}
