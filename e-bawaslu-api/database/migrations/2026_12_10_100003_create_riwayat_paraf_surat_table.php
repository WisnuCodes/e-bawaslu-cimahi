<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Membuat tabel riwayat_paraf_surat sebagai jejak audit append-only (immutable)
     * untuk seluruh aktivitas pengajuan, paraf, revisi, pembatalan, dan penerbitan surat keluar.
     */
    public function up(): void
    {
        Schema::create('riwayat_paraf_surat', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('draft_id');
            $table->uuid('actor_id');

            // Aksi: BUAT_DRAFT | AJUKAN_PARAF | PARAF_KADIV | PARAF_KOORSEK |
            // KEMBALIKAN_REVISI | REVISI_DIAJUKAN | SETUJUI_TERBITKAN | BATALKAN
            $table->string('aksi', 40);
            $table->string('status_lama', 40)->nullable();
            $table->string('status_baru', 40);
            $table->unsignedInteger('versi_revisi')->default(1);
            $table->text('catatan')->nullable();

            // Hanya menyimpan created_at karena tabel bersifat append-only (tidak boleh diubah/dihapus)
            $table->timestamp('created_at')->useCurrent();

            $table->index(['draft_id', 'created_at'], 'rps_draft_created_idx');
            $table->index('actor_id');

            $table->foreign('draft_id')->references('draft_id')->on('surat_keluar_draft')->onDelete('cascade');
            $table->foreign('actor_id')->references('user_id')->on('users')->onDelete('cascade');
        });
    }

    /**
     * Menghapus tabel riwayat_paraf_surat saat rollback migrasi.
     */
    public function down(): void
    {
        Schema::dropIfExists('riwayat_paraf_surat');
    }
};
