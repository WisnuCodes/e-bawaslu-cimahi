<?php

namespace App\Http\Controllers\Api\Arsip;

use App\Http\Controllers\Controller;
use App\Models\Arsip;
use App\Models\VersionHistory;
use App\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use App\Services\ArsipService;

class ArsipController extends Controller
{
    // Service untuk mengelola berkas dokumen digital, revisi versi, dan metadata arsip
    protected ArsipService $arsipService;

    public function __construct(ArsipService $arsipService)
    {
        $this->arsipService = $arsipService;
    }

    // Mengambil daftar dokumen arsip dengan opsi filter berdasarkan divisi
    public function index(Request $request)
    {
        $query = Arsip::query();

        // Muat relasi pengesahan QR dan hitungan disposisi secara backward-compatible
        if (\Illuminate\Support\Facades\Schema::hasColumn('arsip_dokumen', 'signed_by_id')) {
            $userCols = \Illuminate\Support\Facades\Schema::hasColumn('users', 'name')
                ? 'user_id,username,name,role'
                : 'user_id,username,role';
            $query->with(['signedBy:' . $userCols]);
        }

        if (\Illuminate\Support\Facades\Schema::hasTable('disposisi_surat')) {
            $query->withCount('disposisi');
        }

        // Filter berdasarkan divisi pemilik arsip
        if ($request->has('divisi_id')) {
            $query->where('divisi_id', $request->divisi_id);
        }

        return response()->json([
            'success' => true,
            'data' => $query->orderBy('tgl_surat', 'desc')->get()
        ], 200);
    }

    // Pencarian cepat dokumen arsip berdasarkan perihal atau nomor surat
    public function search(Request $request)
    {
        $keyword = $request->query('q');
        if (!$keyword) {
            return response()->json(['success' => false, 'message' => 'Kata kunci (q) wajib diisi'], 400);
        }

        // Cari dokumen yang cocok dengan kata kunci
        $results = Arsip::where('perihal', 'LIKE', "%{$keyword}%")
            ->orWhere('no_surat', 'LIKE', "%{$keyword}%")
            ->get();

        return response()->json([
            'success' => true,
            'message' => 'Hasil pencarian Full-text OCR.',
            'data' => $results
        ], 200);
    }

