<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Membuat tabel notulensi_rapat (1:1 dengan agenda_rapat) untuk penyusunan E-Notulensi
     * dan pengesahan resmi ke E-Arsip dengan segel QR-Code Kriptografis SHA-256.
     */
    public function up(): void
    {
        Schema::create('notulensi_rapat', function (Blueprint $table) {
            $table->uuid('notulensi_id')->primary();
            $table->uuid('rapat_id')->unique();
            $table->uuid('notulis_id');

            $table->longText('ringkasan_pembahasan');
            $table->longText('keputusan_rapat');
            $table->text('catatan_tambahan')->nullable();

            // Status notulensi: DRAFT | FINAL_TERVERIFIKASI
            $table->string('status', 30)->default('DRAFT');

            // Tautan otomatis ke tabel arsip_dokumen (E-Arsip) dan berkas PDF ber-QR setelah finalisasi
            $table->uuid('arsip_id')->nullable();
            $table->string('signed_file_path', 255)->nullable();
            $table->timestamp('finalized_at')->nullable();
            $table->uuid('finalized_by_id')->nullable();

            $table->timestamps();

            $table->index('status');
            $table->index('arsip_id');

            $table->foreign('rapat_id')->references('rapat_id')->on('agenda_rapat')->cascadeOnDelete();
            $table->foreign('notulis_id')->references('user_id')->on('users')->restrictOnDelete();
            $table->foreign('arsip_id')->references('id')->on('arsip_dokumen')->nullOnDelete();
            $table->foreign('finalized_by_id')->references('user_id')->on('users')->nullOnDelete();
        });
    }

    /**
     * Menghapus tabel notulensi_rapat saat rollback migrasi.
     */
    public function down(): void
    {
        Schema::dropIfExists('notulensi_rapat');
    }
};
