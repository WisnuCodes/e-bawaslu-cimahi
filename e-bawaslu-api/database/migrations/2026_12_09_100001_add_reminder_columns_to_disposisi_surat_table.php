<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Menambahkan kolom pelacakan pengingat tenggat waktu (H-1 dan Overdue)
     * pada tabel disposisi_surat agar notifikasi terjadwal bersifat idempotent (anti-spam).
     */
    public function up(): void
    {
        Schema::table('disposisi_surat', function (Blueprint $table) {
            if (!Schema::hasColumn('disposisi_surat', 'reminder_h1_sent_at')) {
                $table->timestamp('reminder_h1_sent_at')->nullable()->after('alasan_batal');
            }
            if (!Schema::hasColumn('disposisi_surat', 'reminder_overdue_sent_at')) {
                $table->timestamp('reminder_overdue_sent_at')->nullable()->after('reminder_h1_sent_at');
            }

            $table->index(['status', 'batas_waktu'], 'idx_disposisi_status_batas');
        });
    }

    /**
     * Menghapus indeks terlebih dahulu sebelum menghapus kolom demi kompatibilitas SQLite dan PostgreSQL.
     */
    public function down(): void
    {
        Schema::table('disposisi_surat', function (Blueprint $table) {
            $table->dropIndex('idx_disposisi_status_batas');

            $columns = [];
            foreach (['reminder_h1_sent_at', 'reminder_overdue_sent_at'] as $col) {
                if (Schema::hasColumn('disposisi_surat', $col)) {
                    $columns[] = $col;
                }
            }
            if (!empty($columns)) {
                $table->dropColumn($columns);
            }
        });
    }
};