    // Mengunggah dokumen arsip baru beserta pencatatan metadata dan audit trail
    public function store(Request $request)
    {
        // Proteksi role tamu: akun tamu hanya berhak melihat/mengunduh
        abort_if(str_contains(strtolower($request->user()->role), 'tamu'), 403, 'Role Tamu hanya dapat melihat dan mengunduh dokumen.');
        
        if (in_array(strtoupper($request->input('kategori', '')), ['LHP', 'LHPP'])) {
            $request->merge(['kategori' => 'LHP']);
        }

        // Validasi kelengkapan metadata surat dan format dokumen yang diizinkan (maksimal 5MB)
        $request->validate([
            'divisi_id' => 'required|uuid|exists:divisi,divisi_id',
            'jenis_pemilihan' => 'required_if:kategori,LHP,LHPP|nullable|in:Pemilu,Pilkada',
            'tahapan_id' => ['required_if:kategori,LHP,LHPP', 'nullable', 'uuid', \Illuminate\Validation\Rule::exists('tahapan', 'id')->where('divisi_id', $request->divisi_id)],
            'no_surat' => 'required|string',
            'tgl_surat' => 'required|date',
            'perihal' => 'required|string',
            'kategori' => 'required|string',
            'pengirim' => 'nullable|string',
            'divisi_tujuan' => 'nullable|uuid|exists:divisi,divisi_id',
            'jenjang_pengawas' => 'required_if:kategori,MHP|nullable|in:Panwascam,PKD,PTPS',
            'klasifikasi' => 'required|string',
            'catatan_kejadian' => 'nullable|array|max:3',
            'catatan_kejadian.*' => 'required|string|max:2000',
            'kondisi_kotak_surat' => 'nullable|string|max:2000',
            'file_dokumen' => 'required|file|mimes:pdf,doc,docx,jpg,jpeg,png|max:5120'
        ], [
            'file_dokumen.mimes' => 'Format berkas tidak didukung. Sistem menolak berkas berformat selain PDF, DOC, DOCX, JPG, dan PNG (seperti .zip atau .exe).',
            'file_dokumen.max' => 'Ukuran berkas melebihi batas maksimal 5 MB.'
        ]);

        abort_if(str_contains(strtolower($request->user()->role), 'tamu'), 403, 'Role Tamu hanya dapat melihat data.');
        $user = $request->user();

        // Validasi role khusus untuk laporan pengawasan (LHPP / LHP / MHP)
        $allowedRoles = ['p2h', 'panwascam', 'pkd', 'ptps', 'pengawas tps', 'staf', 'pegawai', 'kordiv', 'kadiv', 'kepala divisi', 'kasubag', 'kabag', 'bendahara', 'koordinator sekretariat', 'pimpinan', 'ketua', 'admin'];
        $userRoleLower = strtolower($user->role);
        $isKetuaOrAdmin = str_contains($userRoleLower, 'ketua') || str_contains($userRoleLower, 'admin');

        if (str_contains($userRoleLower, 'panwascam (tamu)') && !$isKetuaOrAdmin) {
            return response()->json([
                'success' => false,
                'message' => 'Akses Ditolak: Role Tamu hanya dapat melihat data (viewer).'
            ], 403);
        }

        $isAllowedLhp = false;
        foreach ($allowedRoles as $r) {
            if (str_contains($userRoleLower, $r)) {
                $isAllowedLhp = true;
                break;
            }
        }

        if (in_array(strtoupper($request->kategori), ['LHPP', 'LHP', 'MHP']) && !$isAllowedLhp) {
            return response()->json([
                'success' => false,
                'message' => 'Akses Ditolak: Role Anda tidak berwenang mengunggah Laporan Hasil Pengawasan (LHP/MHP).'
            ], 403);
        }

        // Delegasikan penyimpanan berkas dan pencatatan audit log ke ArsipService
        $arsip = $this->arsipService->storeArsip(
            $request->all(),
            $request->file('file_dokumen'),
            $user,
            $request->ip()
        );

        return response()->json([
            'success' => true,
            'message' => str_starts_with($request->file('file_dokumen')->getMimeType(), 'image/')
                ? 'Foto berhasil diunggah dan laporan berhasil disimpan.' : 'Dokumen berhasil diunggah dan disimpan.',
            'data' => $arsip
        ], 201);
    }

    // Mengunggah versi revisi dokumen baru (menyimpan riwayat versi sebelumnya)
    public function uploadRevisi(Request $request, string|int $id)
    {
        $arsip = Arsip::findOrFail($id);
        abort_if(str_contains(strtolower($request->user()->role), 'tamu'), 403);
        abort_if(in_array($arsip->kategori, ['LHP', 'LHPP']) && str_contains(strtolower($request->user()->role), 'tamu'), 403, 'Role Tamu hanya dapat melihat data.');

        // Cegah revisi jika berkas dalam status terkunci
        if ($arsip->is_locked) {
            return response()->json(['success' => false, 'message' => 'Dokumen sedang dikunci dan tidak dapat direvisi.'], 403);
        }

        $request->validate([
            'file_dokumen' => 'required|file|mimes:pdf,doc,docx,jpg,jpeg,png|max:5120',
            'catatan_revisi' => 'required|string'
        ], [
            'file_dokumen.mimes' => 'Format berkas tidak didukung. Sistem menolak berkas berformat selain PDF, DOC, DOCX, JPG, dan PNG (seperti .zip atau .exe).',
            'file_dokumen.max' => 'Ukuran berkas melebihi batas maksimal 5 MB.'
        ]);

        // Simpan revisi baru dan arsipkan versi lama ke tabel version_history
        $arsip = $this->arsipService->reviseArsip(
            $arsip,
            $request->file('file_dokumen'),
            $request->catatan_revisi,
            $request->user(),
            $request->ip()
        );

        return response()->json([
            'success' => true,
            'message' => "Revisi berhasil diunggah ({$arsip->version}).",
            'data' => $arsip
        ], 200);
    }

