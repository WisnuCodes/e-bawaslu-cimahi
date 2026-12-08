<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Membuat tabel riwayat_disposisi sebagai jejak audit append-only (immutable) untuk setiap perubahan disposisi.
     */
    public function up(): void
    {
        Schema::create('riwayat_disposisi', function (Blueprint $table) {
            $table->uuid('id')->primary();

            // Relasi ke entitas disposisi yang berubah statusnya
            $table->uuid('disposisi_id');

            // Aktor (user) yang mengeksekusi aksi perubahan status
            $table->uuid('actor_id');

            // Transisi status dari kondisi lama ke kondisi baru
            $table->string('status_lama', 30)->nullable();
            $table->string('status_baru', 30);

            // Penjelasan/catatan jejak audit
            $table->text('keterangan')->nullable();

            // Hanya menyimpan created_at karena tabel bersifat append-only (tidak dapat diubah)
            $table->timestamp('created_at')->useCurrent();

            // Indeks pencarian timeline kronologis
            $table->index(['disposisi_id', 'created_at']);
            $table->index('actor_id');

            $table->foreign('disposisi_id')->references('id')->on('disposisi_surat')->onDelete('cascade');
            $table->foreign('actor_id')->references('user_id')->on('users')->onDelete('cascade');
        });
    }

    /**
     * Menghapus tabel riwayat_disposisi saat rollback migrasi.
     */
    public function down(): void
    {
        Schema::dropIfExists('riwayat_disposisi');
    }
};
