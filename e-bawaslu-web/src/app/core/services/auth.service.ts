import { Injectable, signal, inject } from '@angular/core';
import { ApiService } from './api.service';
import { tap } from 'rxjs';
import { User } from '../models/user.model';
import { MasterDataService } from './master-data.service';

@Injectable({
  providedIn: 'root'
})
export class AuthService {
  private api = inject(ApiService);
  private masterDataService = inject(MasterDataService);
  
  // Signal Angular untuk state reaktif pengguna
  private currentUserSignal = signal<User | null>(null);
  private isAuthenticatedSignal = signal<boolean>(false);
  private tempUserIdSignal = signal<string | null>(null);

  // Signal hanya-baca (Read-only) yang diekspos ke komponen
  readonly currentUser = this.currentUserSignal.asReadonly();
  readonly isAuthenticated = this.isAuthenticatedSignal.asReadonly();

  private sessionTimeout: any;
  private readonly TIMEOUT_MS = 60 * 60 * 1000; // Batas inaktivitas: 1 Jam

  constructor() {
    this.checkToken();
    this.setupAutoLogout();
    // Menggunakan setTimeout (macrotask) agar perubahan signal dari refreshProfile()
    // terjadi di siklus change detection baru — mencegah NG0100 di SidebarComponent.
    if (this.isAuthenticatedSignal()) setTimeout(() => this.refreshProfile());
  }

  // Mengatur pemantauan aktivitas pengguna untuk fitur otomatis keluar (auto-logout)
  private setupAutoLogout() {
    if (typeof window !== 'undefined') {
      const reset = () => this.resetTimer();
      window.addEventListener('mousemove', reset);
      window.addEventListener('click', reset);
      window.addEventListener('keypress', reset);
      this.resetTimer();
    }
  }

  // Me-reset timer inaktivitas setiap kali ada interaksi pengguna
  private resetTimer() {
    if (this.sessionTimeout) clearTimeout(this.sessionTimeout);
    if (this.isAuthenticatedSignal()) {
      this.sessionTimeout = setTimeout(() => {
        this.clearAuth();
        // Alihkan ke halaman login jika sesi inaktivitas telah habis
        if (typeof window !== 'undefined') {
          window.location.href = '/auth/login';
        }
      }, this.TIMEOUT_MS);
    }
  }

  // Memeriksa keberadaan token atau data pengguna yang tersimpan di localStorage
  private checkToken() {
    const token = localStorage.getItem('auth_token');
    const userStr = localStorage.getItem('auth_user');
    
    // Walaupun auth_token kosong (karena HttpOnly Cookie), kita bisa cek auth_user
    // Validasi sesungguhnya terjadi di endpoint /me
    if (token || userStr) {
      this.isAuthenticatedSignal.set(true);
      if (userStr) {
        try {
          this.currentUserSignal.set(JSON.parse(userStr));
        } catch (e) {}
      }
    }
  }

  // Memperbarui data profil pengguna saat ini dari server backend
  refreshProfile() {
    this.api.get<{data: User}>('/me').subscribe({
      next: res => { this.currentUserSignal.set(res.data); localStorage.setItem('auth_user', JSON.stringify(res.data)); },
      error: () => {}
    });
  }

  // Hak membuat dan mengunggah dokumen (seluruh akun selain role Tamu)
  get canWriteDocuments(): boolean {
    return !!this.currentUser() && !this.userRole.toLowerCase().includes('tamu');
  }

  // Tahap 1 Login: verifikasi username/email & password, menyimpan user_id sementara untuk MFA
  login(credentials: any) {
    return this.api.post<any>('/login', credentials).pipe(
      tap(response => {
        if (response && response.data && response.data.user_id) {
          this.tempUserIdSignal.set(response.data.user_id);
          sessionStorage.setItem('temp_user_id', response.data.user_id);
        }
      })
    );
  }