    // Mengambil riwayat versi dokumen arsip (Version History)
    public function getVersions(string|int $id)
    {
        $arsip = Arsip::findOrFail($id);
        $versions = VersionHistory::where('arsip_id', $arsip->id)->orderBy('created_at', 'desc')->get();

        return response()->json([
            'success' => true,
            'data' => [
                'current_version' => $arsip,
                'history' => $versions
            ]
        ], 200);
    }

    // Menampilkan pratinjau dokumen langsung di peramban (disertai Dynamic Watermark & Audit Log)
    public function preview(Request $request, string $id)
    {
        $arsip = Arsip::findOrFail($id);
        $user = $request->user();
        $accountName = $user ? ($user->username ?? $user->name ?? $user->email) : 'staf_persuratan';
        $ip = $request->ip() ?: '127.0.0.1';
        $now = Carbon::now();

        Log::info("AUDIT TRAIL: Pratinjau berkas digital nomor {$arsip->no_surat} dibuka oleh {$accountName} (IP: {$ip}).");

        // Catat aktivitas pembukaan dokumen ke tabel Audit Log
        AuditLog::create([
            'log_id' => (string) Str::uuid(),
            'actor_id' => $user->user_id ?? (string) Str::uuid(),
            'action' => 'VIEW_ARSIP',
            'target_entity' => 'arsip:' . $arsip->id,
            'ip_address' => $ip,
            'reason' => 'Pratinjau dokumen: ' . $arsip->no_surat,
            'timestamp' => $now,
        ]);

        if (!Storage::disk('public')->exists($arsip->file_path)) {
            return response()->json(['message' => 'Berkas digital tidak ditemukan di server penyimpanan.'], 404);
        }

        $fullPath = Storage::disk('public')->path($arsip->file_path);
        $extension = strtolower(pathinfo($arsip->file_path, PATHINFO_EXTENSION));
        $cleanFileName = preg_replace('/[^A-Za-z0-9_\-\.]/', '_', $arsip->no_surat) . '.' . $extension;

        // Sematkan Dynamic Watermark nama pengakses, IP, dan waktu cetak jika berkas berformat PDF
        if ($extension === 'pdf') {
            $watermarkService = app(\App\Services\WatermarkService::class);
            $watermarkedContent = $watermarkService->applyDynamicWatermark(
                $fullPath,
                $accountName,
                $ip,
                $now
            );

            return response($watermarkedContent, 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'inline; filename="' . $cleanFileName . '"',
                'Content-Length' => strlen($watermarkedContent),
                'Cache-Control' => 'no-cache, private',
            ]);
        }

        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($fullPath) ?: 'application/octet-stream';

