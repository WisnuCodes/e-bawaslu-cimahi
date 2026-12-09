<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\WFH\PresensiController;
use App\Http\Controllers\Api\WFH\WorklogController;

use App\Http\Controllers\Api\Arsip\ArsipController;
use App\Http\Controllers\Api\DigitalSignController;
use App\Http\Controllers\Api\Disposisi\DisposisiController;
use App\Http\Controllers\Api\Rapat\RapatController;
use App\Http\Controllers\Api\SuratKeluar\SuratKeluarController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\MasterDataController;
use App\Http\Controllers\Api\C1\C1Controller;
use App\Http\Controllers\Api\AuditLogController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Api\SaksiController;
use App\Http\Controllers\Api\Whatsapp\WhatsappController;
use App\Http\Controllers\Api\TahapanController;
use App\Http\Controllers\Api\LhpController;
use App\Http\Controllers\Api\P2H\LhppController;
use App\Http\Controllers\Api\UserController;

// Auth Routes (MOCK SSO Keycloak) with Rate Limiting (5 requests per minute)
Route::middleware('throttle:5,1')->group(function () {
    Route::post('/login', [AuthController::class, 'login']);
    Route::post('/verify-mfa', [AuthController::class, 'verifyMfa']);
});

// Endpoint Publik Verifikasi Keaslian Dokumen QR-Code (Tanpa Login + Rate Limiting 60 req/menit)
Route::middleware('throttle:60,1')->prefix('verify-doc')->group(function () {
    Route::get('/{token}', [DigitalSignController::class, 'verifyPublic']);
    Route::post('/{token}/check-pdf', [DigitalSignController::class, 'checkPdfIntegrity']);
});