  // Tahap 2 Login: verifikasi 6-digit OTP MFA dan menyimpan sesi autentikasi
  verifyMfa(otp: string) {
    const userId = this.tempUserIdSignal() || sessionStorage.getItem('temp_user_id');
    return this.api.post<any>('/verify-mfa', { user_id: userId, otp }).pipe(
      tap(response => {
        if (response && response.data && response.data.access_token) {
          localStorage.setItem('auth_token', response.data.access_token);
          
          const user = response.data.user;
          localStorage.setItem('auth_user', JSON.stringify(user));
          
          this.isAuthenticatedSignal.set(true);
          this.currentUserSignal.set(user);
          this.tempUserIdSignal.set(null);
          sessionStorage.removeItem('temp_user_id');
        }
      })
    );
  }

  // Mengakhiri sesi login pengguna
  logout() {
    return this.api.post<any>('/logout').pipe(
      tap(() => {
        this.clearAuth();
      })
    );
  }

  // Membersihkan seluruh data sesi, token lokal, dan cache master data
  clearAuth() {
    localStorage.removeItem('auth_token');
    localStorage.removeItem('auth_user');
    this.isAuthenticatedSignal.set(false);
    this.currentUserSignal.set(null);
    this.masterDataService.clearAllCache();
  }

  // Mengambil token bearer dari localStorage
  getToken(): string | null {
    return localStorage.getItem('auth_token');
  }

  // ==========================================
  // ATURAN HAK AKSES RBAC & ABAC (SESUAI DOKUMEN SPESIFIKASI)
  // ==========================================

  // Mengambil nama role akun pengguna yang sedang login
  get userRole(): string {
    let role = this.currentUser()?.role || '';
    // Kompatibilitas mundur untuk sesi lama yang masih menyimpan nama 'Saksi TPS'
    if (role === 'Saksi TPS') {
      role = 'Pengawas TPS';
    }
    return role;
  }

  // Kelas 4: Super Administrator (IT & Security Master)
  get isSuperAdmin(): boolean {
    const r = this.userRole.toLowerCase();
    return r.includes('admin'); // Mencakup 'admin', 'administrator', 'super admin', 'super administrator', dll.
  }

  // Kelas 3: Administrator / Pimpinan (Ketua Komisioner & Koordinator Sekretariat)
  get isPimpinan(): boolean {
    const r = this.userRole.toLowerCase();
    return r.includes('ketua') || r.includes('koordinator sekretariat') || r.includes('pimpinan') || r === 'administrator / pimpinan';
  }

  // Kelas 2: Kepala Divisi / Kasubag / Kabag / Bendahara
  get isKepalaDivisi(): boolean {
    const r = this.userRole.toLowerCase();
    return r.includes('kordiv') || r.includes('kepala divisi') || r.includes('kasubag') || r.includes('kabag') || r.includes('bendahara');
  }

  // Kadiv P2H secara spesifik
  get isKadivP2H(): boolean {
    const r = this.userRole.toLowerCase();
    return r.includes('p2h') && (r.includes('kordiv') || r.includes('kepala divisi') || r.includes('kadiv'));
  }

  // Alias untuk Super Admin (Admin)
  get isAdmin(): boolean {
    return this.isSuperAdmin;
  }

  // Divisi SDMO secara spesifik
  get isSDMO(): boolean {
    return this.userRole.toLowerCase().includes('sdmo');
  }

  // Hak Akses Presensi Global (Hanya Admin, Ketua, Sekretaris, dan SDMO)
  get canViewAllPresensi(): boolean {
    const r = this.userRole.toLowerCase();
    return this.isAdmin || r.includes('ketua') || r.includes('sekretaris') || r.includes('sekretariat') || this.isSDMO;
  }

  // Kelas 1: Staf / Pegawai (Pelaksana Operasional)
  get isStaf(): boolean {
    const r = this.userRole.toLowerCase();
    return r.startsWith('staf') || r.includes('pegawai') || r.includes('panwascam') || r.includes('pkd');
  }

