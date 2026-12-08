<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Membuat tabel disposisi_surat untuk mendukung alur disposisi persuratan berjenjang.
     */
    public function up(): void
    {
        Schema::create('disposisi_surat', function (Blueprint $table) {
            $table->uuid('id')->primary();

            // Relasi ke dokumen surat masuk pada tabel arsip_dokumen
            $table->uuid('arsip_id');

            // Relasi berjenjang ke disposisi induk (null jika disposisi awal dari Pimpinan)
            $table->uuid('parent_id')->nullable();

            // Relasi pengirim dan penerima disposisi ke tabel users
            $table->uuid('pengirim_id');
            $table->uuid('penerima_id');

            // Detail instruksi dan klasifikasi sifat urgensi disposisi
            $table->text('instruksi');
            $table->text('catatan_pimpinan')->nullable();
            // Nilai valid: BIASA | PENTING | SEGERA | SANGAT_SEGERA | RAHASIA
            $table->string('sifat', 30)->default('BIASA');
            // Nilai valid: PENDING | READ | IN_PROGRESS | COMPLETED | CANCELLED
            $table->string('status', 30)->default('PENDING');

            // Tenggat waktu serta hasil pelaporan tindak lanjut
            $table->timestamp('batas_waktu')->nullable();
            $table->text('laporan_tindak_lanjut')->nullable();
            $table->string('file_bukti_url', 255)->nullable();

            // Penanda cap waktu siklus hidup disposisi
            $table->timestamp('read_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->text('alasan_batal')->nullable();

            $table->timestamps();

            // Indeks performa query inbox, monitoring, dan rantai surat
            $table->index(['arsip_id', 'created_at']);
            $table->index(['penerima_id', 'status']);
            $table->index(['pengirim_id', 'status']);
            $table->index('parent_id');
            $table->index('sifat');
            $table->index('batas_waktu');

            // Relasi kunci asing (foreign keys)
            $table->foreign('arsip_id')->references('id')->on('arsip_dokumen')->onDelete('cascade');
            $table->foreign('pengirim_id')->references('user_id')->on('users')->onDelete('cascade');
            $table->foreign('penerima_id')->references('user_id')->on('users')->onDelete('cascade');
        });

        // Tambahkan relasi self-referencing parent_id setelah tabel terbentuk agar kompatibel lintas DBMS
        Schema::table('disposisi_surat', function (Blueprint $table) {
            $table->foreign('parent_id')->references('id')->on('disposisi_surat')->onDelete('set null');
        });
    }

    /**
     * Menghapus tabel disposisi_surat saat rollback migrasi.
     */
    public function down(): void
    {
        Schema::dropIfExists('disposisi_surat');
    }
};
