<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RapatActionItem extends Model
{
    // Tabel pelacakan tugas tindak lanjut hasil rapat (Action Item Tracker)
    protected $table = 'rapat_action_items';

    protected $primaryKey = 'id';
    public $incrementing = false;
    protected $keyType = 'string';

    // Status progres tindak lanjut
    public const STATUS_TODO = 'TODO';
    public const STATUS_IN_PROGRESS = 'IN_PROGRESS';
    public const STATUS_DONE = 'DONE';

    public const STATUS_LIST = [
        self::STATUS_TODO,
        self::STATUS_IN_PROGRESS,
        self::STATUS_DONE,
    ];

    protected $fillable = [
        'id',
        'rapat_id',
        'pic_user_id',
        'uraian_tugas',
        'batas_waktu',
        'status',
        'catatan_hasil',
        'completed_at',
    ];

    protected $casts = [
        'batas_waktu' => 'date:Y-m-d',
        'completed_at' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    // Relasi ke agenda rapat asal
    public function rapat(): BelongsTo
    {
        return $this->belongsTo(AgendaRapat::class, 'rapat_id', 'rapat_id');
    }

    // Relasi ke pegawai penanggung jawab (PIC) tindak lanjut
    public function pic(): BelongsTo
    {
        return $this->belongsTo(User::class, 'pic_user_id', 'user_id');
    }
}