  // Hak Akses Approval (Staf TIDAK BISA approval, Pimpinan & Kepala Divisi BISA)
  get canApprove(): boolean {
    return this.isSuperAdmin || this.isPimpinan || this.isKepalaDivisi;
  }

  // Hak Hapus Log C1 (HANYA Kadiv P2H, Super Admin, dan Pimpinan)
  get canDeleteC1(): boolean {
    return this.isSuperAdmin || this.isPimpinan;
  }

  // Hak Edit Presensi/Absensi User Lain (HANYA Super Admin dan Pimpinan)
  get canEditPresensi(): boolean {
    return this.isSuperAdmin || this.isPimpinan;
  }

  // Hak Akses Soft Delete / Delete Arsip (Staf DILARANG delete, Kepala Divisi & Super Admin BISA)
  get canDeleteArsip(): boolean {
    return this.isSuperAdmin || this.isKepalaDivisi || this.isPimpinan;
  }

  // Hak Akses Audit Trail Forensik (Staf DILARANG akses audit log divisi lain/global)
  get canAccessAuditLog(): boolean {
    return this.isSuperAdmin || this.isPimpinan || this.isKepalaDivisi;
  }

  // Pengawas TPS (Tetap memakai nama isSaksiTps untuk menjaga kompatibilitas komponen yang sudah ada)
  get isSaksiTps(): boolean {
    const r = this.userRole.toLowerCase();
    return r.includes('pengawas tps') || r.includes('saksi') || r.includes('ptps');
  }

  // Divisi P2H Khusus
  get isP2H(): boolean {
    return this.userRole.toLowerCase().includes('p2h') || this.isPimpinan || this.isSuperAdmin;
  }

  // Hak Akses / Approval C1
  get canAccessC1(): boolean {
    const r = this.userRole.toLowerCase();
    const isP2H = r.includes('p2h');
    return isP2H || this.isSaksiTps || this.isSuperAdmin || this.isPimpinan || this.isKepalaDivisi || !!this.currentUser()?.divisi_id || r.includes('panwascam') || r.includes('pkd');
  }

  // Hak Akses Laporan Hasil Pengawasan (LHP)
  get canAccessLhp(): boolean {
    const r = this.userRole.toLowerCase();
    return !!this.currentUser() && (!!this.currentUser()?.divisi_id || this.isP2H || this.isKepalaDivisi || this.isStaf || this.isSaksiTps || r.includes('ptps'));
  }

  // Hak Kelola Tahapan Pemilu (Hanya Super Admin dan Ketua Bawaslu)
  get canManageTahapan(): boolean {
    return this.isSuperAdmin || this.userRole.toLowerCase().includes('ketua');
  }

  // Hak Menginput Data LHP (Pengguna selain tamu)
  get canWriteLhp(): boolean {
    return this.canAccessLhp && !this.userRole.toLowerCase().includes('tamu');
  }

  // Hak Ekspor Laporan Resmi Rekapitulasi Presensi dan Worklog
  get canExportReport(): boolean {
    return this.isSuperAdmin || this.isPimpinan || this.isKepalaDivisi || this.isStaf;
  }

  // Pengecekan peran Pengawas TPS
  get isPengawasTps(): boolean {
    return this.isSaksiTps;
  }

  // Pengecekan peran staf teknis divisi P2H
  get isStaffP2H(): boolean {
    const r = this.userRole.toLowerCase();
    return r.includes('p2h') && (r.includes('staf') || r.includes('pegawai'));
  }

  // Pengecekan apakah pengguna merupakan Admin atau Koordinator Divisi (Kordiv)
  get isAdminKordiv(): boolean {
    return this.isSuperAdmin || this.isKepalaDivisi;
  }

  // Hak menghapus dokumen LHPP (khusus Super Admin, Kadiv P2H, dan Pimpinan)
  get canDeleteLhpp(): boolean {
    return this.isSuperAdmin || this.isKadivP2H || this.isPimpinan;
  }

  // Hak akses modul pengawasan P2H
  get canAccessP2H(): boolean {
    return this.isP2H || this.isSuperAdmin || this.isPimpinan || this.isKepalaDivisi || this.isSaksiTps;
  }

