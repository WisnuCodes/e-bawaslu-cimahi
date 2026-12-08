<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class RiwayatDisposisi extends Model
{
    // Tabel audit trail append-only khusus riwayat status disposisi
    protected $table = 'riwayat_disposisi';

    protected $primaryKey = 'id';
    public $incrementing = false;
    protected $keyType = 'string';

    // Hanya gunakan kolom created_at (tanpa updated_at karena bersifat immutable)
    public const UPDATED_AT = null;

    protected $fillable = [
        'id',
        'disposisi_id',
        'actor_id',
        'status_lama',
        'status_baru',
        'keterangan',
        'created_at',
    ];

    protected $casts = [
        'created_at' => 'datetime',
    ];

    /**
     * Lindungi sifat append-only: melarang perubahan maupun penghapusan rekaman riwayat audit.
     */
    protected static function booted(): void
    {
        static::updating(function () {
            throw new LogicException('Rekaman riwayat_disposisi bersifat append-only dan tidak boleh diubah.');
        });

        static::deleting(function () {
            throw new LogicException('Rekaman riwayat_disposisi bersifat append-only dan tidak boleh dihapus.');
        });
    }

    // Relasi ke entitas disposisi terkait
    public function disposisi(): BelongsTo
    {
        return $this->belongsTo(DisposisiSurat::class, 'disposisi_id', 'id');
    }

    // Relasi ke aktor yang melakukan perubahan status
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id', 'user_id');
    }
}