// Protected API Routes
Route::middleware('auth:api')->group(function () {
    Route::get('/me', fn (Request $request) => response()->json(['data' => $request->user()]));
    Route::post('/logout', [AuthController::class, 'logout']);

    // Master Data Routes
    Route::prefix('master')->group(function () {
        Route::get('/wilayah-tps', [MasterDataController::class, 'wilayahTps']);
        Route::get('/divisi', [MasterDataController::class, 'getDivisi']);
        Route::post('/divisi', [MasterDataController::class, 'storeDivisi']);
        Route::put('/divisi/{id}', [MasterDataController::class, 'updateDivisi']);
        Route::delete('/divisi/{id}', [MasterDataController::class, 'destroyDivisi']);
        Route::get('/tps', [MasterDataController::class, 'getTps']);
    });

    // User Management Routes
    Route::prefix('users')->group(function () {
        Route::get('/', [UserController::class, 'index']);
        Route::post('/', [UserController::class, 'store']);
        Route::get('/{id}', [UserController::class, 'show']);
        Route::put('/{id}', [UserController::class, 'update']);
        Route::delete('/{id}', [UserController::class, 'destroy']);
    });

    // WFH Module Routes
    Route::prefix('wfh')->group(function () {
        Route::get('/presensi/status-hari-ini', [PresensiController::class, 'statusHariIni']);
        Route::get('/presensi', [PresensiController::class, 'index']);
        Route::post('/presensi/check-in', [PresensiController::class, 'checkIn']);
        Route::post('/presensi/check-out', [PresensiController::class, 'checkOut']);
        Route::post('/izin', [PresensiController::class, 'submitIzin']);

        Route::get('/worklog', [WorklogController::class, 'index']);
        Route::post('/checkin', [PresensiController::class, 'checkIn']);
        Route::post('/checkout', [PresensiController::class, 'checkOut']);
        Route::put('/presensi/{id}', [PresensiController::class, 'update']);
        Route::delete('/presensi/{id}', [PresensiController::class, 'destroy']);
        
        // Worklog Routes
        Route::get('/worklogs', [WorklogController::class, 'index']);
        Route::post('/worklogs', [WorklogController::class, 'store']);
        Route::post('/worklogs/{id}/approve', [WorklogController::class, 'approve']);
        Route::post('/worklogs/{id}', [WorklogController::class, 'update']);
        Route::delete('/worklogs/{id}', [WorklogController::class, 'destroy']);
    });

    // Arsip Module Routes
    Route::prefix('arsip')->group(function () {
        Route::get('/', [ArsipController::class, 'index']);
        Route::get('/search', [ArsipController::class, 'search']); // Mock Elasticsearch
        Route::get('/logs', [ArsipController::class, 'logs']); // Audit Logs for Arsip
        Route::post('/', [ArsipController::class, 'store']);
        Route::post('/{id}/revisi', [ArsipController::class, 'uploadRevisi']);
        Route::get('/{id}/versions', [ArsipController::class, 'getVersions']);
        Route::get('/{id}/preview', [ArsipController::class, 'preview']); // Pratinjau Dokumen Digital Inline
        Route::get('/{id}/download', [ArsipController::class, 'download']); // Download w/ Watermark
        Route::post('/{id}/sign-qr', [DigitalSignController::class, 'signQr']); // Pengesahan & Stamping QR-Code SHA-256
        Route::get('/{id}/download-signed', [DigitalSignController::class, 'downloadSignedPdf']); // Unduh PDF ter-stamping QR utuh
        Route::delete('/{id}', [ArsipController::class, 'destroy']); // Soft Delete w/ Reason
    });

    // Modul E-Disposisi Persuratan Berjenjang (Capstone Sprint 1 & Sprint 2)
    Route::prefix('disposisi')->group(function () {
        Route::get('/penerima', [DisposisiController::class, 'penerima']);
        Route::get('/inbox', [DisposisiController::class, 'inbox']);
        Route::get('/dokumen/{dokumenId}', [DisposisiController::class, 'byDokumen']);
        Route::get('/dokumen/{dokumenId}/lembar-pdf', [DisposisiController::class, 'lembarPdfByDokumen']);
        Route::post('/', [DisposisiController::class, 'store']);
        Route::get('/{id}', [DisposisiController::class, 'show']);
        Route::get('/{id}/lembar-pdf', [DisposisiController::class, 'lembarPdf']);
        Route::post('/{id}/teruskan', [DisposisiController::class, 'forward']);
        Route::patch('/{id}/read', [DisposisiController::class, 'markRead']);
        Route::patch('/{id}/status', [DisposisiController::class, 'updateStatus']);
        Route::post('/{id}/status', [DisposisiController::class, 'updateStatus']); // Dukungan multipart upload bukti
        Route::patch('/{id}/cancel', [DisposisiController::class, 'cancel']);
        Route::get('/{id}/bukti', [DisposisiController::class, 'downloadBukti']);
    });

    // Modul E-Drafting, Penomoran Surat Otomatis (Perbawaslu 11/2020), & Paraf Berjenjang (Opsi 1)
    Route::prefix('surat-keluar')->group(function () {
        Route::get('/klasifikasi', [SuratKeluarController::class, 'klasifikasi']);
        Route::post('/klasifikasi', [SuratKeluarController::class, 'storeKlasifikasi']);
        Route::get('/reviewers', [SuratKeluarController::class, 'reviewers']);
        Route::get('/summary', [SuratKeluarController::class, 'summary']);
        Route::get('/preview-nomor', [SuratKeluarController::class, 'previewNomor']);
        Route::get('/', [SuratKeluarController::class, 'index']);
        Route::post('/', [SuratKeluarController::class, 'store']);
        Route::get('/{id}', [SuratKeluarController::class, 'show']);
        Route::put('/{id}', [SuratKeluarController::class, 'update']);
        Route::post('/{id}/ajukan', [SuratKeluarController::class, 'ajukan']);
        Route::post('/{id}/paraf', [SuratKeluarController::class, 'paraf']);
        Route::post('/{id}/revisi', [SuratKeluarController::class, 'revisi']);
        Route::post('/{id}/terbitkan', [SuratKeluarController::class, 'terbitkan']);
        Route::post('/{id}/batalkan', [SuratKeluarController::class, 'batalkan']);
        Route::get('/{id}/preview-pdf', [SuratKeluarController::class, 'previewPdf']);
        Route::get('/{id}/download-signed', [SuratKeluarController::class, 'downloadSigned']);
    });

    // Modul Agenda Rapat, Daftar Hadir, E-Notulensi QR SHA-256, & Action Item Tracker (Opsi 4)
    Route::prefix('rapat')->group(function () {
        Route::get('/summary', [RapatController::class, 'summary']);
        Route::get('/pegawai', [RapatController::class, 'pegawai']);
        Route::get('/', [RapatController::class, 'index']);
        Route::post('/', [RapatController::class, 'store']);
        Route::get('/{id}', [RapatController::class, 'show']);
        Route::put('/{id}', [RapatController::class, 'update']);
        Route::patch('/{id}/status', [RapatController::class, 'updateStatus']);
        Route::post('/{id}/peserta', [RapatController::class, 'addPeserta']);
        Route::delete('/{id}/peserta/{pesertaId}', [RapatController::class, 'removePeserta']);
        Route::patch('/{id}/presensi', [RapatController::class, 'updatePresensi']);
        Route::put('/{id}/notulensi', [RapatController::class, 'saveNotulensi']);
        Route::get('/{id}/notulensi/preview-pdf', [RapatController::class, 'previewNotulensiPdf']);
        Route::get('/{id}/notulensi/download-signed', [RapatController::class, 'downloadSignedNotulensi']);
        Route::post('/{id}/notulensi/finalisasi', [RapatController::class, 'finalisasiNotulensi']);
        Route::post('/{id}/action-items', [RapatController::class, 'addActionItem']);
        Route::patch('/{id}/action-items/{itemId}', [RapatController::class, 'updateActionItem']);
        Route::delete('/{id}/action-items/{itemId}', [RapatController::class, 'deleteActionItem']);
    });

    // C1 (P2H) Module Routes
    Route::prefix('c1')->group(function () {
        Route::get('/', [C1Controller::class, 'index']);
        Route::post('/scan', [C1Controller::class, 'scanOcr'])->middleware('throttle:30,1'); // High-level OCR scan
        Route::post('/', [C1Controller::class, 'store'])->middleware('throttle:30,1'); // Enkripsi AES-256
        Route::get('/{id}/download', [C1Controller::class, 'download']);
        Route::put('/{id}/approval-divisi', [C1Controller::class, 'assignApproval']);
        Route::put('/{id}', [C1Controller::class, 'update']);
        Route::post('/{id}/approve', [C1Controller::class, 'approve']);
        Route::delete('/{id}', [C1Controller::class, 'destroy']);
    });

    // Tahapan Module Routes
    Route::prefix('tahapan')->group(function () {
        Route::get('/', [TahapanController::class, 'index']);
        Route::post('/', [TahapanController::class, 'store']);
        Route::delete('/{id}', [TahapanController::class, 'destroy']);
    });

    // LHP Module Routes
    Route::prefix('lhp')->group(function () {
        Route::get('/', [LhpController::class, 'index']);
        Route::post('/', [LhpController::class, 'store']);
    });

    // P2H (LHPP) Module Routes
    Route::prefix('p2h')->group(function () {
        Route::get('/lhpp', [LhppController::class, 'index']);
        Route::post('/lhpp', [LhppController::class, 'store']);
        Route::get('/lhpp/{id}', [LhppController::class, 'show']);
        Route::post('/lhpp/{id}', [LhppController::class, 'update']);
        Route::put('/lhpp/{id}', [LhppController::class, 'update']);
        Route::post('/lhpp/{id}/verify', [LhppController::class, 'verify']);
        Route::delete('/lhpp/{id}', [LhppController::class, 'destroy']);
        Route::get('/lhpp/{id}/download', [LhppController::class, 'download']);
    });

    // Report (Eksport BPK)
    Route::get('/reports/export', [ReportController::class, 'exportPdf']);

    // Saksi TPS Module Routes
    Route::prefix('saksi')->group(function () {
        Route::get('/', [SaksiController::class, 'index']);
        Route::post('/', [SaksiController::class, 'store']);
        Route::delete('/{id}', [SaksiController::class, 'destroy']);
    });

    // WhatsApp (Fonnte) Module Routes
    Route::prefix('whatsapp')->group(function () {
        Route::get('/status', [WhatsappController::class, 'status']);
        Route::get('/device-status', [WhatsappController::class, 'deviceStatus']);
        Route::post('/send', [WhatsappController::class, 'send']);
        Route::post('/send-media', [WhatsappController::class, 'sendMedia']);
        Route::post('/send-bulk', [WhatsappController::class, 'sendBulk']);
        Route::post('/notify', [WhatsappController::class, 'notify']);
    });
    // Audit Trail Route
    Route::get('/audit-logs', [AuditLogController::class, 'index']);
});
