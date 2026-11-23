import { Injectable, inject, computed, signal, DestroyRef } from '@angular/core';
import { WfhService } from '../../../../core/services/wfh/wfh.service';
import { AuthService } from '../../../../core/services/auth.service';
import { MatSnackBar } from '@angular/material/snack-bar';
import { MatDialog } from '@angular/material/dialog';
import { finalize } from 'rxjs/operators';
import { ConfirmDialogComponent } from '../../../../shared/components/molecules/confirm-dialog/confirm-dialog.component';

/**
 * Interface struktur state untuk modul presensi
 */
export interface PresensiState {
  data: any[];
  isLoading: boolean;
  error: string | null;
  startDate: Date | null;
  endDate: Date | null;
  isCheckedIn: boolean;
  isCheckedOut: boolean;
  presensiId: string | null;
  absence: string | null;
  isCheckingIn: boolean;
  isCheckingOut: boolean;
  isGettingLocation: boolean;
  tipeKehadiranHariIni: string | null;
  isLiburHariIni: boolean;
  keteranganLibur: string | null;
}

/**
 * Interface struktur state untuk modul worklog (laporan kerja harian)
 */
export interface WorklogState {
  data: any[];
  isLoading: boolean;
  error: string | null;
  startDate: Date | null;
  endDate: Date | null;
  isSubmitting: boolean;
}

/**
 * Interface struktur state untuk formulir pengajuan izin/sakit
 */
export interface IzinState {
  isSubmitting: boolean;
}

/**
 * Facade State Management Dashboard WFH/WFO
 * Mengelola state reaktif (Angular Signals) dan menghubungkan komponen UI dengan HTTP Service backend.
 */
@Injectable({ providedIn: 'root' })
export class WfhDashboardFacade {
  private wfhService = inject(WfhService);
  private authService = inject(AuthService);
  private snackBar = inject(MatSnackBar);
  private dialog = inject(MatDialog);
  private destroyRef = inject(DestroyRef);

  // Sinyal State Reaktif (Angular Signals)
  private statePresensi = signal<PresensiState>({
    data: [], isLoading: false, error: null, startDate: null, endDate: null,
    isCheckedIn: false, isCheckedOut: false, presensiId: null, absence: null,
    isCheckingIn: false, isCheckingOut: false, isGettingLocation: false,
    tipeKehadiranHariIni: null, isLiburHariIni: false, keteranganLibur: null
  });

  private stateWorklog = signal<WorklogState>({
    data: [], isLoading: false, error: null, startDate: null, endDate: null,
    isSubmitting: false
  });

  private stateIzin = signal<IzinState>({ isSubmitting: false });

  // Selector Komputasi (Computed Signals) untuk Komponen UI
  presensiData = computed(() => this.statePresensi().data);
  presensiIsLoading = computed(() => this.statePresensi().isLoading);
  absence = computed(() => this.statePresensi().absence);
  hasTodayRecord = computed(() => !!this.statePresensi().presensiId);
  isCheckedIn = computed(() => this.statePresensi().isCheckedIn);
  isCheckedOut = computed(() => this.statePresensi().isCheckedOut);
  isCheckingIn = computed(() => this.statePresensi().isCheckingIn);
  isCheckingOut = computed(() => this.statePresensi().isCheckingOut);
  isGettingLocation = computed(() => this.statePresensi().isGettingLocation);
  startDatePresensi = computed(() => this.statePresensi().startDate);
  endDatePresensi = computed(() => this.statePresensi().endDate);
  tipeKehadiranHariIni = computed(() => this.statePresensi().tipeKehadiranHariIni);
  isLiburHariIni = computed(() => this.statePresensi().isLiburHariIni);
  keteranganLibur = computed(() => this.statePresensi().keteranganLibur);

  worklogData = computed(() => this.stateWorklog().data);
  worklogIsLoading = computed(() => this.stateWorklog().isLoading);
  isSubmittingWorklog = computed(() => this.stateWorklog().isSubmitting);
  startDateWorklog = computed(() => this.stateWorklog().startDate);
  endDateWorklog = computed(() => this.stateWorklog().endDate);

  isSubmittingIzin = computed(() => this.stateIzin().isSubmitting);

