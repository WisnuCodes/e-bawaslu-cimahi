<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Http;
use Carbon\Carbon;
use App\Services\FonnteService;

class AuthController extends Controller
{
    // Tahap 1 Login: Verifikasi kredensial (email/username + password) dan pengiriman kode OTP MFA
    public function login(Request $request)
    {
        // Validasi input kredensial dasar
        $request->validate([
            'email' => 'required|string',
            'password' => 'required',
        ]);

        $identifier = trim($request->email ?? $request->username ?? '');

        // Pencarian user secara case-insensitive berdasarkan email atau username
        $user = User::whereRaw('LOWER(email) = ?', [strtolower($identifier)])
            ->orWhereRaw('LOWER(username) = ?', [strtolower($identifier)])
            ->first();

        // Validasi kecocokan password hash
        if (! $user || ! Hash::check($request->password, $user->password_hash)) {
            return response()->json([
                'success' => false,
                'message' => 'Kredensial tidak valid'
            ], 401);
        }

        // Cek status keaktifan akun user
        if (isset($user->status_aktif) && !$user->status_aktif) {
            return response()->json([
                'success' => false,
                'message' => 'Akun tidak aktif. Silakan hubungi Administrator.'
            ], 403);
        }

        // Buat 6 digit kode OTP baru dan set waktu kedaluwarsa 5 menit ke depan
        $otpCode = (string) rand(100000, 999999);
        $user->otp_code = $otpCode;
        $user->otp_expires_at = Carbon::now()->addMinutes(5);
        $user->save();

        Log::info("OTP untuk user {$user->email} adalah: {$otpCode}");

        // Kirim kode OTP via WhatsApp menggunakan Fonnte Gateway jika nomor WhatsApp terdaftar
        if ($user->whatsapp_number) {
            $fonnte = app(FonnteService::class);
            if ($fonnte->isConfigured()) {
                $fonnte->sendOtp($user->whatsapp_number, $otpCode, 5);
            }
        }

        return response()->json([
            'success' => true,
            'message' => 'Autentikasi tahap 1 berhasil. Silakan masukkan 6-digit OTP (MFA) yang dikirimkan ke perangkat Anda.',
            'data' => [
                'user_id' => $user->user_id,
                'require_mfa' => true
            ]
        ], 200);
    }

    // Tahap 2 Login: Verifikasi kode OTP MFA dan penerbitan token JWT
    public function verifyMfa(Request $request)
    {
        // Validasi input ID user dan format 6-digit OTP
        $request->validate([
            'user_id' => 'required|uuid',
            'otp' => 'required|digits:6',
        ]);

        $user = User::findOrFail($request->user_id);

        // Validasi kesesuaian kode OTP
        if (!$user->otp_code || $request->otp !== $user->otp_code) {
            return response()->json([
                'success' => false,
                'message' => 'Kode OTP tidak valid'
            ], 401);
        }

        // Cek apakah waktu berlaku OTP sudah kedaluwarsa (expired)
        if (Carbon::now()->isAfter($user->otp_expires_at)) {
            return response()->json([
                'success' => false,
                'message' => 'Kode OTP sudah kadaluarsa (expired)'
            ], 401);
        }

        // Bersihkan OTP dari database setelah berhasil diverifikasi
        $user->otp_code = null;
        $user->otp_expires_at = null;
        $user->save();

        // Terbitkan token JWT menggunakan Tymon JWT Guard
        /** @var \Tymon\JWTAuth\JWTGuard $jwtGuard */
        $jwtGuard = auth('api');
        $token = $jwtGuard->tokenById($user->user_id);

        // Simpan token JWT di HTTP-Only Cookie untuk keamanan dari serangan XSS
        $cookie = cookie('jwt_token', $token, env('JWT_TTL', 1440), '/', null, env('APP_ENV') === 'production', true, false, 'Lax');

        return response()->json([
            'success' => true,
            'message' => 'MFA Terverifikasi. Login berhasil.',
            'data' => [
                'user' => $user,
                'access_token' => $token, // Tetap dikirim sebagai fallback Authorization header
                'token_type' => 'Bearer'
            ]
        ], 200)->cookie($cookie);
    }

    // Mengakhiri sesi login (Logout) dan mencabut token JWT
    public function logout(Request $request)
    {
        // Invalidate token JWT saat ini
        /** @var \Tymon\JWTAuth\JWTGuard $jwtGuard */
        $jwtGuard = auth('api');
        $jwtGuard->logout();
        
        // Hapus cookie token JWT di browser client
        $cookie = \Illuminate\Support\Facades\Cookie::forget('jwt_token');

        return response()->json([
            'success' => true,
            'message' => 'Sesi Keycloak & Token lokal berhasil dicabut (Logged out)'
        ], 200)->cookie($cookie);
    }
}