        return response()->file($fullPath, [
            'Content-Type' => $mime,
            'Content-Disposition' => 'inline; filename="' . basename($arsip->file_path) . '"'
        ]);
    }

    // Mengunduh dokumen arsip dengan watermark pengunduh dan pencatatan audit log
    public function download(Request $request, string $id)
    {
        $arsip = Arsip::findOrFail($id);
        $user = $request->user();
        $accountName = $user ? ($user->username ?? $user->name ?? $user->email) : 'staf_persuratan';
        $ip = $request->ip() ?: '127.0.0.1';
        $now = Carbon::now();

        Log::info("AUDIT TRAIL: Dokumen {$arsip->no_surat} diunduh oleh {$accountName} dengan IP {$ip}. Dynamic Watermark diaplikasikan.");

        // Rekam aktivitas pengunduhan ke Audit Log
        AuditLog::create([
            'log_id' => (string) Str::uuid(),
            'actor_id' => $user->user_id ?? (string) Str::uuid(),
            'action' => 'DOWNLOAD_ARSIP',
            'target_entity' => 'arsip:' . $arsip->id,
            'ip_address' => $ip,
            'reason' => 'Download dokumen: ' . $arsip->no_surat,
            'timestamp' => $now,
        ]);

        if (!Storage::disk('public')->exists($arsip->file_path)) {
            return response()->json(['message' => 'File tidak ditemukan di server.'], 404);
        }

        $fullPath = Storage::disk('public')->path($arsip->file_path);
        $extension = strtolower(pathinfo($arsip->file_path, PATHINFO_EXTENSION));
        $cleanFileName = preg_replace('/[^A-Za-z0-9_\-\.]/', '_', $arsip->no_surat) . '.' . $extension;

        // Sematkan watermark dinamis ke dokumen PDF yang diunduh
        if ($extension === 'pdf') {
            $watermarkService = app(\App\Services\WatermarkService::class);
            $watermarkedContent = $watermarkService->applyDynamicWatermark(
                $fullPath,
                $accountName,
                $ip,
                $now
            );

            return response($watermarkedContent, 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'attachment; filename="' . $cleanFileName . '"',
                'Content-Length' => strlen($watermarkedContent),
                'Cache-Control' => 'no-cache, private',
            ]);
        }

        return response()->download($fullPath, $cleanFileName);
    }

    // Menghapus berkas arsip (Soft Delete) disertai alasan wajib dan rekaman audit
    public function destroy(Request $request, string $id)
    {
        abort_if(str_contains(strtolower($request->user()->role), 'tamu'), 403);
        // Otorisasi: hanya pimpinan atau kepala divisi/kasubag yang diizinkan menghapus arsip
        abort_unless(\App\Support\C1Access::leadership($request->user()) || preg_match('/kordiv|kadiv|kepala divisi|kasubag|kabag/i', $request->user()->role), 403);
        
        $request->validate([
            'alasan_penghapusan' => 'required|string|min:10'
        ]);

        $arsip = Arsip::findOrFail($id);
        
        $arsip->update([
            'is_deleted' => true,
            'alasan_penghapusan' => $request->alasan_penghapusan
        ]);

        $arsip->delete(); // Lakukan soft delete

        Log::info("AUDIT TRAIL: Dokumen ID {$id} telah dihapus (Soft Delete) oleh {$request->user()->username}. Alasan: {$request->alasan_penghapusan}");

        // Rekam aktivitas penghapusan ke audit log
        AuditLog::create([
            'log_id' => (string) Str::uuid(),
            'actor_id' => $request->user()->user_id,
            'action' => 'DELETE_ARSIP',
            'target_entity' => 'arsip:' . $arsip->id,
            'ip_address' => $request->ip(),
            'reason' => 'Hapus dokumen: ' . $arsip->no_surat . ' (' . $request->alasan_penghapusan . ')',
            'timestamp' => Carbon::now(),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Dokumen berhasil dihapus dari peredaran publik (Soft Delete).'
        ], 200);
    }

    // Mengambil 100 catatan log aktivitas arsip, disposisi, dan pengesahan QR terakhir
    public function logs(Request $request)
    {
        $logs = AuditLog::with('user')
            ->whereIn('action', [
                'UPLOAD_ARSIP',
                'DOWNLOAD_ARSIP',
                'EDIT_ARSIP',
                'DELETE_ARSIP',
                'VIEW_ARSIP',
                'CREATE_DISPOSISI',
                'FORWARD_DISPOSISI',
                'READ_DISPOSISI',
                'UPDATE_DISPOSISI_STATUS',
                'COMPLETE_DISPOSISI',
                'CANCEL_DISPOSISI',
                'REMIND_DISPOSISI_DEADLINE',
                'PRINT_LEMBAR_DISPOSISI',
                'SIGN_QR_ARSIP',
                'VERIFY_QR_PUBLIC',
                'TAMPER_CHECK_PDF',
                'CREATE_KLASIFIKASI_SURAT',
                'CREATE_SURAT_DRAFT',
                'UPDATE_SURAT_DRAFT',
                'AJUKAN_PARAF_SURAT',
                'PARAF_SURAT_KADIV',
                'PARAF_SURAT_KOORSEK',
                'REVISI_SURAT_DRAFT',
                'PUBLISH_SURAT_KELUAR',
                'CANCEL_SURAT_DRAFT',
            ])
            ->orderBy('timestamp', 'desc')
            ->limit(100)
            ->get();

        return response()->json([
            'success' => true,
            'data' => $logs
        ], 200);
    }
}
