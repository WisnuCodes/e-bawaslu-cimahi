<?php

namespace App\Http\Controllers\Api\Rapat;

use App\Http\Controllers\Controller;
use App\Models\AgendaRapat;
use App\Models\PesertaRapat;
use App\Models\RapatActionItem;
use App\Services\RapatService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class RapatController extends Controller
{
    public function __construct(protected RapatService $rapatService)
    {
    }

    /**
     * Mengambil ringkasan counter rapat mendatang, berlangsung, butuh notulensi, & action items aktif.
     * Endpoint: GET /api/rapat/summary
     */
    public function summary(Request $request): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => $this->rapatService->getSummary($request->user()),
        ]);
    }

    /**
     * Mengambil daftar pegawai internal aktif untuk pilihan peserta, pimpinan rapat, notulis, & PIC.
     * Endpoint: GET /api/rapat/pegawai
     */
    public function pegawai(Request $request): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => $this->rapatService->getPegawaiOptions($request->user()),
        ]);
    }

    /**
     * Mengambil daftar agenda rapat beserta filter status, kategori, bulan/tahun, & pencarian.
     * Endpoint: GET /api/rapat
     */
    public function index(Request $request): JsonResponse
    {
        $result = $this->rapatService->getList($request->user(), [
            'status' => $request->query('status'),
            'kategori' => $request->query('kategori'),
            'sifat' => $request->query('sifat'),
            'bulan' => $request->query('bulan'),
            'tahun' => $request->query('tahun'),
            'disposisi_id' => $request->query('disposisi_id'),
            'surat_undangan_id' => $request->query('surat_undangan_id'),
            'search' => $request->query('search'),
        ]);

        return response()->json([
            'success' => true,
            'data' => $result['items'],
            'meta' => [
                'summary' => $result['summary'],
            ],
        ]);
    }

    /**
     * Membuat agenda rapat baru (mendukung tautan & prefill otomatis dari disposisi_id atau surat_undangan_id).
     * Endpoint: POST /api/rapat
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'disposisi_id' => ['nullable', 'uuid', 'exists:disposisi_surat,id'],
            'surat_undangan_id' => ['nullable', 'uuid', 'exists:surat_keluar_draft,draft_id'],
            'divisi_id' => ['nullable', 'uuid', 'exists:divisi,divisi_id'],
            'pimpinan_rapat_id' => ['nullable', 'uuid', 'exists:users,user_id'],
            'notulis_id' => ['nullable', 'uuid', 'exists:users,user_id'],
            'judul_rapat' => ['required_without_all:disposisi_id,surat_undangan_id', 'nullable', 'string', 'max:300'],
            'nomor_undangan' => ['nullable', 'string', 'max:120'],
            'kategori_rapat' => ['nullable', 'string', 'in:' . implode(',', AgendaRapat::KATEGORI_LIST)],
            'sifat' => ['nullable', 'string', 'in:' . implode(',', AgendaRapat::SIFAT_LIST)],
            'tanggal_rapat' => ['required_without:surat_undangan_id', 'nullable', 'date'],
            'waktu_mulai' => ['required_without:surat_undangan_id', 'nullable', 'string', 'max:10'],
            'waktu_selesai' => ['nullable', 'string', 'max:10'],
            'lokasi' => ['required_without:surat_undangan_id', 'nullable', 'string', 'max:255'],
            'tautan_daring' => ['nullable', 'string', 'max:500'],
            'agenda_pembahasan' => ['nullable', 'string'],
            'peserta_internal' => ['nullable', 'array'],
            'peserta_eksternal' => ['nullable', 'array'],
            'peserta_eksternal.*.nama_eksternal' => ['required_with:peserta_eksternal', 'string', 'max:150'],
            'peserta_eksternal.*.instansi_eksternal' => ['nullable', 'string', 'max:200'],
            'peserta_eksternal.*.jabatan_peserta' => ['nullable', 'string', 'max:150'],
            'peserta_eksternal.*.peran_rapat' => ['nullable', 'string', 'in:' . implode(',', PesertaRapat::PERAN_LIST)],
        ]);

        $result = $this->rapatService->createRapat(
            $request->user(),
            $validated,
            $request->ip() ?: '127.0.0.1'
        );

        return response()->json([
            'success' => true,
            'message' => 'Agenda rapat berhasil dibuat dan undangan peserta telah dicatat.',
            'data' => $result['rapat'],
            'meta' => $result['meta'],
        ], 201);
    }

    /**
     * Menampilkan detail lengkap agenda rapat beserta daftar peserta, E-Notulensi, & Action Items.
     * Endpoint: GET /api/rapat/{id}
     */
    public function show(Request $request, string $id): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => $this->rapatService->getDetail($request->user(), $id),
        ]);
    }

    /**
     * Memperbarui metadata agenda rapat.
     * Endpoint: PUT /api/rapat/{id}
     */
    public function update(Request $request, string $id): JsonResponse
    {
        $validated = $request->validate([
            'divisi_id' => ['sometimes', 'uuid', 'exists:divisi,divisi_id'],
            'pimpinan_rapat_id' => ['sometimes', 'nullable', 'uuid', 'exists:users,user_id'],
            'notulis_id' => ['sometimes', 'nullable', 'uuid', 'exists:users,user_id'],
            'judul_rapat' => ['sometimes', 'string', 'max:300'],
            'nomor_undangan' => ['sometimes', 'nullable', 'string', 'max:120'],
            'kategori_rapat' => ['sometimes', 'string', 'in:' . implode(',', AgendaRapat::KATEGORI_LIST)],
            'sifat' => ['sometimes', 'string', 'in:' . implode(',', AgendaRapat::SIFAT_LIST)],
            'tanggal_rapat' => ['sometimes', 'date'],
            'waktu_mulai' => ['sometimes', 'string', 'max:10'],
            'waktu_selesai' => ['sometimes', 'nullable', 'string', 'max:10'],
            'lokasi' => ['sometimes', 'string', 'max:255'],
            'tautan_daring' => ['sometimes', 'nullable', 'string', 'max:500'],
            'agenda_pembahasan' => ['sometimes', 'string'],
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Agenda rapat berhasil diperbarui.',
            'data' => $this->rapatService->updateRapat(
                $request->user(),
                $id,
                $validated,
                $request->ip() ?: '127.0.0.1'
            ),
        ]);
    }

    /**
     * Memperbarui status pelaksanaan rapat (BERLANGSUNG, SELESAI, atau DIBATALKAN).
     * Endpoint: PATCH /api/rapat/{id}/status
     */
    public function updateStatus(Request $request, string $id): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'string', 'in:' . implode(',', AgendaRapat::STATUS_LIST)],
            'catatan_pembatalan' => ['nullable', 'string', 'max:1000'],
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Status agenda rapat berhasil diperbarui.',
            'data' => $this->rapatService->updateStatus(
                $request->user(),
                $id,
                $validated['status'],
                $validated['catatan_pembatalan'] ?? null,
                $request->ip() ?: '127.0.0.1'
            ),
        ]);
    }

    /**
     * Menambahkan peserta internal atau eksternal pada agenda rapat.
     * Endpoint: POST /api/rapat/{id}/peserta
     */
    public function addPeserta(Request $request, string $id): JsonResponse
    {
        $validated = $request->validate([
            'user_id' => ['nullable', 'uuid', 'exists:users,user_id'],
            'nama_eksternal' => ['required_without:user_id', 'nullable', 'string', 'max:150'],
            'instansi_eksternal' => ['nullable', 'string', 'max:200'],
            'jabatan_peserta' => ['nullable', 'string', 'max:150'],
            'peran_rapat' => ['nullable', 'string', 'in:' . implode(',', PesertaRapat::PERAN_LIST)],
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Peserta rapat berhasil ditambahkan.',
            'data' => $this->rapatService->addPeserta(
                $request->user(),
                $id,
                $validated,
                $request->ip() ?: '127.0.0.1'
            ),
        ], 201);
    }

    /**
     * Menghapus peserta dari agenda rapat.
     * Endpoint: DELETE /api/rapat/{id}/peserta/{pesertaId}
     */
    public function removePeserta(Request $request, string $id, string $pesertaId): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Peserta rapat berhasil dihapus.',
            'data' => $this->rapatService->removePeserta(
                $request->user(),
                $id,
                $pesertaId,
                $request->ip() ?: '127.0.0.1'
            ),
        ]);
    }

    /**
     * Mencatat atau memperbarui kehadiran peserta rapat (konfirmasi mandiri atau oleh panitia/notulis).
     * Endpoint: PATCH /api/rapat/{id}/presensi
     */
    public function updatePresensi(Request $request, string $id): JsonResponse
    {
        $validated = $request->validate([
            'peserta_id' => ['nullable', 'uuid'],
            'status_kehadiran' => ['required', 'string', 'in:' . implode(',', PesertaRapat::STATUS_KEHADIRAN_LIST)],
            'catatan_kehadiran' => ['nullable', 'string', 'max:300'],
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Presensi kehadiran rapat berhasil diperbarui.',
            'data' => $this->rapatService->updatePresensi(
                $request->user(),
                $id,
                $validated,
                $request->ip() ?: '127.0.0.1'
            ),
        ]);
    }

    /**
     * Menyimpan atau memperbarui draft E-Notulensi rapat.
     * Endpoint: PUT /api/rapat/{id}/notulensi
     */
    public function saveNotulensi(Request $request, string $id): JsonResponse
    {
        $validated = $request->validate([
            'ringkasan_pembahasan' => ['required', 'string', 'min:5'],
            'keputusan_rapat' => ['required', 'string', 'min:5'],
            'catatan_tambahan' => ['nullable', 'string', 'max:2000'],
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Draft E-Notulensi berhasil disimpan.',
            'data' => $this->rapatService->saveNotulensi(
                $request->user(),
                $id,
                $validated,
                $request->ip() ?: '127.0.0.1'
            ),
        ]);
    }

    /**
     * Merender pratinjau PDF Notulensi & Daftar Hadir berkop dinas (mode DRAFT atau PDF ber-QR final).
     * Endpoint: GET /api/rapat/{id}/notulensi/preview-pdf
     */
    public function previewNotulensiPdf(Request $request, string $id): Response
    {
        $pdf = $this->rapatService->getNotulensiPreviewPdf($request->user(), $id);

        $headers = [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="' . $pdf['filename'] . '"',
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
        ];
        if (!empty($pdf['document_hash'])) {
            $headers['X-Document-SHA256'] = $pdf['document_hash'];
        }
        if (!empty($pdf['qr_token'])) {
            $headers['X-QR-Verification-Token'] = $pdf['qr_token'];
        }

        return response($pdf['pdf_binary'], 200, $headers);
    }

    /**
     * Mengunduh PDF Notulensi resmi terverifikasi QR SHA-256 utuh tanpa modifikasi biner.
     * Endpoint: GET /api/rapat/{id}/notulensi/download-signed
     */
    public function downloadSignedNotulensi(Request $request, string $id): BinaryFileResponse
    {
        $info = $this->rapatService->getNotulensiSignedDownloadInfo(
            $request->user(),
            $id,
            $request->ip() ?: '127.0.0.1'
        );

        return response()->download($info['full_path'], $info['filename'], [
            'Content-Type' => 'application/pdf',
            'X-Document-SHA256' => $info['document_hash'],
            'X-QR-Verification-Token' => $info['qr_token'],
        ]);
    }

    /**
     * Memfinalisasi & mengesahkan E-Notulensi menjadi arsip resmi bersegel QR-Code SHA-256.
     * Endpoint: POST /api/rapat/{id}/notulensi/finalisasi
     */
    public function finalisasiNotulensi(Request $request, string $id): JsonResponse
    {
        $validated = $request->validate([
            'ringkasan_pembahasan' => ['nullable', 'string'],
            'keputusan_rapat' => ['nullable', 'string'],
            'catatan_tambahan' => ['nullable', 'string', 'max:2000'],
            'auto_attach_disposisi' => ['nullable', 'boolean'],
        ]);

        $result = $this->rapatService->finalisasiNotulensi(
            $request->user(),
            $id,
            $validated,
            $request->ip() ?: '127.0.0.1'
        );

        return response()->json([
            'success' => true,
            'message' => 'Notulensi resmi berhasil difinalisasi, diarsipkan ke E-Arsip, dan disegel QR-Code SHA-256!',
            'data' => $result['rapat'],
            'meta' => $result['meta'],
        ]);
    }

    /**
     * Menambahkan action item tindak lanjut pada agenda rapat.
     * Endpoint: POST /api/rapat/{id}/action-items
     */
    public function addActionItem(Request $request, string $id): JsonResponse
    {
        $validated = $request->validate([
            'pic_user_id' => ['required', 'uuid', 'exists:users,user_id'],
            'uraian_tugas' => ['required', 'string', 'min:5'],
            'batas_waktu' => ['nullable', 'date'],
            'catatan_hasil' => ['nullable', 'string', 'max:2000'],
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Action item tindak lanjut berhasil ditambahkan.',
            'data' => $this->rapatService->addActionItem(
                $request->user(),
                $id,
                $validated,
                $request->ip() ?: '127.0.0.1'
            ),
        ], 201);
    }

    /**
     * Memperbarui status & catatan hasil action item rapat.
     * Endpoint: PATCH /api/rapat/{id}/action-items/{itemId}
     */
    public function updateActionItem(Request $request, string $id, string $itemId): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['sometimes', 'string', 'in:' . implode(',', RapatActionItem::STATUS_LIST)],
            'catatan_hasil' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'uraian_tugas' => ['sometimes', 'string', 'min:5'],
            'batas_waktu' => ['sometimes', 'nullable', 'date'],
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Progres action item berhasil diperbarui.',
            'data' => $this->rapatService->updateActionItem(
                $request->user(),
                $id,
                $itemId,
                $validated,
                $request->ip() ?: '127.0.0.1'
            ),
        ]);
    }

    /**
     * Menghapus action item dari agenda rapat.
     * Endpoint: DELETE /api/rapat/{id}/action-items/{itemId}
     */
    public function deleteActionItem(Request $request, string $id, string $itemId): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Action item berhasil dihapus.',
            'data' => $this->rapatService->deleteActionItem(
                $request->user(),
                $id,
                $itemId,
                $request->ip() ?: '127.0.0.1'
            ),
        ]);
    }
}
