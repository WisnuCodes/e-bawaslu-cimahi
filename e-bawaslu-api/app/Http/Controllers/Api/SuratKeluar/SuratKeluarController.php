<?php

namespace App\Http\Controllers\Api\SuratKeluar;

use App\Http\Controllers\Controller;
use App\Http\Requests\SuratKeluar\StoreKodeKlasifikasiRequest;
use App\Http\Requests\SuratKeluar\StoreSuratKeluarDraftRequest;
use App\Http\Requests\SuratKeluar\UpdateSuratKeluarDraftRequest;
use App\Models\KodeKlasifikasiSurat;
use App\Models\SuratKeluarDraft;
use App\Services\NomorSuratService;
use App\Services\SuratKeluarService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SuratKeluarController extends Controller
{
    protected SuratKeluarService $suratKeluarService;
    protected NomorSuratService $nomorSuratService;

    public function __construct(
        SuratKeluarService $suratKeluarService,
        NomorSuratService $nomorSuratService
    ) {
        $this->suratKeluarService = $suratKeluarService;
        $this->nomorSuratService = $nomorSuratService;
    }

    /**
     * Mengambil daftar master kode klasifikasi surat Perbawaslu No. 11/2020.
     * Endpoint: GET /api/surat-keluar/klasifikasi
     */
    public function klasifikasi(Request $request): JsonResponse
    {
        $activeOnly = filter_var($request->query('active_only', false), FILTER_VALIDATE_BOOLEAN);

        return response()->json([
            'success' => true,
            'data' => $this->suratKeluarService->getKlasifikasiList($activeOnly),
        ]);
    }

    /**
     * Menambahkan master kode klasifikasi baru (khusus Super Admin).
     * Endpoint: POST /api/surat-keluar/klasifikasi
     */
    public function storeKlasifikasi(StoreKodeKlasifikasiRequest $request): JsonResponse
    {
        $created = $this->suratKeluarService->storeKlasifikasi(
            $request->user(),
            $request->validated(),
            $request->ip() ?: '127.0.0.1'
        );

        return response()->json([
            'success' => true,
            'message' => 'Kode klasifikasi surat Perbawaslu berhasil ditambahkan.',
            'data' => $created,
        ], 201);
    }

    /**
     * Mengambil daftar calon reviewer paraf (Kordiv, Koorsek, Ketua) & daftar pegawai untuk Surat Tugas.
     * Endpoint: GET /api/surat-keluar/reviewers
     */
    public function reviewers(Request $request): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => $this->suratKeluarService->getReviewersAndStaff($request->user()),
        ]);
    }

    /**
     * Mengambil ringkasan counter antrean paraf & badge Sidebar/Dashboard.
     * Endpoint: GET /api/surat-keluar/summary
     */
    public function summary(Request $request): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => $this->suratKeluarService->getSummary($request->user()),
        ]);
    }

    /**
     * Menghasilkan pratinjau format Nomor Surat Otomatis Perbawaslu tanpa mengubah counter database.
     * Endpoint: GET /api/surat-keluar/preview-nomor
     */
    public function previewNomor(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'klasifikasi_id' => ['required', 'uuid', 'exists:kode_klasifikasi_surat,id'],
            'jenis_naskah' => ['required', 'string', 'in:' . implode(',', SuratKeluarDraft::JENIS_LIST)],
            'tanggal_surat' => ['nullable', 'date'],
        ]);

        $klasifikasi = KodeKlasifikasiSurat::findOrFail($validated['klasifikasi_id']);
        $preview = $this->nomorSuratService->previewFormat(
            $klasifikasi,
            $validated['jenis_naskah'],
            $validated['tanggal_surat'] ?? null
        );

        return response()->json([
            'success' => true,
            'data' => $preview,
        ]);
    }

    /**
     * Mengambil daftar draft surat keluar sesuai tab & filter yang dipilih.
     * Endpoint: GET /api/surat-keluar
     */
    public function index(Request $request): JsonResponse
    {
        $result = $this->suratKeluarService->getList($request->user(), [
            'tab' => $request->query('tab', 'all'),
            'jenis_naskah' => $request->query('jenis_naskah'),
            'sifat' => $request->query('sifat'),
            'status' => $request->query('status'),
            'disposisi_id' => $request->query('disposisi_id'),
            'search' => $request->query('search'),
        ]);

        return response()->json([
            'success' => true,
            'data' => $result['items'],
            'meta' => [
                'tab' => $result['tab'],
                'summary' => $result['summary'],
            ],
        ]);
    }

    /**
     * Membuat draft surat keluar baru.
     * Endpoint: POST /api/surat-keluar
     */
    public function store(StoreSuratKeluarDraftRequest $request): JsonResponse
    {
        $draft = $this->suratKeluarService->createDraft(
            $request->user(),
            $request->validated(),
            $request->ip() ?: '127.0.0.1'
        );

        return response()->json([
            'success' => true,
            'message' => 'Draft naskah dinas keluar berhasil disimpan.',
            'data' => $draft,
        ], 201);
    }

    /**
     * Menampilkan detail lengkap satu draft surat keluar beserta stepper & riwayat paraf.
     * Endpoint: GET /api/surat-keluar/{id}
     */
    public function show(Request $request, string $id): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => $this->suratKeluarService->getDetail($request->user(), $id),
        ]);
    }

    /**
     * Memperbarui konten draft (khusus pembuat / Super Admin saat status DRAFT atau PERLU_REVISI).
     * Endpoint: PUT /api/surat-keluar/{id}
     */
    public function update(UpdateSuratKeluarDraftRequest $request, string $id): JsonResponse
    {
        $draft = $this->suratKeluarService->updateDraft(
            $request->user(),
            $id,
            $request->validated(),
            $request->ip() ?: '127.0.0.1'
        );

        return response()->json([
            'success' => true,
            'message' => 'Perubahan draft surat keluar berhasil disimpan.',
            'data' => $draft,
        ]);
    }

    /**
     * Mengajukan draft surat keluar ke jenjang paraf berikutnya.
     * Endpoint: POST /api/surat-keluar/{id}/ajukan
     */
    public function ajukan(Request $request, string $id): JsonResponse
    {
        $validated = $request->validate([
            'reviewer_id' => ['nullable', 'uuid', 'exists:users,user_id'],
            'catatan' => ['nullable', 'string', 'max:1000'],
        ]);

        $result = $this->suratKeluarService->ajukanParaf(
            $request->user(),
            $id,
            $validated,
            $request->ip() ?: '127.0.0.1'
        );

        return response()->json([
            'success' => true,
            'message' => 'Draft surat keluar berhasil diajukan ke jenjang paraf berikutnya.',
            'data' => $result['draft'],
            'meta' => $result['meta'],
        ]);
    }

    /**
     * Memaraf & meneruskan draft pada tahap Kordiv atau Koordinator Sekretariat.
     * Endpoint: POST /api/surat-keluar/{id}/paraf
     */
    public function paraf(Request $request, string $id): JsonResponse
    {
        $validated = $request->validate([
            'next_reviewer_id' => ['nullable', 'uuid', 'exists:users,user_id'],
            'catatan' => ['nullable', 'string', 'max:1000'],
        ]);

        $result = $this->suratKeluarService->parafDraft(
            $request->user(),
            $id,
            $validated,
            $request->ip() ?: '127.0.0.1'
        );

        return response()->json([
            'success' => true,
            'message' => 'Draft surat berhasil diparaf dan diteruskan ke jenjang berikutnya.',
            'data' => $result['draft'],
            'meta' => $result['meta'],
        ]);
    }

    /**
     * Mengembalikan draft kepada pembuat untuk direvisi dengan catatan wajib.
     * Endpoint: POST /api/surat-keluar/{id}/revisi
     */
    public function revisi(Request $request, string $id): JsonResponse
    {
        $validated = $request->validate([
            'catatan' => ['required', 'string', 'min:5', 'max:2000'],
        ], [
            'catatan.required' => 'Catatan revisi wajib diisi agar pembuat mengetahui bagian yang perlu diperbaiki.',
            'catatan.min' => 'Catatan revisi minimal 5 karakter.',
        ]);

        $result = $this->suratKeluarService->kembalikanRevisi(
            $request->user(),
            $id,
            $validated['catatan'],
            $request->ip() ?: '127.0.0.1'
        );

        return response()->json([
            'success' => true,
            'message' => 'Draft surat telah dikembalikan kepada pembuat dengan catatan revisi.',
            'data' => $result['draft'],
            'meta' => $result['meta'],
        ]);
    }

    /**
     * Persetujuan final Ketua Bawaslu: generate nomor otomatis, PDF resmi, auto-arsip, & auto-QR SHA-256.
     * Endpoint: POST /api/surat-keluar/{id}/terbitkan
     */
    public function terbitkan(Request $request, string $id): JsonResponse
    {
        $validated = $request->validate([
            'catatan' => ['nullable', 'string', 'max:1000'],
        ]);

        $result = $this->suratKeluarService->terbitkanSurat(
            $request->user(),
            $id,
            $validated,
            $request->ip() ?: '127.0.0.1'
        );

        return response()->json([
            'success' => true,
            'message' => sprintf(
                'Surat keluar resmi berhasil diterbitkan dengan nomor %s, diarsipkan, dan disegel QR-Code SHA-256!',
                $result['meta']['nomor_surat_resmi'] ?? '-'
            ),
            'data' => $result['draft'],
            'meta' => $result['meta'],
        ]);
    }

    /**
     * Membatalkan draft surat keluar dengan alasan wajib.
     * Endpoint: POST /api/surat-keluar/{id}/batalkan
     */
    public function batalkan(Request $request, string $id): JsonResponse
    {
        $validated = $request->validate([
            'alasan' => ['required', 'string', 'min:5', 'max:1000'],
        ], [
            'alasan.required' => 'Alasan pembatalan draft wajib diisi.',
            'alasan.min' => 'Alasan pembatalan minimal 5 karakter.',
        ]);

        $draft = $this->suratKeluarService->batalkanDraft(
            $request->user(),
            $id,
            $validated['alasan'],
            $request->ip() ?: '127.0.0.1'
        );

        return response()->json([
            'success' => true,
            'message' => 'Draft surat keluar berhasil dibatalkan.',
            'data' => $draft,
        ]);
    }

    /**
     * Mengembalikan pratinjau PDF draft (atau PDF final ber-QR jika sudah terbit) secara inline.
     * Endpoint: GET /api/surat-keluar/{id}/preview-pdf
     */
    public function previewPdf(Request $request, string $id)
    {
        $result = $this->suratKeluarService->getPreviewPdf($request->user(), $id);

        $headers = [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="' . $result['filename'] . '"',
            'Content-Length' => strlen($result['pdf_binary']),
            'Cache-Control' => 'no-cache, private',
        ];
        if (!empty($result['document_hash'])) {
            $headers['X-Document-Hash-SHA256'] = $result['document_hash'];
        }
        if (!empty($result['qr_token'])) {
            $headers['X-QR-Verification-Token'] = $result['qr_token'];
        }

        return response($result['pdf_binary'], 200, $headers);
    }

    /**
     * Mengunduh berkas PDF final terverifikasi QR-Code secara utuh untuk verifikasi SHA-256 Tamper Check.
     * Endpoint: GET /api/surat-keluar/{id}/download-signed
     */
    public function downloadSigned(Request $request, string $id)
    {
        $info = $this->suratKeluarService->getSignedDownloadInfo(
            $request->user(),
            $id,
            $request->ip() ?: '127.0.0.1'
        );

        return response()->download($info['full_path'], $info['filename'], [
            'Content-Type' => 'application/pdf',
            'X-Document-Hash-SHA256' => $info['document_hash'],
            'X-QR-Verification-Token' => $info['qr_token'],
            'Cache-Control' => 'no-cache, private',
        ]);
    }
}
