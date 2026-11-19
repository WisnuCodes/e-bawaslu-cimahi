<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\UserRequest;
use App\Services\UserService;
use Illuminate\Http\Request;
use Exception;

class UserController extends Controller
{
    // Service untuk mengelola logika bisnis pengguna (User)
    protected UserService $userService;

    public function __construct(UserService $userService)
    {
        $this->userService = $userService;
    }

    // Mengambil daftar seluruh pengguna sistem
    public function index(Request $request)
    {
        // Validasi hak akses: hanya Admin, Superadmin, atau Ketua yang diizinkan
        $this->authorizeAction($request);

        $users = $this->userService->getAllUsers();

        return response()->json([
            'success' => true,
            'data' => $users
        ]);
    }

    // Menampilkan detail informasi satu pengguna berdasarkan ID
    public function show(Request $request, string|int $id)
    {
        $this->authorizeAction($request);

        $user = $this->userService->getUserById($id);

        return response()->json([
            'success' => true,
            'data' => $user
        ]);
    }

    // Menambahkan pengguna baru ke dalam sistem
    public function store(UserRequest $request)
    {
        // Data input sudah tervalidasi melalui UserRequest
        $user = $this->userService->createUser($request->validated());

        return response()->json([
            'success' => true,
            'message' => 'User berhasil ditambahkan',
            'data' => $user
        ], 201);
    }

    // Memperbarui data profil/pengguna yang sudah ada
    public function update(UserRequest $request, string|int $id)
    {
        $user = $this->userService->updateUser($id, $request->validated());

        return response()->json([
            'success' => true,
            'message' => 'User berhasil diupdate',
            'data' => $user
        ]);
    }

    // Menghapus akun pengguna dari sistem
    public function destroy(Request $request, string|int $id)
    {
        $this->authorizeAction($request);

        try {
            $this->userService->deleteUser($id, $request->user());
            
            return response()->json([
                'success' => true,
                'message' => 'User berhasil dihapus'
            ]);
        } catch (Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage()
            ], 403);
        }
    }

    // Helper pengecekan otorisasi: hanya Admin, Superadmin, atau Ketua yang berwenang mengelola pengguna
    private function authorizeAction(Request $request): void
    {
        $role = strtolower($request->user()->role ?? '');
        $isAuthorized = str_contains($role, 'admin') || str_contains($role, 'superadmin') || str_contains($role, 'ketua');
        
        abort_unless($isAuthorized, 403, 'Unauthorized');
    }
}
