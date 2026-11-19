<?php

namespace App\Http\Controllers\Api\WFH;

use App\Http\Controllers\Controller;
use App\Models\Worklog;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;

class WorklogController extends Controller
{
    // Mengambil daftar laporan kerja harian (worklog) pegawai dengan filter hak akses dan tanggal
    public function index(Request $request)
    {
        $user = $request->user();
        $role = strtolower($user->role);
        
        // Cek apakah user berwenang melihat atau menyetujui worklog pegawai lain
        $isAdmin = str_contains($role, 'admin');
        $isPimpinan = str_contains($role, 'ketua') || str_contains($role, 'pimpinan') || str_contains($role, 'koordinator sekretariat');
        $isKadiv = str_contains($role, 'kordiv') || str_contains($role, 'kepala divisi') || str_contains($role, 'kasubag') || str_contains($role, 'kabag');
        
        $canApprove = $isAdmin || $isPimpinan || $isKadiv;

        // Query worklog digabungkan dengan data pegawai
        $query = Worklog::query()
            ->join('users', 'daily_worklog.user_id', '=', 'users.user_id')
            ->select('daily_worklog.*', 'users.username as nama_pegawai', 'users.role as role')
            ->orderBy('daily_worklog.tgl_kerja', 'desc');

        // Jika bukan pimpinan/admin, hanya tampilkan worklog milik sendiri
        if (!$canApprove) {
            $query->where('daily_worklog.user_id', $user->user_id);
        }

        // Filter rentang tanggal pelaksanaan kerja
        if ($request->filled('start_date') && $request->filled('end_date')) {
            $startDate = Carbon::parse($request->start_date)->startOfDay();
            $endDate = Carbon::parse($request->end_date)->endOfDay();
            $query->whereDate('daily_worklog.tgl_kerja', '>=', $startDate->toDateString())
                ->whereDate('daily_worklog.tgl_kerja', '<=', $endDate->toDateString());
        } elseif ($request->filled('start_date')) {
            $startDate = Carbon::parse($request->start_date)->startOfDay();
            $query->whereDate('daily_worklog.tgl_kerja', '>=', $startDate->toDateString());
        } elseif ($request->filled('end_date')) {
            $endDate = Carbon::parse($request->end_date)->endOfDay();
            $query->whereDate('daily_worklog.tgl_kerja', '<=', $endDate->toDateString());
        }
        
        $worklogs = $query->get();

        return response()->json([
            'success' => true,
            'data' => $worklogs
        ], 200);
    }

    // Mengajukan laporan aktivitas kerja harian (worklog) baru oleh pegawai
    public function store(Request $request)
    {
        // Validasi input tanggal, rincian pekerjaan, dan lampiran dokumen pendukung
        $request->validate([
            'tgl_kerja' => 'required|date',
            'rincian_aktivitas' => 'required|string|max:10000',
            'file_lampiran' => 'nullable|file|mimes:pdf,jpeg,png,jpg|max:2048'
        ]);

        // Simpan dokumen lampiran ke storage public jika dilampirkan
        $path = null;
        if ($request->hasFile('file_lampiran')) {
            $path = $request->file('file_lampiran')->store('worklogs', 'public');
        }

        // Catat entri worklog baru dengan status awal 'Pending Approval'
        $worklog = Worklog::create([
            'worklog_id' => (string) Str::uuid(),
            'user_id' => $request->user()->user_id,
            'tgl_kerja' => $request->tgl_kerja,
            'rincian_aktivitas' => $request->rincian_aktivitas,
            'attachment_url' => $path,
            'status_approval' => 'Pending Approval',
            'created_at' => Carbon::now()
        ]);

        // Catat pengiriman notifikasi persetujuan ke log sistem
        Log::info("Notifikasi Waktu Nyata (Real-time): Worklog baru diajukan oleh {$request->user()->username} dan menunggu persetujuan.");

        return response()->json([
            'success' => true,
            'message' => 'Worklog berhasil diajukan dan sedang Menunggu Persetujuan.',
            'data' => $worklog
        ], 201);
    }

