<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Membuat tabel agenda_rapat untuk Modul Agenda Rapat, Daftar Hadir, & E-Notulensi (Opsi 4).
     * Terintegrasi 3-arah dengan Disposisi Surat Masuk, Surat Undangan (Opsi 1), dan E-Arsip QR SHA-256.
     */
    public function up(): void
    {
        Schema::create('agenda_rapat', function (Blueprint $table) {
            $table->uuid('rapat_id')->primary();

            // Tautan opsional ke tiket Disposisi Surat Masuk (jika rapat dijadwalkan dari Disposisi)
            $table->uuid('disposisi_id')->nullable();
            // Tautan opsional ke Surat Undangan Opsi 1 (jika dikonversi 1-klik dari surat_keluar_draft)
            $table->uuid('surat_undangan_id')->nullable();

            // Divisi penyelenggara & aktor kunci rapat
            $table->uuid('divisi_id');
            $table->uuid('pembuat_id');
            $table->uuid('pimpinan_rapat_id')->nullable();
            $table->uuid('notulis_id')->nullable();

            // Metadata inti jadwal rapat
            $table->string('judul_rapat', 300);
            $table->string('nomor_undangan', 120)->nullable();
            // Kategori: PLENO | KOORDINASI_INTERNAL | GAKKUMDU | EKSTERNAL | LAINNYA
            $table->string('kategori_rapat', 30)->default('KOORDINASI_INTERNAL');
            // Sifat: BIASA | PENTING | SEGERA | RAHASIA
            $table->string('sifat', 20)->default('BIASA');

            $table->date('tanggal_rapat');
            $table->string('waktu_mulai', 10);
            $table->string('waktu_selesai', 10)->nullable();
            $table->string('lokasi', 255);
            $table->string('tautan_daring', 500)->nullable();
            $table->text('agenda_pembahasan');

            // Siklus status rapat: TERJADWAL | BERLANGSUNG | SELESAI | DIBATALKAN
            $table->string('status', 30)->default('TERJADWAL');
            // Penanda anti-spam scheduler pengingat jadwal H-1 via WhatsApp Fonnte
            $table->timestamp('reminder_h1_sent_at')->nullable();
            $table->text('catatan_pembatalan')->nullable();

            $table->timestamps();

            // Indeks performa query daftar, kalender bulanan, scheduler H-1, dan integrasi 3-arah
            $table->index(['tanggal_rapat', 'status'], 'ar_tanggal_status_idx');
            $table->index(['status', 'kategori_rapat'], 'ar_status_kategori_idx');
            $table->index('disposisi_id');
            $table->index('surat_undangan_id');
            $table->index('divisi_id');
            $table->index('pembuat_id');
            $table->index('sifat');

            // Relasi foreign key mengacu ke nama PK aktual masing-masing tabel
            $table->foreign('disposisi_id')->references('id')->on('disposisi_surat')->nullOnDelete();
            $table->foreign('surat_undangan_id')->references('draft_id')->on('surat_keluar_draft')->nullOnDelete();
            $table->foreign('divisi_id')->references('divisi_id')->on('divisi')->restrictOnDelete();
            $table->foreign('pembuat_id')->references('user_id')->on('users')->restrictOnDelete();
            $table->foreign('pimpinan_rapat_id')->references('user_id')->on('users')->nullOnDelete();
            $table->foreign('notulis_id')->references('user_id')->on('users')->nullOnDelete();
        });
    }

    /**
     * Menghapus tabel agenda_rapat saat rollback migrasi.
     */
    public function down(): void
    {
        Schema::dropIfExists('agenda_rapat');
    }
};
