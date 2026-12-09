<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Arsip extends Model
{
    use SoftDeletes;

    protected $table = 'arsip_dokumen';
    protected $primaryKey = 'id';
    public $incrementing = false;
    protected $keyType = 'string';
    const UPDATED_AT = null;

    protected $casts = [
        'catatan_kejadian' => 'array',
        'signed_at' => 'datetime',
        'is_locked' => 'boolean',
        'is_deleted' => 'boolean',
    ];

    protected $fillable = [
        'id',
        'divisi_id',
        'created_by',
        'no_surat',
        'tgl_surat',
        'perihal',
        'kategori',
        'pengirim',
        'divisi_tujuan',
        'catatan_kejadian',
        'kondisi_kotak_surat',
        'jenjang_pengawas',
        'jenis_pemilihan',
        'tahapan_id',
        'klasifikasi',
        'file_path',
        'version',
        'is_locked',
        'is_deleted',
        'alasan_penghapusan',
        // Kolom pengesahan QR-Code kriptografis SHA-256 (Capstone Modul E-Disposisi & Digital Sign)
        'document_hash',
        'qr_verification_token',
        'signed_at',
        'signed_by_id',
        'signed_file_url',
    ];

    // Relasi ke divisi pengelola arsip
    public function divisi(): BelongsTo
    {
        return $this->belongsTo(Divisi::class, 'divisi_id', 'divisi_id');
    }

    // Relasi ke divisi tujuan surat (opsional)
    public function divisiTujuan(): BelongsTo
    {
        return $this->belongsTo(Divisi::class, 'divisi_tujuan', 'divisi_id');
    }

    // Relasi ke pengguna yang mengunggah dokumen arsip
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by', 'user_id');
    }

    // Relasi ke pejabat yang melakukan pengesahan elektronik (QR Sign)
    public function signedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'signed_by_id', 'user_id');
    }

    // Relasi ke seluruh rantai disposisi surat masuk
    public function disposisi(): HasMany
    {
        return $this->hasMany(DisposisiSurat::class, 'arsip_id', 'id')->orderBy('created_at', 'asc');
    }

    // Relasi ke rekaman verifikasi QR-Code kriptografis
    public function qrVerifikasi(): HasMany
    {
        return $this->hasMany(QrVerifikasiDokumen::class, 'arsip_id', 'id')->orderBy('created_at', 'desc');
    }

    // Relasi balik ke draft surat keluar sumber jika arsip diterbitkan dari Modul E-Drafting
    public function suratKeluarDrafts(): HasMany
    {
        return $this->hasMany(SuratKeluarDraft::class, 'arsip_id', 'id');
    }
}