    // Menyetujui (Approved) atau meminta perbaikan (Revised) pada worklog pegawai oleh atasan/Kepala Divisi
    public function approve(Request $request, string|int $id)
    {
        // Validasi status persetujuan dan catatan jika ada revisi
        $request->validate([
            'status' => 'required|in:Approved,Revised',
            'catatan_revisi' => 'nullable|string'
        ]);

        $worklog = Worklog::findOrFail($id);
        
        // Simpan status approval beserta identitas peninjau (approver)
        $worklog->update([
            'status_approval' => $request->status,
            'approved_by' => $request->user()->user_id,
            'catatan_revisi' => $request->catatan_revisi
        ]);

        if ($request->status === 'Approved') {
            Log::info("Notifikasi: Worklog ID {$id} telah disetujui.");
        }

        return response()->json([
            'success' => true,
            'message' => 'Worklog berhasil di-review.',
            'data' => $worklog
        ], 200);
    }
    
    // Memperbarui isi worklog (hanya pemilik atau admin/pimpinan yang diizinkan)
    public function update(Request $request, string|int $id)
    {
        $request->validate([
            'tgl_kerja' => 'sometimes|required|date',
            'rincian_aktivitas' => 'required|string|max:10000',
            'file_lampiran' => 'nullable|file|mimes:pdf,jpeg,png,jpg|max:2048'
        ]);

        $worklog = Worklog::findOrFail($id);
        
        // Pengecekan otorisasi pengeditan
        $user = $request->user();
        $role = strtolower($user->role);
        $isAdmin = str_contains($role, 'admin');
        $isPimpinan = str_contains($role, 'ketua') || str_contains($role, 'pimpinan') || str_contains($role, 'koordinator sekretariat');
        $isKadiv = str_contains($role, 'kordiv') || str_contains($role, 'kepala divisi') || str_contains($role, 'kasubag') || str_contains($role, 'kabag');
        $canApprove = $isAdmin || $isPimpinan || $isKadiv;

        if ($worklog->user_id !== $user->user_id && !$canApprove) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }

        // Unggah file lampiran baru jika ada pembaruan berkas
        $path = $worklog->attachment_url;
        if ($request->hasFile('file_lampiran')) {
            $path = $request->file('file_lampiran')->store('worklogs', 'public');
        }

        // Perbarui data dan kembalikan status approval ke 'Pending Approval' untuk ditinjau ulang
        $worklog->update([
            'tgl_kerja' => $request->input('tgl_kerja', $worklog->tgl_kerja),
            'rincian_aktivitas' => $request->rincian_aktivitas,
            'attachment_url' => $path,
            'status_approval' => 'Pending Approval'
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Worklog berhasil diperbarui.',
            'data' => $worklog
        ], 200);
    }

    // Menghapus data worklog dari sistem
    public function destroy(Request $request, string|int $id)
    {
        $worklog = Worklog::findOrFail($id);
        
        // Pengecekan otorisasi penghapusan
        $user = $request->user();
        $role = strtolower($user->role);
        $isAdmin = str_contains($role, 'admin');
        $isPimpinan = str_contains($role, 'ketua') || str_contains($role, 'pimpinan') || str_contains($role, 'koordinator sekretariat');
        $isKadiv = str_contains($role, 'kordiv') || str_contains($role, 'kepala divisi') || str_contains($role, 'kasubag') || str_contains($role, 'kabag');
        $canApprove = $isAdmin || $isPimpinan || $isKadiv;

        if ($worklog->user_id !== $user->user_id && !$canApprove) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }

        $worklog->delete();

        return response()->json([
            'success' => true,
            'message' => 'Worklog berhasil dihapus.'
        ], 200);
    }
}
