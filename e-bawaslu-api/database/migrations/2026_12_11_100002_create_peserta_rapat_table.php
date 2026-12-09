<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Membuat tabel peserta_rapat untuk daftar peserta internal/eksternal serta presensi rapat.
     */
    public function up(): void
    {
        Schema::create('peserta_rapat', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('rapat_id');

            // Untuk pegawai internal Bawaslu (user_id terisi); untuk tamu eksternal user_id null
            $table->uuid('user_id')->nullable();
            $table->string('nama_eksternal', 150)->nullable();
            $table->string('instansi_eksternal', 200)->nullable();
            $table->string('jabatan_peserta', 150)->nullable();

            // Peran: PIMPINAN | NOTULIS | PESERTA | NARASUMBER
            $table->string('peran_rapat', 30)->default('PESERTA');
            // Status kehadiran: BELUM_KONFIRMASI | HADIR | IZIN | TIDAK_HADIR
            $table->string('status_kehadiran', 30)->default('BELUM_KONFIRMASI');
            $table->timestamp('waktu_hadir')->nullable();
            $table->string('catatan_kehadiran', 300)->nullable();

            $table->timestamps();

            $table->index(['rapat_id', 'status_kehadiran'], 'pr_rapat_status_idx');
            $table->index(['rapat_id', 'user_id'], 'pr_rapat_user_idx');
            $table->index('user_id');

            $table->foreign('rapat_id')->references('rapat_id')->on('agenda_rapat')->cascadeOnDelete();
            $table->foreign('user_id')->references('user_id')->on('users')->nullOnDelete();
        });
    }

    /**
     * Menghapus tabel peserta_rapat saat rollback migrasi.
     */
    public function down(): void
    {
        Schema::dropIfExists('peserta_rapat');
    }
};
