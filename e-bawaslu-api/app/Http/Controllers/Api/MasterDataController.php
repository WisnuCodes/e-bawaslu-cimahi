<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Divisi;
use App\Models\User;
use App\Models\WilayahTps;
use App\Repositories\DivisiRepository;
use App\Repositories\WilayahTpsRepository;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class MasterDataController extends Controller
{
    // Repository untuk mengelola data divisi dengan dukungan caching Redis/Cache
    protected DivisiRepository $divisiRepo;

    // Repository untuk mengelola data master wilayah TPS dengan dukungan caching
    protected WilayahTpsRepository $tpsRepo;

    public function __construct(DivisiRepository $divisiRepo, WilayahTpsRepository $tpsRepo)
    {
        $this->divisiRepo = $divisiRepo;
        $this->tpsRepo = $tpsRepo;
    }

    // Helper untuk mengecek hak akses khusus Admin, Superadmin, atau Ketua Bawaslu
    private function isAdminOrKetua(?User $user): bool
    {
        if (!$user) return false;
        $role = strtolower($user->role ?? '');
        return str_contains($role, 'admin') || str_contains($role, 'superadmin') || str_contains($role, 'ketua');
    }

    // Mengambil seluruh data divisi (menggunakan cache untuk performa optimal)
    public function getDivisi()
    {
        $divisi = $this->divisiRepo->getAllCached();
        return response()->json([
            'success' => true,
            'message' => 'Data Divisi berhasil diambil',
            'data' => $divisi
        ], 200);
    }

    // Mengambil seluruh data wilayah TPS (menggunakan cache untuk performa optimal)
    public function getTps()
    {
        $tps = $this->tpsRepo->getAllCached();
        return response()->json([
            'success' => true,
            'message' => 'Data Wilayah TPS berhasil diambil',
            'data' => $tps
        ], 200);
    }

    // Menambahkan data divisi baru ke sistem
    public function storeDivisi(Request $request)
    {
        // Validasi otorisasi: hanya Admin atau Ketua yang diizinkan menambah divisi
        if (!$this->isAdminOrKetua($request->user())) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }

        $request->validate([
            'nama_divisi' => 'required|string|max:100',
            'deskripsi' => 'nullable|string'
        ]);

        // Simpan data divisi baru dengan ID bertipe UUID
        $divisi = Divisi::create([
            'divisi_id' => (string) Str::uuid(),
            'nama_divisi' => $request->nama_divisi,
            'deskripsi' => $request->deskripsi
        ]);

        // Invalidate (hapus) cache divisi agar data terbaru segera tersaji
        $this->divisiRepo->invalidateCache();

        return response()->json([
            'success' => true,
            'message' => 'Divisi berhasil ditambahkan',
            'data' => $divisi
        ], 201);
    }

    // Memperbarui data divisi yang sudah ada
    public function updateDivisi(Request $request, string|int $id)
    {
        // Validasi otorisasi: hanya Admin atau Ketua yang diizinkan memperbarui divisi
        if (!$this->isAdminOrKetua($request->user())) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }

        $request->validate([
            'nama_divisi' => 'required|string|max:100',
            'deskripsi' => 'nullable|string'
        ]);

        $divisi = Divisi::findOrFail($id);
        $divisi->update([
            'nama_divisi' => $request->nama_divisi,
            'deskripsi' => $request->deskripsi
        ]);

        // Invalidate (hapus) cache divisi agar perubahan langsung diterapkan
        $this->divisiRepo->invalidateCache();

        return response()->json([
            'success' => true,
            'message' => 'Divisi berhasil diupdate',
            'data' => $divisi
        ], 200);
    }

    // Menghapus data divisi dari sistem
    public function destroyDivisi(Request $request, string|int $id)
    {
        // Validasi otorisasi: hanya Admin atau Ketua yang diizinkan menghapus divisi
        if (!$this->isAdminOrKetua($request->user())) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }

        $divisi = Divisi::findOrFail($id);
        $divisi->delete();

        // Invalidate (hapus) cache divisi setelah data dihapus
        $this->divisiRepo->invalidateCache();

        return response()->json([
            'success' => true,
            'message' => 'Divisi berhasil dihapus'
        ], 200);
    }
}
