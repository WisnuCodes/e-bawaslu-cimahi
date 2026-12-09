<?php

namespace App\Http\Controllers\Api\Disposisi;

use App\Http\Controllers\Controller;
use App\Http\Requests\Disposisi\CancelDisposisiRequest;
use App\Http\Requests\Disposisi\StoreDisposisiRequest;
use App\Http\Requests\Disposisi\UpdateDisposisiStatusRequest;
use App\Models\DisposisiSurat;
use App\Services\DisposisiService;
use App\Services\LembarDisposisiPdfService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DisposisiController extends Controller
{
    // Service inti untuk mengelola alur disposisi persuratan berjenjang
    protected DisposisiService $disposisiService;
    // Service cetak otomatis PDF Lembar Disposisi resmi Bawaslu
    protected LembarDisposisiPdfService $pdfService;

    public function __construct(
        DisposisiService $disposisiService,
        LembarDisposisiPdfService $pdfService
    ) {
        $this->disposisiService = $disposisiService;
        $this->pdfService = $pdfService;
    }

    /**
     * Mengambil daftar calon penerima disposisi aktif sesuai hierarki pengguna.
     */
    public function penerima(Request $request): JsonResponse
    {
        $recipients = $this->disposisiService->getDaftarPenerima($request->user());

        return response()->json([
            'success' => true,
            'data' => $recipients,
        ]);
    }

    /**
     * Mengambil daftar Inbox Disposisi (masuk, terkirim, atau monitoring pimpinan) beserta badge belum dibaca.
     */
    public function inbox(Request $request): JsonResponse
    {
        $result = $this->disposisiService->getInbox($request->user(), [
            'tab' => $request->query('tab', 'inbox'),
            'status' => $request->query('status'),
            'sifat' => $request->query('sifat'),
            'search' => $request->query('search'),
            'deadline' => $request->query('deadline'),
        ]);

        return response()->json([
            'success' => true,
            'data' => $result['items'],
            'meta' => [
                'tab' => $result['tab'],
                'unread_count' => $result['unread_count'],
                'summary' => $result['summary'],
                'monitoring_summary' => $result['monitoring_summary'],
            ],
        ]);
    }

    /**
     * Membuat disposisi surat masuk baru atau meneruskan sub-disposisi berjenjang (parent_id).
     */
    public function store(StoreDisposisiRequest $request): JsonResponse
    {
        $result = $this->disposisiService->createDisposisi(
            $request->user(),
            $request->validated(),
            $request->ip() ?: '127.0.0.1'
        );

        return response()->json([
            'success' => true,
            'message' => !empty($request->input('parent_id'))
                ? 'Sub-disposisi berjenjang berhasil diteruskan.'
                : 'Instruksi disposisi berhasil dibuat dan dikirim.',
            'data' => $result['disposisi'],
            'meta' => $result['meta'],
        ], 201);
    }

    /**
     * Shortcut endpoint untuk meneruskan sub-disposisi dari sebuah disposisi induk ({id}).
     */
    public function forward(Request $request, string $id): JsonResponse
    {
        $parent = DisposisiSurat::findOrFail($id);

        $validated = $request->validate([
            'penerima_id' => ['required', 'uuid', 'exists:users,user_id'],
            'instruksi' => ['required', 'string', 'min:5', 'max:3000'],
            'catatan_pimpinan' => ['nullable', 'string', 'max:3000'],
            'sifat' => ['nullable', 'string', 'in:' . implode(',', DisposisiSurat::SIFAT_LIST)],
            'batas_waktu' => ['nullable', 'date'],
        ]);

        $payload = array_merge($validated, [
            'arsip_id' => $parent->arsip_id,
            'parent_id' => $parent->id,
            'sifat' => $validated['sifat'] ?? $parent->sifat,
        ]);

        $result = $this->disposisiService->createDisposisi(
            $request->user(),
            $payload,
            $request->ip() ?: '127.0.0.1'
        );

        return response()->json([
            'success' => true,
            'message' => 'Sub-disposisi berjenjang berhasil diteruskan kepada penerima.',
            'data' => $result['disposisi'],
            'meta' => $result['meta'],
        ], 201);
    }

    /**
     * Menampilkan detail satu disposisi dan menandai status READ otomatis saat pertama dibuka penerima.
     */
    public function show(Request $request, string $id): JsonResponse
    {
        $disposisi = $this->disposisiService->getDetailAndMarkRead(
            $request->user(),
            $id,
            $request->ip() ?: '127.0.0.1'
        );

        return response()->json([
            'success' => true,
            'data' => $disposisi,
        ]);
    }

    /**
     * Mengambil rantai disposisi dan lini masa kronologis (timeline) untuk satu dokumen Surat Masuk.
     */
    public function byDokumen(Request $request, string $dokumenId): JsonResponse
    {
        $timeline = $this->disposisiService->getTimelineByDokumen($request->user(), $dokumenId);

        return response()->json([
            'success' => true,
            'data' => $timeline,
        ]);
    }

    /**
     * Menandai disposisi telah dibaca secara eksplisit (PENDING -> READ).
     */
    public function markRead(Request $request, string $id): JsonResponse
    {
        $disposisi = $this->disposisiService->markAsRead(
            $request->user(),
            $id,
            $request->ip() ?: '127.0.0.1'
        );

        return response()->json([
            'success' => true,
            'message' => 'Disposisi telah ditandai sebagai dibaca (READ).',
            'data' => $disposisi,
        ]);
    }

    /**
     * Memperbarui status pengerjaan disposisi (IN_PROGRESS / COMPLETED) beserta laporan & file bukti.
     */
    public function updateStatus(UpdateDisposisiStatusRequest $request, string $id): JsonResponse
    {
        $disposisi = $this->disposisiService->updateStatus(
            $request->user(),
            $id,
            $request->validated(),
            $request->file('file_bukti'),
            $request->ip() ?: '127.0.0.1'
        );

        $isCompleted = $disposisi['status'] === DisposisiSurat::STATUS_COMPLETED;

        return response()->json([
            'success' => true,
            'message' => $isCompleted
                ? 'Disposisi berhasil diselesaikan beserta bukti tindak lanjut.'
                : 'Status disposisi berhasil diperbarui menjadi sedang dikerjakan (IN_PROGRESS).',
            'data' => $disposisi,
        ]);
    }

    /**
     * Membatalkan instruksi disposisi dengan alasan wajib (tidak berlaku jika sudah COMPLETED).
     */
    public function cancel(CancelDisposisiRequest $request, string $id): JsonResponse
    {
        $disposisi = $this->disposisiService->cancelDisposisi(
            $request->user(),
            $id,
            $request->validated()['alasan'],
            $request->ip() ?: '127.0.0.1'
        );

        return response()->json([
            'success' => true,
            'message' => 'Instruksi disposisi berhasil dibatalkan.',
            'data' => $disposisi,
        ]);
    }

    /**
     * Mengunduh atau melihat berkas bukti tindak lanjut disposisi secara terotorisasi.
     */
    public function downloadBukti(Request $request, string $id)
    {
        $info = $this->disposisiService->getBuktiFileInfo($request->user(), $id);
        $ext = strtolower(pathinfo($info['full_path'], PATHINFO_EXTENSION));
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($info['full_path']) ?: 'application/octet-stream';
        $fileName = 'bukti_disposisi_' . substr($id, 0, 8) . '.' . $ext;

        return response()->file($info['full_path'], [
            'Content-Type' => $mime,
            'Content-Disposition' => 'inline; filename="' . $fileName . '"',
        ]);
    }

    /**
     * Menghasilkan dan mengunduh PDF Lembar Disposisi Resmi berdasarkan ID disposisi.
     */
    public function lembarPdf(Request $request, string $id)
    {
        $result = $this->pdfService->generateFromDisposisi(
            $request->user(),
            $id,
            $request->ip() ?: '127.0.0.1'
        );

        return response($result['pdf_binary'], 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="' . $result['filename'] . '"',
            'Content-Length' => strlen($result['pdf_binary']),
            'X-QR-Verification-Token' => $result['token'],
            'X-Document-Hash-SHA256' => $result['document_hash'],
            'Cache-Control' => 'no-cache, private',
        ]);
    }

    /**
     * Menghasilkan dan mengunduh PDF Lembar Disposisi Resmi berdasarkan ID dokumen Surat Masuk.
     */
    public function lembarPdfByDokumen(Request $request, string $dokumenId)
    {
        $result = $this->pdfService->generateFromDokumen(
            $request->user(),
            $dokumenId,
            $request->ip() ?: '127.0.0.1'
        );

        return response($result['pdf_binary'], 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="' . $result['filename'] . '"',
            'Content-Length' => strlen($result['pdf_binary']),
            'X-QR-Verification-Token' => $result['token'],
            'X-Document-Hash-SHA256' => $result['document_hash'],
            'Cache-Control' => 'no-cache, private',
        ]);
    }
}