  // ==========================================
  // HAK AKSES MODUL CAPSTONE: E-DISPOSISI & QR DIGITAL SIGN
  // ==========================================

  // Pengecekan apakah pengguna merupakan akun Tamu (Viewer)
  get isTamu(): boolean {
    return this.userRole.toLowerCase().includes('tamu');
  }

  // Hak mengakses menu Inbox Disposisi (seluruh pegawai internal selain PTPS)
  get canAccessDisposisi(): boolean {
    return !!this.currentUser() && !this.isSaksiTps;
  }

  // Hak membuat instruksi disposisi awal surat masuk (Pimpinan & Super Admin)
  get canCreateInitialDisposisi(): boolean {
    return !this.isTamu && (this.isSuperAdmin || this.isPimpinan);
  }

  // Hak meneruskan sub-disposisi berjenjang (Kepala Divisi/Kasubag, Pimpinan, & Super Admin)
  get canForwardDisposisi(): boolean {
    return !this.isTamu && (this.isSuperAdmin || this.isPimpinan || this.isKepalaDivisi);
  }

  // Hak melakukan pengesahan elektronik & stamping QR-Code SHA-256 pada PDF (Pimpinan & Super Admin)
  get canSignQr(): boolean {
    return !this.isTamu && (this.isSuperAdmin || this.isPimpinan);
  }

  // ==========================================
  // HAK AKSES MODUL OPSI 1: E-SURAT KELUAR & PARAF BERJENJANG
  // ==========================================

  // Peran spesifik Ketua Bawaslu (tahap persetujuan final & penomoran surat resmi)
  get isKetuaBawaslu(): boolean {
    return this.userRole.toLowerCase().includes('ketua');
  }

  // Peran spesifik Koordinator Sekretariat / Kasek (tahap paraf tingkat II)
  get isKoordinatorSekretariat(): boolean {
    const r = this.userRole.toLowerCase();
    return r.includes('koordinator sekretariat') || r.includes('koorsek') || r.includes('kasek');
  }

  // Hak mengakses menu E-Surat Keluar & Paraf (seluruh aparatur internal non-PTPS)
  get canAccessSuratKeluar(): boolean {
    return !!this.currentUser() && !this.isSaksiTps;
  }

  // Hak membuat dan mengubah draft surat keluar (seluruh aparatur internal kecuali Tamu & PTPS)
  get canCreateSuratKeluar(): boolean {
    return !this.isTamu && !this.isSaksiTps && !!this.currentUser();
  }

  // Hak memaraf tingkat I (Kepala Divisi / Kordiv / Kasubag atau Super Admin)
  get canParafKadiv(): boolean {
    return !this.isTamu && (this.isKepalaDivisi || this.isSuperAdmin);
  }

  // Hak memaraf tingkat II (Koordinator Sekretariat atau Super Admin)
  get canParafKoorsek(): boolean {
    return !this.isTamu && (this.isKoordinatorSekretariat || this.isSuperAdmin);
  }

  // Hak persetujuan final, penomoran otomatis, dan penerbitan surat keluar ber-QR (Ketua / Super Admin)
  get canPublishSuratKeluar(): boolean {
    return !this.isTamu && (this.isKetuaBawaslu || this.isSuperAdmin);
  }

  // ==========================================
  // HAK AKSES MODUL OPSI 4: AGENDA RAPAT & E-NOTULENSI
  // ==========================================

  // Hak mengakses menu Agenda Rapat, Daftar Hadir, & E-Notulensi (seluruh aparatur internal non-PTPS)
  get canAccessRapat(): boolean {
    return !!this.currentUser() && !this.isSaksiTps;
  }

  // Hak membuat agenda rapat baru (seluruh aparatur internal kecuali Tamu & PTPS)
  get canCreateRapat(): boolean {
    return !this.isTamu && !this.isSaksiTps && !!this.currentUser();
  }
}
