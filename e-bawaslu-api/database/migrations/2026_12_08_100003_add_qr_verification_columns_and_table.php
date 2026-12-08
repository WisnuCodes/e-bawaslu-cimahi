<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Menambahkan kolom verifikasi QR & hash SHA-256 (nullable/backward-compatible) pada arsip_dokumen
     * serta membuat tabel qr_verifikasi_dokumen untuk verifikasi publik surat keluar dan lembar disposisi.
     */
    public function up(): void
    {
        // Penambahan kolom opsional pada tabel eksisting arsip_dokumen tanpa merusak data lama
        Schema::table('arsip_dokumen', function (Blueprint $table) {
            if (!Schema::hasColumn('arsip_dokumen', 'document_hash')) {
                $table->string('document_hash', 64)->nullable()->index();
            }
            if (!Schema::hasColumn('arsip_dokumen', 'qr_verification_token')) {
                $table->string('qr_verification_token', 64)->nullable()->unique();
            }
            if (!Schema::hasColumn('arsip_dokumen', 'signed_at')) {
                $table->timestamp('signed_at')->nullable();
            }
            if (!Schema::hasColumn('arsip_dokumen', 'signed_by_id')) {
                $table->uuid('signed_by_id')->nullable();
                $table->foreign('signed_by_id')->references('user_id')->on('users')->onDelete('set null');
            }
            if (!Schema::hasColumn('arsip_dokumen', 'signed_file_url')) {
                $table->string('signed_file_url', 255)->nullable();
            }
        });

        // Tabel pusat registri verifikasi QR kriptografis (mencakup arsip surat dan lembar disposisi)
        Schema::create('qr_verifikasi_dokumen', function (Blueprint $table) {
            $table->uuid('id')->primary();

            // Relasi opsional ke dokumen arsip sumber
            $table->uuid('arsip_id')->nullable();

            // Jenis dokumen yang disahkan: Surat Keluar, Surat Keputusan, Nota Dinas, Lembar Disposisi
            $table->string('jenis_dokumen', 50);

            // Token acak UUID v4 pada QR-Code dan sidik jari kriptografis SHA-256 (64 karakter hex)
            $table->string('qr_verification_token', 64)->unique();
            $table->string('document_hash', 64)->index();

            // Lokasi berkas PDF hasil stamping (opsional untuk verifikasi ulang & unduhan)
            $table->string('signed_file_path', 255)->nullable();

            // Pejabat yang mengesahkan/mencetak dokumen dan waktu pengesahan
            $table->uuid('signed_by_id')->nullable();
            $table->timestamp('signed_at');

            // Statistik dan status keaktifan token verifikasi publik
            $table->unsignedInteger('verified_count')->default(0);
            $table->timestamp('last_verified_at')->nullable();
            $table->boolean('is_active')->default(true);

            // Metadata ringkas dokumen (nomor surat, perihal, tanggal, dll.) untuk respon verifikasi cepat
            $table->json('metadata')->nullable();

            $table->timestamps();

            $table->index(['arsip_id', 'is_active']);
            $table->foreign('arsip_id')->references('id')->on('arsip_dokumen')->onDelete('cascade');
            $table->foreign('signed_by_id')->references('user_id')->on('users')->onDelete('set null');
        });
    }

    /**
     * Mengembalikan perubahan kolom dan menghapus tabel qr_verifikasi_dokumen.
     */
    public function down(): void
    {
        Schema::dropIfExists('qr_verifikasi_dokumen');

        Schema::table('arsip_dokumen', function (Blueprint $table) {
            // Hapus indeks dan foreign key terlebih dahulu sebelum menghapus kolom (syarat SQLite & PostgreSQL)
            if (Schema::hasColumn('arsip_dokumen', 'document_hash')) {
                try {
                    $table->dropIndex(['document_hash']);
                } catch (\Throwable $e) {
                }
            }
            if (Schema::hasColumn('arsip_dokumen', 'qr_verification_token')) {
                try {
                    $table->dropUnique(['qr_verification_token']);
                } catch (\Throwable $e) {
                }
            }
            if (Schema::hasColumn('arsip_dokumen', 'signed_by_id')) {
                try {
                    $table->dropForeign(['signed_by_id']);
                } catch (\Throwable $e) {
                    // Abaikan jika DBMS (seperti SQLite tertentu) tidak menggunakan constraint bernama standar
                }
            }

            $columns = array_values(array_filter([
                'document_hash',
                'qr_verification_token',
                'signed_at',
                'signed_by_id',
                'signed_file_url',
            ], fn (string $col) => Schema::hasColumn('arsip_dokumen', $col)));

            if (!empty($columns)) {
                $table->dropColumn($columns);
            }
        });
    }
};
