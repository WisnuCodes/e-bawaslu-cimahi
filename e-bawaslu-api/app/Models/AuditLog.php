<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

class AuditLog extends Model
{
    // Tabel audit_log_trail bersifat append-only (immutable) untuk integritas forensik & kepatuhan SPBE
    protected $table = 'audit_log_trail';
    protected $primaryKey = 'log_id';
    public $incrementing = false;
    protected $keyType = 'string';
    public $timestamps = false; // Hanya menggunakan kolom timestamp

    protected $fillable = [
        'log_id',
        'actor_id',
        'action',
        'target_entity',
        'ip_address',
        'reason',
        'timestamp'
    ];

    /**
     * Memastikan rekaman audit_log_trail tidak dapat diubah maupun dihapus setelah tercatat.
     */
    protected static function booted(): void
    {
        static::updating(function () {
            throw new LogicException('Rekaman audit_log_trail bersifat immutable (append-only) dan tidak dapat diubah.');
        });

        static::deleting(function () {
            throw new LogicException('Rekaman audit_log_trail bersifat immutable (append-only) dan tidak dapat dihapus.');
        });
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'actor_id', 'user_id');
    }
}
