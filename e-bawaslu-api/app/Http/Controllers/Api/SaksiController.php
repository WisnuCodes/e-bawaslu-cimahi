<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class SaksiController extends Controller
{
    // Mengambil daftar akun saksi/Pengawas TPS beserta informasi wilayah penugasan TPS-nya
    public function index(Request $request)
    {
        // Otorisasi: hanya Ketua Bawaslu dan Admin yang berhak melihat data saksi
        if (!in_array($request->user()->role, ['Ketua Bawaslu', 'Admin'])) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }

        // Ambil user dengan role 'Pengawas TPS' digabungkan dengan master data wilayah TPS
        $saksi = User::where('role', 'Pengawas TPS')
                     ->leftJoin('wilayah_tps', 'users.tps_id', '=', 'wilayah_tps.tps_id')
                     ->select('users.user_id', 'users.username', 'users.email', 'users.whatsapp_number', 'users.tps_id', 'wilayah_tps.no_tps', 'wilayah_tps.kelurahan', 'wilayah_tps.kecamatan')
                     ->orderBy('users.created_at', 'desc')
                     ->get();

        return response()->json([
            'success' => true,
            'data' => $saksi
        ]);
    }

    // Mendaftarkan akun baru untuk Pengawas TPS (Saksi) yang terhubung ke suatu wilayah TPS
    public function store(Request $request)
    {
        // Otorisasi: hanya Ketua Bawaslu dan Admin yang berhak membuat akun saksi
        if (!in_array($request->user()->role, ['Ketua Bawaslu', 'Admin'])) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }

        // Validasi data akun saksi dan ID wilayah TPS yang sah
        $request->validate([
            'username' => 'required|string|max:50',
            'email' => 'required|email|unique:users,email',
            'password' => 'required|string|min:6',
            'whatsapp_number' => 'nullable|string',
            'tps_id' => 'required|uuid|exists:wilayah_tps,tps_id'
        ]);

        // Simpan data akun Pengawas TPS baru
        $user = User::create([
            'user_id' => (string) Str::uuid(),
            'tps_id' => $request->tps_id,
            'username' => $request->username,
            'email' => $request->email,
            'password_hash' => Hash::make($request->password),
            'whatsapp_number' => $request->whatsapp_number,
            'role' => 'Pengawas TPS',
            'mfa_enabled' => false,
            'status_aktif' => true,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Akun Saksi berhasil dibuat',
            'data' => $user
        ]);
    }

    // Menghapus akun Pengawas TPS (Saksi)
    public function destroy(Request $request, string|int $id)
    {
        // Otorisasi: hanya Ketua Bawaslu dan Admin yang berhak menghapus akun saksi
        if (!in_array($request->user()->role, ['Ketua Bawaslu', 'Admin'])) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }

        // Cari dan hapus akun saksi berdasarkan user_id
        $user = User::where('user_id', $id)->where('role', 'Pengawas TPS')->firstOrFail();
        $user->delete();

        return response()->json([
            'success' => true,
            'message' => 'Akun Saksi berhasil dihapus'
        ]);
    }
}
