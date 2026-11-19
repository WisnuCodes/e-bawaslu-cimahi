<?php

namespace App\Http\Controllers\Api\Whatsapp;

use App\Http\Controllers\Controller;
use App\Services\FonnteService;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

class WhatsappController extends Controller
{
    // Service gateway WhatsApp menggunakan provider Fonnte API
    protected FonnteService $fonnte;

    public function __construct(FonnteService $fonnte)
    {
        $this->fonnte = $fonnte;
    }

    // Mengirim pesan teks tunggal via WhatsApp (mendukung delay dan jadwal kirim)
    public function send(Request $request): JsonResponse
    {
        // Validasi nomor tujuan dan pesan teks (maksimal 5000 karakter)
        $request->validate([
            'target' => 'required|string',
            'message' => 'required|string|max:5000',
            'delay' => 'nullable|string',
            'schedule' => 'nullable|integer',
        ]);

        $options = $request->only(['delay', 'schedule', 'typing']);

        // Eksekusi pengiriman pesan melalui FonnteService
        $result = $this->fonnte->sendMessage(
            $request->target,
            $request->message,
            array_filter($options)
        );

        return response()->json([
            'success' => $result['success'],
            'message' => $result['success']
                ? 'Pesan berhasil dikirim via WhatsApp'
                : ($result['message'] ?? 'Gagal mengirim pesan'),
            'data' => $result['data'] ?? null,
        ], $result['success'] ? 200 : 422);
    }

    // Mengirim pesan dengan lampiran media (gambar, dokumen PDF, atau video)
    public function sendMedia(Request $request): JsonResponse
    {
        // Validasi nomor tujuan, URL media publik, dan pesan keterangan (caption)
        $request->validate([
            'target' => 'required|string',
            'url' => 'required|url',
            'message' => 'nullable|string|max:5000',
            'filename' => 'nullable|string|max:255',
        ]);

        $result = $this->fonnte->sendMedia(
            $request->target,
            $request->url,
            $request->message ?? '',
            $request->filename
        );

        return response()->json([
            'success' => $result['success'],
            'message' => $result['success']
                ? 'Media berhasil dikirim via WhatsApp'
                : ($result['message'] ?? 'Gagal mengirim media'),
            'data' => $result['data'] ?? null,
        ], $result['success'] ? 200 : 422);
    }

    // Mengirim pesan siaran massal (Broadcast / Bulk Message) ke banyak nomor sekaligus
    public function sendBulk(Request $request): JsonResponse
    {
        // Validasi daftar array nomor tujuan (maksimal 100 nomor per permintaan)
        $request->validate([
            'targets' => 'required|array|min:1|max:100',
            'targets.*' => 'required|string',
            'message' => 'required|string|max:5000',
        ]);

        $result = $this->fonnte->sendBulk(
            $request->targets,
            $request->message
        );

        return response()->json([
            'success' => $result['success'],
            'message' => $result['success']
                ? 'Pesan bulk berhasil dikirim ke ' . count($request->targets) . ' nomor'
                : ($result['message'] ?? 'Gagal mengirim pesan bulk'),
            'data' => $result['data'] ?? null,
        ], $result['success'] ? 200 : 422);
    }

    // Mengirim notifikasi terformat resmi dengan judul dan isi pesan
    public function notify(Request $request): JsonResponse
    {
        $request->validate([
            'target' => 'required|string',
            'title' => 'required|string|max:255',
            'body' => 'required|string|max:5000',
        ]);

        $result = $this->fonnte->sendNotification(
            $request->target,
            $request->title,
            $request->body
        );

        return response()->json([
            'success' => $result['success'],
            'message' => $result['success']
                ? 'Notifikasi berhasil dikirim'
                : ($result['message'] ?? 'Gagal mengirim notifikasi'),
            'data' => $result['data'] ?? null,
        ], $result['success'] ? 200 : 422);
    }

    // Memeriksa status konektivitas perangkat WhatsApp yang terhubung di Fonnte gateway
    public function deviceStatus(): JsonResponse
    {
        $result = $this->fonnte->getDeviceStatus();

        return response()->json([
            'success' => $result['success'],
            'message' => $result['success']
                ? 'Status device berhasil diambil'
                : ($result['message'] ?? 'Gagal mengambil status device'),
            'data' => $result['data'] ?? null,
        ]);
    }

    // Memeriksa status konfigurasi API Token Fonnte pada file environment (.env)
    public function status(): JsonResponse
    {
        $isConfigured = $this->fonnte->isConfigured();

        return response()->json([
            'success' => true,
            'message' => $isConfigured
                ? 'Fonnte WhatsApp API sudah dikonfigurasi'
                : 'Fonnte API token belum diset. Silakan set FONNTE_API_TOKEN di .env',
            'data' => [
                'configured' => $isConfigured,
                'provider' => 'Fonnte',
                'base_url' => config('fonnte.base_url'),
            ],
        ]);
    }
}
