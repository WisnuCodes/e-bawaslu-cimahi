<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Membuat tabel master kode_klasifikasi_surat (Perbawaslu No. 11/2020)
     * serta tabel nomor_surat_counter untuk penomoran surat otomatis atomik anti-duplikat.
     */
    public function up(): void
    {
        Schema::create('kode_klasifikasi_surat', function (Blueprint $table) {
            $table->uuid('id')->primary();
            // Kode klasifikasi tata naskah dinas resmi Bawaslu (misal: PM.00.02, PP.00.02, HM.00.02)
            $table->string('kode', 30)->unique();
            $table->string('nama_klasifikasi', 150);
            $table->text('deskripsi')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index('is_active');
        });

        // Tabel sequence atomik per (tahun, jenis_naskah) dengan lockForUpdate() agar bebas duplikasi
        Schema::create('nomor_surat_counter', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedSmallInteger('tahun');
            $table->string('jenis_naskah', 40);
            $table->unsignedInteger('last_number')->default(0);
            $table->timestamps();

            $table->unique(['tahun', 'jenis_naskah'], 'nomor_surat_counter_tahun_jenis_unique');
        });
    }

    /**
     * Menghapus tabel kode_klasifikasi_surat dan nomor_surat_counter saat rollback migrasi.
     */
    public function down(): void
    {
        Schema::dropIfExists('nomor_surat_counter');
        Schema::dropIfExists('kode_klasifikasi_surat');
    }
};