  // Selector Hak Akses & Peran Pengguna (RBAC)
  isAdmin = computed(() => this.authService.isAdmin);
  isPTPS = computed(() => {
    const user = this.authService.currentUser();
    return user?.role === 'PTPS' || user?.role === 'Saksi TPS';
  });
  canApprove = computed(() => this.authService.canApprove);
  canViewOthersPresensi = computed(() => this.authService.canViewAllPresensi);
  canViewOthersWorklog = computed(() => this.authService.isAdmin || this.authService.isPimpinan || this.authService.isKepalaDivisi);
  currentUser = computed(() => this.authService.currentUser());

  // Menampilkan notifikasi popup (snackBar) ke layar pengguna
  private showMessage(message: string) {
    this.snackBar.open(message, 'Tutup', { duration: 6000, horizontalPosition: 'end', verticalPosition: 'bottom' });
  }

  // Helper konversi objek Date ke format string tanggal "YYYY-MM-DD"
  private dateOnly(date: Date | null): string | undefined {
    if (!date) return undefined;
    return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;
  }

  // Metode Aksi (Pemanggilan API & Orkestrasi State)

  // Memuat status kehadiran dan informasi hari libur nasional untuk hari ini
  loadStatusHariIni() {
    this.wfhService.getStatusHariIni().subscribe({
      next: (res) => {
        this.statePresensi.update(s => ({
          ...s,
          tipeKehadiranHariIni: res.tipe_kehadiran,
          isLiburHariIni: res.is_holiday,
          keteranganLibur: res.keterangan_libur
        }));
      }
    });
  }

  // Memuat daftar riwayat presensi pegawai dengan filter rentang tanggal
  loadPresensi(startDate?: Date | null, endDate?: Date | null) {
    this.statePresensi.update(s => ({ ...s, isLoading: true, startDate: startDate !== undefined ? startDate : s.startDate, endDate: endDate !== undefined ? endDate : s.endDate }));
    const sDate = this.dateOnly(this.statePresensi().startDate);
    const eDate = this.dateOnly(this.statePresensi().endDate);

    this.wfhService.getPresensi(sDate, eDate)
      .pipe(finalize(() => this.statePresensi.update(s => ({ ...s, isLoading: false }))))
      .subscribe({
        next: (res) => {
          const data = res.data || [];
          const myTodayLog = res.today;
          const absence = ['Sakit', 'Izin', 'Cuti'].includes(myTodayLog?.status_ci) ? myTodayLog.status_ci : null;
          this.statePresensi.update(s => ({
            ...s, data, error: null,
            absence,
            isCheckedIn: !!myTodayLog && !absence,
            isCheckedOut: !absence && !!myTodayLog?.timestamp_checkout,
            presensiId: myTodayLog ? myTodayLog.presensi_id : null
          }));
        },
        error: (err) => {
          this.statePresensi.update(s => ({ ...s, data: [], error: err.error?.message || 'Gagal memuat presensi' }));
        }
      });
  }

  // Memuat daftar laporan kerja harian (worklog) pegawai
  loadWorklogs(startDate?: Date | null, endDate?: Date | null) {
    this.stateWorklog.update(s => ({ ...s, isLoading: true, startDate: startDate !== undefined ? startDate : s.startDate, endDate: endDate !== undefined ? endDate : s.endDate }));
    const sDate = this.dateOnly(this.stateWorklog().startDate);
    const eDate = this.dateOnly(this.stateWorklog().endDate);

    this.wfhService.getWorklogs(sDate, eDate)
      .pipe(finalize(() => this.stateWorklog.update(s => ({ ...s, isLoading: false }))))
      .subscribe({
        next: (res) => {
          this.stateWorklog.update(s => ({ ...s, data: res.data || [], error: null }));
        },
        error: (err) => {
          this.stateWorklog.update(s => ({ ...s, data: [], error: err.error?.message || 'Gagal memuat worklogs' }));
        }
      });
  }

