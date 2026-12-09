<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class RiwayatParafSurat extends Model
{
    // Tabel audit trail append-only (immutable) untuk riwayat paraf & revisi surat keluar
    protected $table = 'riwayat_paraf_surat';

    protected $primaryKey = 'id';
    public $incrementing = false;
    protected $keyType = 'string';

    // Hanya menyimpan created_at karena rekaman bersifat immutable
    public const UPDATED_AT = null;

    // Daftar kode aksi standar alur paraf berjenjang
    public const AKSI_BUAT_DRAFT = 'BUAT_DRAFT';
    public const AKSI_AJUKAN_PARAF = 'AJUKAN_PARAF';
    public const AKSI_PARAF_KADIV = 'PARAF_KADIV';
    public const AKSI_PARAF_KOORSEK = 'PARAF_KOORSEK';
    public const AKSI_KEMBALIKAN_REVISI = 'KEMBALIKAN_REVISI';
    public const AKSI_REVISI_DIAJUKAN = 'REVISI_DIAJUKAN';
    public const AKSI_SETUJUI_TERBITKAN = 'SETUJUI_TERBITKAN';
    public const AKSI_BATALKAN = 'BATALKAN';

    protected $fillable = [
        'id',
        'draft_id',
        'actor_id',
        'aksi',
        'status_lama',
        'status_baru',
        'versi_revisi',
        'catatan',
        'created_at',
    ];

    protected $casts = [
        'versi_revisi' => 'integer',
        'created_at' => 'datetime',
    ];

    /**
     * Memastikan rekaman riwayat_paraf_surat bersifat append-only (tidak boleh diubah maupun dihapus).
     */
    protected static function booted(): void
    {
        static::updating(function () {
            throw new LogicException('Rekaman riwayat_paraf_surat bersifat append-only (immutable) dan tidak boleh diubah.');
        });

        static::deleting(function () {
            throw new LogicException('Rekaman riwayat_paraf_surat bersifat append-only (immutable) dan tidak boleh dihapus.');
        });
    }

    // Relasi ke draft surat keluar terkait
    public function draft(): BelongsTo
    {
        return $this->belongsTo(SuratKeluarDraft::class, 'draft_id', 'draft_id');
    }

    // Relasi ke pejabat/pegawai yang melakukan aksi paraf atau revisi
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id', 'user_id');
    }
}
