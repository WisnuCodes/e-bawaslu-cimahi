<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Membuat tabel surat_keluar_draft untuk E-Drafting Naskah Dinas dan Alur Paraf Berjenjang.
     */
    public function up(): void
    {
        Schema::create('surat_keluar_draft', function (Blueprint $table) {
            $table->uuid('draft_id')->primary();

            // Tautan opsional ke tiket Disposisi jika merupakan surat balasan / tindak lanjut
            $table->uuid('disposisi_id')->nullable();

            // Master klasifikasi Perbawaslu, divisi asal, dan akun pembuat draft
            $table->uuid('klasifikasi_id');
            $table->uuid('divisi_id');
            $table->uuid('pembuat_id');

            // Jenis naskah: SURAT_BALASAN | SURAT_TUGAS | SURAT_UNDANGAN | NOTA_DINAS
            $table->string('jenis_naskah', 30);
            // Sifat naskah: BIASA | PENTING | SEGERA | RAHASIA
            $table->string('sifat', 20)->default('BIASA');

            // Metadata inti naskah dinas keluar
            $table->string('tujuan_penerima', 255);
            $table->text('alamat_tujuan')->nullable();
            $table->string('perihal', 300);
            $table->string('lampiran', 120)->nullable();
            $table->date('tanggal_surat');
            $table->longText('isi_surat');
            $table->text('tembusan')->nullable();

            // Metadata terstruktur khusus per jenis naskah (siap integrasi Modul Agenda Rapat / Opsi 4)
            $table->json('meta_surat')->nullable();

            // State machine paraf berjenjang bottom-up:
            // DRAFT -> MENUNGGU_PARAF_KADIV -> MENUNGGU_PARAF_KOORSEK -> MENUNGGU_PERSETUJUAN_KETUA -> TERBIT_TERVERIFIKASI
            // Cabang: PERLU_REVISI | DIBATALKAN
            $table->string('status', 40)->default('DRAFT');
            $table->unsignedInteger('versi_revisi')->default(1);

            // Reviewer yang saat ini wajib memproses (atau pembuat saat PERLU_REVISI)
            $table->uuid('current_reviewer_id')->nullable();

            // Nomor surat resmi otomatis (baru di-generate atomik saat Ketua menyetujui & menerbitkan)
            $table->string('nomor_surat_resmi', 120)->nullable()->unique();

            // Tautan otomatis ke rekaman E-Arsip (arsip_dokumen) dan berkas PDF ber-QR final
            $table->uuid('arsip_id')->nullable();
            $table->string('signed_file_path', 255)->nullable();

            // Catatan revisi terakhir & waktu penerbitan resmi
            $table->text('catatan_revisi_terakhir')->nullable();
            $table->timestamp('published_at')->nullable();

            $table->timestamps();

            // Indeks performa query daftar draft, antrean paraf, dan integrasi disposisi/arsip
            $table->index(['status', 'current_reviewer_id'], 'skd_status_reviewer_idx');
            $table->index(['pembuat_id', 'status'], 'skd_pembuat_status_idx');
            $table->index(['divisi_id', 'status'], 'skd_divisi_status_idx');
            $table->index('disposisi_id');
            $table->index('arsip_id');
            $table->index('jenis_naskah');
            $table->index('sifat');

            // Relasi kunci asing (foreign keys) mengacu pada nama PK aktual masing-masing tabel
            $table->foreign('disposisi_id')->references('id')->on('disposisi_surat')->nullOnDelete();
            $table->foreign('klasifikasi_id')->references('id')->on('kode_klasifikasi_surat')->restrictOnDelete();
            $table->foreign('divisi_id')->references('divisi_id')->on('divisi')->restrictOnDelete();
            $table->foreign('pembuat_id')->references('user_id')->on('users')->restrictOnDelete();
            $table->foreign('current_reviewer_id')->references('user_id')->on('users')->nullOnDelete();
            $table->foreign('arsip_id')->references('id')->on('arsip_dokumen')->nullOnDelete();
        });
    }

    /**
     * Menghapus tabel surat_keluar_draft saat rollback migrasi.
     */
    public function down(): void
    {
        Schema::dropIfExists('surat_keluar_draft');
    }
};
