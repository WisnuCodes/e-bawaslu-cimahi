<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Arsip;
use App\Models\AuditLog;
use App\Models\QrVerifikasiDokumen;
use App\Services\WatermarkService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class DigitalSignController extends Controller
{
    // Kategori dokumen persuratan yang memenuhi syarat pengesahan QR-Code Kriptografis
    protected const SIGNABLE_KATEGORI = [
        'surat keluar',
        'surat_keluar',
        'surat keputusan',
        'surat_keputusan',
        'nota dinas',
        'nota_dinas',
        'lembar disposisi',
        'lembar_disposisi',
    ];

    protected WatermarkService $watermarkService;

    public function __construct(WatermarkService $watermarkService)
    {
        $this->watermarkService = $watermarkService;
    }

    /**
     * Membubuhkan QR-Code kriptografis + footer pengesahan pada PDF surat resmi,
     * menghitung sidik jari SHA-256 (64 karakter hex), dan menyimpannya ke database.
     * Endpoint: POST /api/arsip/{id}/sign-qr (Khusus Pimpinan / Admin / Super Admin)
     */
    public function signQr(Request $request, string $id): JsonResponse
    {
        $user = $request->user();

        // Validasi RBAC: hanya Pimpinan (Ketua/Koordinator Sekretariat), Admin, atau Super Admin
        if (!$user || !$user->canSignQrDocument()) {
            return response()->json([
                'success' => false,
                'message' => 'Akses ditolak: Hanya Pimpinan (Ketua/Koordinator Sekretariat) atau Super Admin yang berwenang melakukan pengesahan QR-Code.',
            ], 403);
        }

        $arsip = Arsip::with(['divisi', 'signedBy'])->findOrFail($id);

        // Validasi kategori surat yang diizinkan untuk pengesahan QR-Code
        $kategoriNormalized = strtolower(trim((string) $arsip->kategori));
        if (!in_array($kategoriNormalized, self::SIGNABLE_KATEGORI, true)) {
            return response()->json([
                'success' => false,
                'message' => 'Pengesahan QR-Code hanya berlaku untuk kategori Surat Keluar, Surat Keputusan, Nota Dinas, atau Lembar Disposisi.',
            ], 422);
        }

        // Validasi keberadaan dan format berkas PDF
        if (!$arsip->file_path || !Storage::disk('public')->exists($arsip->file_path)) {
            return response()->json([
                'success' => false,
                'message' => 'Berkas dokumen asli tidak ditemukan di server penyimpanan.',
            ], 404);
        }

        $sourcePath = Storage::disk('public')->path($arsip->file_path);
        $extension = strtolower(pathinfo($arsip->file_path, PATHINFO_EXTENSION));
        if ($extension !== 'pdf') {
            return response()->json([
                'success' => false,
                'message' => 'Pengesahan QR-Code kriptografis hanya mendukung berkas berformat PDF (.pdf).',
            ], 422);
        }

        // Validasi batas ukuran berkas maksimal 10 MB sesuai SRS
        $fileSize = @filesize($sourcePath);
        if ($fileSize !== false && $fileSize > 10 * 1024 * 1024) {
            return response()->json([
                'success' => false,
                'message' => 'Ukuran berkas PDF melebihi batas maksimal 10 MB untuk proses stamping QR-Code.',
            ], 422);
        }

        // Bangkitkan token acak kriptografis UUID v4 (anti-enumeration)
        $qrToken = (string) Str::uuid();
        $frontendBase = rtrim((string) config('app.frontend_url', 'http://localhost:4200'), '/');
        $verifyUrl = $frontendBase . '/verify-doc/' . $qrToken;

        $now = Carbon::now();
        $signedAtWib = $now->copy()->timezone('Asia/Jakarta')->format('d/m/Y H:i:s') . ' WIB';

        // Jalankan proses stamping visual QR-Code + kalkulasi hash SHA-256 pada WatermarkService
        try {
            $stampResult = $this->watermarkService->applyCryptographicQrStamp($sourcePath, $verifyUrl, [
                'no_surat' => (string) ($arsip->no_surat ?: '-'),
                'kategori' => (string) ($arsip->kategori ?: 'Surat Resmi'),
                'signed_by_name' => $user->getDisplayName(),
                'signed_by_role' => (string) $user->role,
                'signed_at_wib' => $signedAtWib,
                'token' => $qrToken,
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }

        $signedRelativePath = 'arsip/signed/' . $arsip->id . '_' . $qrToken . '.pdf';
        Storage::disk('public')->put($signedRelativePath, $stampResult['pdf_binary']);

        $documentHash = $stampResult['document_hash'];
        $ip = $request->ip() ?: '127.0.0.1';

        // Simpan metadata pengesahan ke arsip_dokumen, qr_verifikasi_dokumen, dan audit_log_trail secara atomik
        DB::transaction(function () use ($arsip, $user, $qrToken, $documentHash, $signedRelativePath, $now, $ip) {
            // Nonaktifkan token QR lama milik arsip ini bila pernah disahkan ulang
            QrVerifikasiDokumen::where('arsip_id', $arsip->id)
                ->where('jenis_dokumen', '!=', 'Lembar Disposisi')
                ->where('is_active', true)
                ->update(['is_active' => false]);

            $arsip->update([
                'document_hash' => $documentHash,
                'qr_verification_token' => $qrToken,
                'signed_at' => $now,
                'signed_by_id' => $user->user_id,
                'signed_file_url' => $signedRelativePath,
                'is_locked' => true, // Kunci dokumen setelah disahkan agar tidak direvisi sembarangan
            ]);

            QrVerifikasiDokumen::create([
                'id' => (string) Str::uuid(),
                'arsip_id' => $arsip->id,
                'jenis_dokumen' => (string) $arsip->kategori,
                'qr_verification_token' => $qrToken,
                'document_hash' => $documentHash,
                'signed_file_path' => $signedRelativePath,
                'signed_by_id' => $user->user_id,
                'signed_at' => $now,
                'verified_count' => 0,
                'is_active' => true,
                'metadata' => [
                    'no_surat' => $arsip->no_surat,
                    'perihal' => $arsip->perihal,
                    'tgl_surat' => $arsip->tgl_surat,
                    'kategori' => $arsip->kategori,
                    'klasifikasi' => $arsip->klasifikasi,
                    'pengirim' => $arsip->pengirim,
                    'divisi' => $arsip->divisi?->nama_divisi,
                ],
            ]);

            AuditLog::create([
                'log_id' => (string) Str::uuid(),
                'actor_id' => $user->user_id,
                'action' => 'SIGN_QR_ARSIP',
                'target_entity' => 'arsip:' . $arsip->id,
                'ip_address' => $ip,
                'reason' => sprintf(
                    'Pengesahan elektronik QR-Code & SHA-256 pada dokumen %s (Token: %s, Hash: %s...)',
                    $arsip->no_surat,
                    $qrToken,
                    substr($documentHash, 0, 16)
                ),
                'timestamp' => $now,
            ]);
        });

        $arsip->refresh()->load('signedBy');

        return response()->json([
            'success' => true,
            'message' => 'Dokumen berhasil disahkan dengan QR-Code Kriptografis (SHA-256) dan dikunci untuk menjaga integritas.',
            'data' => [
                'arsip_id' => $arsip->id,
                'no_surat' => $arsip->no_surat,
                'perihal' => $arsip->perihal,
                'kategori' => $arsip->kategori,
                'qr_verification_token' => $arsip->qr_verification_token,
                'document_hash' => $arsip->document_hash,
                'verify_url' => $verifyUrl,
                'signed_at' => $arsip->signed_at?->toIso8601String(),
                'signed_at_wib' => $signedAtWib,
                'signed_file_url' => $arsip->signed_file_url,
                'signed_by' => [
                    'user_id' => $user->user_id,
                    'name' => $user->getDisplayName(),
                    'role' => $user->role,
                ],
                'page_count' => $stampResult['page_count'],
            ],
        ], 200);
    }

    /**
     * Mengunduh berkas PDF hasil stamping QR-Code (utuh tanpa modifikasi ulang)
     * sehingga hash SHA-256 berkas 100% identik dengan nilai di database untuk verifikasi publik & Tamper Check.
     * Endpoint: GET /api/arsip/{id}/download-signed
     */
    public function downloadSignedPdf(Request $request, string $id)
    {
        $arsip = Arsip::findOrFail($id);

        if (!$arsip->signed_file_url || !Storage::disk('public')->exists($arsip->signed_file_url)) {
            return response()->json([
                'success' => false,
                'message' => 'Dokumen ini belum memiliki berkas PDF ter-stamping QR-Code.',
            ], 404);
        }

        $user = $request->user();
        try {
            AuditLog::create([
                'log_id' => (string) Str::uuid(),
                'actor_id' => $user?->user_id,
                'action' => 'DOWNLOAD_ARSIP',
                'target_entity' => 'arsip:' . $arsip->id,
                'ip_address' => $request->ip() ?: '127.0.0.1',
                'reason' => 'Unduh PDF terverifikasi QR-Code (SHA-256): ' . $arsip->no_surat,
                'timestamp' => Carbon::now(),
            ]);
        } catch (\Throwable $e) {
            Log::warning('Gagal mencatat audit unduh signed PDF: ' . $e->getMessage());
        }

        $fullPath = Storage::disk('public')->path($arsip->signed_file_url);
        $cleanNo = preg_replace('/[^A-Za-z0-9_-]/', '_', (string) ($arsip->no_surat ?: $arsip->id));
        $fileName = "TERVERIFIKASI_QR_{$cleanNo}.pdf";

        return response()->download($fullPath, $fileName, [
            'Content-Type' => 'application/pdf',
            'X-Document-Hash-SHA256' => (string) $arsip->document_hash,
            'X-QR-Verification-Token' => (string) $arsip->qr_verification_token,
            'Cache-Control' => 'no-cache, private',
        ]);
    }

    /**
     * Endpoint Publik Verifikasi Keaslian Dokumen berdasarkan Token QR-Code (Tanpa Login + Rate Limit).
     * Endpoint: GET /api/verify-doc/{token}
     */
    public function verifyPublic(Request $request, string $token): JsonResponse
    {
        $tokenClean = trim($token);
        if ($tokenClean === '' || strlen($tokenClean) > 64) {
            return response()->json([
                'success' => false,
                'valid' => false,
                'status' => 'INVALID',
                'message' => 'Format token verifikasi QR-Code tidak valid.',
            ], 404);
        }

        $resolved = $this->resolveVerificationRecord($tokenClean);

        if (!$resolved) {
            // Rekam percobaan verifikasi token tidak valid ke audit_log_trail secara aman
            $this->recordPublicAuditLog(
                'VERIFY_QR_PUBLIC',
                'qr:' . $tokenClean,
                $request->ip() ?: '127.0.0.1',
                sprintf('Verifikasi QR publik TIDAK VALID — token tidak terdaftar: %s', $tokenClean)
            );

            return response()->json([
                'success' => false,
                'valid' => false,
                'status' => 'INVALID',
                'message' => 'Dokumen tidak terdaftar atau token verifikasi QR-Code tidak valid pada sistem Bawaslu Kota Cimahi.',
            ], 404);
        }

        /** @var QrVerifikasiDokumen|null $qrRecord */
        $qrRecord = $resolved['qr_record'];
        /** @var Arsip|null $arsip */
        $arsip = $resolved['arsip'];

        // Perbarui penghitung verifikasi publik secara aman
        if ($qrRecord) {
            $qrRecord->increment('verified_count');
            $qrRecord->update(['last_verified_at' => Carbon::now()]);
            $qrRecord->refresh();
        }

        $meta = $qrRecord?->metadata ?? [];
        $signer = $qrRecord?->penandatangan ?? $arsip?->signedBy;
        $signedAt = $qrRecord?->signed_at ?? $arsip?->signed_at;
        $noSurat = $arsip?->no_surat ?? ($meta['no_surat'] ?? '-');
        $jenisDokumen = $qrRecord?->jenis_dokumen ?? $arsip?->kategori ?? 'Dokumen Dinas';

        // Rekam aktivitas verifikasi QR publik ke audit_log_trail secara immutable
        $this->recordPublicAuditLog(
            'VERIFY_QR_PUBLIC',
            $arsip ? ('arsip:' . $arsip->id) : ('qr:' . $tokenClean),
            $request->ip() ?: '127.0.0.1',
            sprintf('Verifikasi QR publik VALID (%s) untuk surat %s [Token: %s]', $jenisDokumen, $noSurat, $tokenClean)
        );

        return response()->json([
            'success' => true,
            'valid' => true,
            'status' => 'VERIFIED',
            'message' => 'Dokumen Asli & Terverifikasi secara kriptografis pada sistem resmi Bawaslu Kota Cimahi.',
            'data' => [
                'qr_verification_token' => $tokenClean,
                'document_hash' => $resolved['document_hash'],
                'jenis_dokumen' => $qrRecord?->jenis_dokumen ?? $arsip?->kategori ?? 'Dokumen Dinas',
                'no_surat' => $arsip?->no_surat ?? ($meta['no_surat'] ?? '-'),
                'perihal' => $arsip?->perihal ?? ($meta['perihal'] ?? '-'),
                'tgl_surat' => $arsip?->tgl_surat ?? ($meta['tgl_surat'] ?? null),
                'kategori' => $arsip?->kategori ?? ($meta['kategori'] ?? $qrRecord?->jenis_dokumen ?? '-'),
                'klasifikasi' => $arsip?->klasifikasi ?? ($meta['klasifikasi'] ?? 'Biasa'),
                'pengirim' => $arsip?->pengirim ?? ($meta['pengirim'] ?? null),
                'divisi' => $arsip?->divisi?->nama_divisi ?? ($meta['divisi'] ?? 'Bawaslu Kota Cimahi'),
                'signed_by_name' => $signer ? $signer->getDisplayName() : 'Pejabat Bawaslu Kota Cimahi',
                'signed_by_role' => $signer?->role ?? 'Pimpinan Bawaslu Kota Cimahi',
                'signed_at' => $signedAt?->toIso8601String(),
                'signed_at_wib' => $signedAt
                    ? $signedAt->copy()->timezone('Asia/Jakarta')->format('d/m/Y H:i:s') . ' WIB'
                    : '-',
                'verified_count' => $qrRecord?->verified_count ?? 1,
                'last_verified_at' => $qrRecord?->last_verified_at?->toIso8601String(),
                'instansi' => 'Badan Pengawas Pemilihan Umum (Bawaslu) Kota Cimahi',
                'algoritma_hash' => 'SHA-256 (64-hex)',
            ],
        ], 200);
    }

    /**
     * Endpoint Publik Uji Keutuhan File PDF Mandiri (SHA-256 Tamper Check, Tanpa Login + Rate Limit).
     * Endpoint: POST /api/verify-doc/{token}/check-pdf
     */
    public function checkPdfIntegrity(Request $request, string $token): JsonResponse
    {
        $tokenClean = trim($token);
        $resolved = $this->resolveVerificationRecord($tokenClean);

        if (!$resolved) {
            return response()->json([
                'success' => false,
                'valid' => false,
                'message' => 'Token verifikasi dokumen tidak ditemukan di basis data Bawaslu Kota Cimahi.',
            ], 404);
        }

        $request->validate([
            'file_pdf' => ['required', 'file', 'mimes:pdf', 'max:10240'],
        ], [
            'file_pdf.required' => 'Berkas PDF wajib diunggah untuk pengujian integritas SHA-256.',
            'file_pdf.mimes' => 'Berkas uji keutuhan harus berformat PDF (.pdf).',
            'file_pdf.max' => 'Ukuran berkas PDF maksimal 10 MB.',
        ]);

        $uploadedFile = $request->file('file_pdf');
        $uploadedHash = hash_file('sha256', $uploadedFile->getRealPath());
        $expectedHash = strtolower((string) $resolved['document_hash']);

        // Gunakan perbandingan constant-time untuk membandingkan sidik jari kriptografis
        $isIdentical = $uploadedHash !== false && hash_equals($expectedHash, strtolower($uploadedHash));

        $arsip = $resolved['arsip'];
        $qrRecord = $resolved['qr_record'];
        $noSurat = $arsip?->no_surat ?? ($qrRecord?->metadata['no_surat'] ?? '-');

        // Rekam hasil uji integritas SHA-256 (Tamper Check) ke audit_log_trail
        $this->recordPublicAuditLog(
            'TAMPER_CHECK_PDF',
            $arsip ? ('arsip:' . $arsip->id) : ('qr:' . $tokenClean),
            $request->ip() ?: '127.0.0.1',
            sprintf(
                'Uji keutuhan PDF (SHA-256) surat %s: %s [Berkas: %s]',
                $noSurat,
                $isIdentical ? 'IDENTIK (100% UTUH)' : 'TERINDIKASI MODIFIKASI',
                $uploadedFile->getClientOriginalName()
            )
        );

        return response()->json([
            'success' => true,
            'data' => [
                'is_authentic' => $isIdentical,
                'tamper_status' => $isIdentical ? 'IDENTIK' : 'TERINDIKASI_MODIFIKASI',
                'message' => $isIdentical
                    ? '100% IDENTIK & UTUH — Sidik jari SHA-256 berkas PDF cocok sempurna dengan dokumen asli resmi Bawaslu Kota Cimahi.'
                    : 'TERINDIKASI MODIFIKASI / RUSAK — Sidik jari SHA-256 berkas PDF berbeda dengan arsip resmi! Berkas telah mengalami perubahan setelah pengesahan.',
                'expected_hash' => $expectedHash,
                'uploaded_hash' => $uploadedHash ?: '',
                'file_name' => $uploadedFile->getClientOriginalName(),
                'file_size' => $uploadedFile->getSize(),
                'checked_at' => Carbon::now()->toIso8601String(),
            ],
        ], 200);
    }

    /**
     * Mencari rekaman verifikasi QR-Code secara cepat melalui indeks unik qr_verification_token.
     *
     * @return array{qr_record: ?QrVerifikasiDokumen, arsip: ?Arsip, document_hash: string}|null
     */
    protected function resolveVerificationRecord(string $token): ?array
    {
        $qrRecord = QrVerifikasiDokumen::with(['arsip.divisi', 'arsip.signedBy', 'penandatangan'])
            ->where('qr_verification_token', $token)
            ->where('is_active', true)
            ->first();

        if ($qrRecord) {
            return [
                'qr_record' => $qrRecord,
                'arsip' => $qrRecord->arsip,
                'document_hash' => (string) $qrRecord->document_hash,
            ];
        }

        // Fallback lookup langsung ke kolom qr_verification_token pada arsip_dokumen
        $arsip = Arsip::with(['divisi', 'signedBy'])
            ->where('qr_verification_token', $token)
            ->first();

        if ($arsip && $arsip->document_hash) {
            return [
                'qr_record' => null,
                'arsip' => $arsip,
                'document_hash' => (string) $arsip->document_hash,
            ];
        }

        return null;
    }

    /**
     * Mencatat aktivitas portal verifikasi publik (tanpa login) ke tabel audit_log_trail secara aman.
     */
    protected function recordPublicAuditLog(string $action, string $targetEntity, string $ip, string $reason): void
    {
        try {
            AuditLog::create([
                'log_id' => (string) Str::uuid(),
                'actor_id' => null,
                'action' => $action,
                'target_entity' => substr($targetEntity, 0, 100),
                'ip_address' => $ip,
                'reason' => $reason,
                'timestamp' => Carbon::now(),
            ]);
        } catch (\Throwable $e) {
            Log::warning("Gagal mencatat audit_log_trail [{$action}]: " . $e->getMessage());
        }
    }
}
