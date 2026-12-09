<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Membuat tabel rapat_action_items untuk pelacakan tindak lanjut hasil rapat (Action Item Tracker).
     */
    public function up(): void
    {
        Schema::create('rapat_action_items', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('rapat_id');
            $table->uuid('pic_user_id');

            $table->text('uraian_tugas');
            $table->date('batas_waktu')->nullable();

            // Status tindak lanjut: TODO | IN_PROGRESS | DONE
            $table->string('status', 20)->default('TODO');
            $table->text('catatan_hasil')->nullable();
            $table->timestamp('completed_at')->nullable();

            $table->timestamps();

            $table->index(['rapat_id', 'status'], 'rai_rapat_status_idx');
            $table->index(['pic_user_id', 'status'], 'rai_pic_status_idx');

            $table->foreign('rapat_id')->references('rapat_id')->on('agenda_rapat')->cascadeOnDelete();
            $table->foreign('pic_user_id')->references('user_id')->on('users')->restrictOnDelete();
        });
    }

    /**
     * Menghapus tabel rapat_action_items saat rollback migrasi.
     */
    public function down(): void
    {
        Schema::dropIfExists('rapat_action_items');
    }
};
