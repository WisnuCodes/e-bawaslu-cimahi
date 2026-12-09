<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Tymon\JWTAuth\Contracts\JWTSubject;

class User extends Authenticatable implements JWTSubject
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected $hidden = ['password_hash', 'otp_code', 'otp_expires_at'];

    protected $primaryKey = 'user_id';
    public $incrementing = false;
    protected $keyType = 'string';
    const UPDATED_AT = null;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'user_id',
        'tps_id',
        'divisi_id',
        'username',
        'email',
        'whatsapp_number',
        'koordinat_acuan',
        'otp_code',
        'otp_expires_at',
        'password_hash',
        'role',
        'mfa_enabled',
        'status_aktif'
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
        ];
    }

    public function getAuthPassword()
    {
        return $this->password_hash;
    }

    /**
     * Get the identifier that will be stored in the subject claim of the JWT.
     *
     * @return mixed
     */
    public function getJWTIdentifier()
    {
        return $this->getKey();
    }

    /**
     * Return a key value array, containing any custom claims to be added to the JWT.
     *
     * @return array
     */
    public function getJWTCustomClaims()
    {
        return [];
    }

    public function isSuperAdmin(): bool
    {
        $role = strtolower($this->role ?? '');
        return str_contains($role, 'admin') || str_contains($role, 'superadmin');
    }

    public function isPimpinan(): bool
    {
        $role = strtolower($this->role ?? '');
        return str_contains($role, 'ketua') || str_contains($role, 'pimpinan') || str_contains($role, 'koordinator sekretariat');
    }

    public function isKepalaDivisi(): bool
    {
        $role = strtolower($this->role ?? '');
        return str_contains($role, 'kordiv') || str_contains($role, 'kepala divisi') || str_contains($role, 'kasubag') || str_contains($role, 'kabag') || str_contains($role, 'bendahara');
    }

    public function isPengawasTps(): bool
    {
        $role = strtolower($this->role ?? '');
        return str_contains($role, 'pengawas tps') || str_contains($role, 'saksi') || str_contains($role, 'ptps');
    }

    public function isAdminKordiv(): bool
    {
        return $this->isSuperAdmin() || $this->isPimpinan() || $this->isKepalaDivisi();
    }

    public function isPanwascam(): bool
    {
        $role = strtolower($this->role ?? '');
        return str_contains($role, 'panwascam');
    }

    public function isPkd(): bool
    {
        $role = strtolower($this->role ?? '');
        return str_contains($role, 'pkd');
    }

    public function isPtps(): bool
    {
        return $this->isPengawasTps();
    }

    public function canAccessDocument(string $type): bool
    {
        $role = strtolower($this->role ?? '');
        $type = strtoupper($type);
        
        if ($this->isSuperAdmin()) return true;

        if ($type === 'C1') {
            return $this->isPanwascam() || $this->isPtps() || $this->isKepalaDivisi();
        }
        if ($type === 'LHP') {
            return $this->isPanwascam() || $this->isPkd() || $this->isPtps() || $this->isKepalaDivisi();
        }
        return true;
    }

    public function canManageUsers(): bool
    {
        return $this->isSuperAdmin();
    }

    public function canAccessP2H(): bool
    {
        $role = strtolower($this->role ?? '');
        return str_contains($role, 'p2h')
            || $this->isSuperAdmin()
            || $this->isPimpinan()
            || $this->isKepalaDivisi()
            || $this->isPengawasTps()
            || !empty($this->divisi_id);
    }

    public function canDeleteLhpp(): bool
    {
        $role = strtolower($this->role ?? '');
        $isKadivP2H = str_contains($role, 'p2h') && ($this->isKepalaDivisi());
        return $this->isSuperAdmin() || $this->isPimpinan() || $isKadivP2H;
    }

    public function canAccessAuditLog(): bool
    {
        return $this->isSuperAdmin() || $this->isPimpinan() || $this->isKepalaDivisi();
    }

    // Relasi ke divisi tempat pengguna bertugas
    public function divisi()
    {
        return $this->belongsTo(Divisi::class, 'divisi_id', 'divisi_id');
    }

    // Pengecekan apakah pengguna merupakan akun Tamu (Viewer saja)
    public function isTamu(): bool
    {
        return str_contains(strtolower($this->role ?? ''), 'tamu');
    }

    // Hak membuat instruksi disposisi awal atas surat masuk (Pimpinan & Super Admin)
    public function canCreateInitialDisposisi(): bool
    {
        return !$this->isTamu() && ($this->isSuperAdmin() || $this->isPimpinan());
    }

    // Hak meneruskan sub-disposisi berjenjang (Kepala Divisi/Kasubag, Pimpinan, & Super Admin)
    public function canForwardDisposisi(): bool
    {
        return !$this->isTamu() && ($this->isSuperAdmin() || $this->isPimpinan() || $this->isKepalaDivisi());
    }

    // Hak melakukan pengesahan elektronik & stamping QR-Code SHA-256 (Pimpinan, Admin, & Super Admin)
    public function canSignQrDocument(): bool
    {
        return !$this->isTamu() && ($this->isSuperAdmin() || $this->isPimpinan());
    }

    // Pengecekan peran spesifik Ketua Bawaslu (tahap persetujuan final & penomoran surat keluar)
    public function isKetuaBawaslu(): bool
    {
        $role = strtolower($this->role ?? '');
        return str_contains($role, 'ketua');
    }

    // Pengecekan peran spesifik Koordinator Sekretariat / Kasek (tahap paraf tingkat II)
    public function isKoordinatorSekretariat(): bool
    {
        $role = strtolower($this->role ?? '');
        return str_contains($role, 'koordinator sekretariat')
            || str_contains($role, 'koorsek')
            || str_contains($role, 'kasek');
    }

    // Hak mengakses menu E-Surat Keluar & Paraf (seluruh aparatur internal non-PTPS)
    public function canAccessSuratKeluar(): bool
    {
        return !$this->isPengawasTps();
    }

    // Hak membuat/mengubah draft naskah dinas keluar (seluruh aparatur internal kecuali Tamu & PTPS)
    public function canCreateSuratKeluar(): bool
    {
        return !$this->isTamu() && !$this->isPengawasTps();
    }

    // Hak memaraf tahap I (Kepala Divisi / Kordiv / Kasubag, atau Super Admin)
    public function canParafKadiv(): bool
    {
        return !$this->isTamu() && ($this->isKepalaDivisi() || $this->isSuperAdmin());
    }

    // Hak memaraf tahap II (Koordinator Sekretariat / Kasek, atau Super Admin)
    public function canParafKoorsek(): bool
    {
        return !$this->isTamu() && ($this->isKoordinatorSekretariat() || $this->isSuperAdmin());
    }

    // Hak persetujuan final, penomoran otomatis, & penerbitan surat keluar ber-QR (Ketua Bawaslu / Super Admin)
    public function canPublishSuratKeluar(): bool
    {
        return !$this->isTamu() && ($this->isKetuaBawaslu() || $this->isSuperAdmin());
    }

    // Hak mengakses menu Agenda Rapat, Daftar Hadir, & E-Notulensi (seluruh aparatur internal non-PTPS)
    public function canAccessRapat(): bool
    {
        return !$this->isPengawasTps();
    }

    // Hak membuat dan mengelola agenda rapat baru (seluruh aparatur internal kecuali Tamu & PTPS)
    public function canCreateRapat(): bool
    {
        return !$this->isTamu() && !$this->isPengawasTps();
    }

    // Nama tampilan terbaik pengguna (mengutamakan kolom name lalu username)
    public function getDisplayName(): string
    {
        return trim((string) ($this->name ?: $this->username ?: $this->email));
    }
}
