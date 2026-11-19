<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\AuditLog;
use App\Http\Resources\AuditLogResource;

class AuditLogController extends Controller
{
    // Mengambil daftar rekaman audit log sistem dengan pagination dan filter pencarian
    public function index(Request $request)
    {
        $user = $request->user();
        
        // Validasi hak akses khusus: hanya role yang berwenang (misal Admin/Pimpinan) yang boleh melihat audit log
        if (!$user || !$user->canAccessAuditLog()) {
            return response()->json([
                'success' => false,
                'message' => 'Akses Ditolak: Anda tidak memiliki wewenang untuk melihat Audit Log.'
            ], 403);
        }

        // Query relasi data log audit beserta data user pelaku aktivitas
        $query = AuditLog::with('user');

        // Filter pencarian berdasarkan aksi, entitas target, alasan perubahan, atau nama user
        if ($request->filled('search')) {
            $search = strtolower($request->search);
            $query->where(function($q) use ($search) {
                $q->whereRaw('LOWER(action) LIKE ?', ["%{$search}%"])
                  ->orWhereRaw('LOWER(target_entity) LIKE ?', ["%{$search}%"])
                  ->orWhereRaw('LOWER(reason) LIKE ?', ["%{$search}%"])
                  ->orWhereHas('user', function($userQuery) use ($search) {
                      $userQuery->whereRaw('LOWER(username) LIKE ?', ["%{$search}%"]);
                  });
            });
        }

        // Filter rentang tanggal aktivitas audit log
        if ($request->filled('start_date')) {
            $query->whereDate('timestamp', '>=', $request->start_date);
        }

        if ($request->filled('end_date')) {
            $query->whereDate('timestamp', '<=', $request->end_date);
        }

        // Urutkan dari aktivitas terbaru dan paginasi sebanyak 50 data per halaman
        $logs = $query->orderBy('timestamp', 'desc')->paginate(50);
        return AuditLogResource::collection($logs);
    }
}