  // Memproses absensi masuk (check-in) dengan foto swafoto dan koordinat GPS
  processCheckin(file: File, coords: string) {
    this.statePresensi.update(s => ({ ...s, isCheckingIn: true, isGettingLocation: false }));
    const formData = new FormData();
    formData.append('selfie_image', file);
    formData.append('gps_koordinat', coords);
    formData.append('liveness_score', '0.95');

    this.wfhService.checkIn(formData).subscribe({
      next: () => {
        this.statePresensi.update(s => ({ ...s, isCheckingIn: false }));
        this.showMessage('Foto berhasil diunggah. Check-in berhasil pada lokasi: ' + coords);
        this.loadPresensi();
      },
      error: (err) => {
        this.statePresensi.update(s => ({ ...s, isCheckingIn: false }));
        this.showMessage(err.error?.message || 'Gagal mengirim data Check In. Pastikan server API berjalan.');
      }
    });
  }

  // Memproses absensi pulang (check-out) dengan foto swafoto dan koordinat GPS
  processCheckout(file: File, coords: string) {
    this.statePresensi.update(s => ({ ...s, isCheckingOut: true, isGettingLocation: false }));
    const formData = new FormData();
    formData.append('selfie_image', file);
    formData.append('gps_koordinat', coords);
    formData.append('liveness_score', '0.95');
    formData.append('presensi_id', this.statePresensi().presensiId || '');

    this.wfhService.checkOut(formData).subscribe({
      next: () => {
        this.statePresensi.update(s => ({ ...s, isCheckingOut: false }));
        this.showMessage('Foto berhasil diunggah. Check-out berhasil pada lokasi: ' + coords);
        this.loadPresensi();
      },
      error: (err) => {
        this.statePresensi.update(s => ({ ...s, isCheckingOut: false }));
        this.showMessage(err.error?.message || 'Gagal mengirim data Check Out. Pastikan server API berjalan.');
      }
    });
  }

  // Mengatur status indikator loading saat mendeteksi koordinat GPS
  setGettingLocation(status: boolean) {
    this.statePresensi.update(s => ({ ...s, isGettingLocation: status }));
  }

  // Mengajukan laporan kerja harian (worklog) baru beserta berkas lampiran
  submitWorklog(activity: string, file: File | null) {
    this.stateWorklog.update(s => ({ ...s, isSubmitting: true }));
    const formData = new FormData();
    formData.append('tgl_kerja', this.dateOnly(new Date())!);
    formData.append('rincian_aktivitas', activity);
    if (file) formData.append('file_lampiran', file);

    return this.wfhService.submitWorklog(formData).pipe(
      finalize(() => this.stateWorklog.update(s => ({ ...s, isSubmitting: false })))
    );
  }

  // Memperbarui isi laporan kerja harian yang telah diajukan
  updateWorklog(id: string, activity: string, file: File | null) {
    this.stateWorklog.update(s => ({ ...s, isSubmitting: true }));
    const formData = new FormData();
    formData.append('rincian_aktivitas', activity);
    if (file) formData.append('file_lampiran', file);

    return this.wfhService.updateWorklog(id, formData).pipe(
      finalize(() => this.stateWorklog.update(s => ({ ...s, isSubmitting: false })))
    );
  }

  // Menghapus laporan kerja harian
  deleteWorklog(id: string) {
    return this.wfhService.deleteWorklog(id);
  }

  // Menyetujui atau meminta revisi laporan kerja harian oleh atasan
  approveWorklog(id: string, status: 'Approved' | 'Revised', notes?: string) {
    return this.wfhService.approveWorklog(id, status, notes);
  }

  // Mengajukan permohonan izin atau sakit disertai dokumen surat bukti
  submitIzin(jenisIzin: string, keterangan: string, file: File) {
    this.stateIzin.update(s => ({ ...s, isSubmitting: true }));
    const formData = new FormData();
    formData.append('jenis_izin', jenisIzin);
    formData.append('keterangan_izin', keterangan);
    formData.append('file_lampiran', file);

    return this.wfhService.submitIzin(formData).pipe(
      finalize(() => this.stateIzin.update(s => ({ ...s, isSubmitting: false })))
    );
  }

  // Mengubah status presensi pegawai (khusus wewenang Admin)
  updatePresensiStatus(id: string, statusCI: string, statusCO: string) {
    return this.wfhService.updatePresensi(id, { status_ci: statusCI, status_co: statusCO });
  }

  // Menghapus catatan presensi (khusus wewenang Admin/Pimpinan)
  deletePresensi(id: string) {
    return this.wfhService.deletePresensi(id);
  }
}
