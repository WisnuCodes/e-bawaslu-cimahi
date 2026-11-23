import { Component, inject, OnInit, OnDestroy, ViewChild } from '@angular/core';
import { CommonModule } from '@angular/common';
import { FormsModule, ReactiveFormsModule, FormBuilder, FormGroup, Validators } from '@angular/forms';
import { WfhDashboardFacade } from './wfh-dashboard.facade';

// Impor Komponen Angular Material
import { MatCardModule } from '@angular/material/card';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatInputModule } from '@angular/material/input';
import { MatButtonModule } from '@angular/material/button';
import { MatIconModule } from '@angular/material/icon';
import { MatTabsModule } from '@angular/material/tabs';
import { MatSelectModule } from '@angular/material/select';
import { MatSnackBar } from '@angular/material/snack-bar';

// Komponen Presentasional (Dumb Components)
import { WfhPresensiActionComponent } from './components/wfh-presensi-action/wfh-presensi-action.component';
import { WfhPresensiTableComponent } from './components/wfh-presensi-table/wfh-presensi-table.component';
import { WfhWorklogFormComponent } from './components/wfh-worklog-form/wfh-worklog-form.component';
import { WfhWorklogTableComponent } from './components/wfh-worklog-table/wfh-worklog-table.component';

import { MatProgressSpinnerModule } from '@angular/material/progress-spinner';
import { MatDialog, MatDialogModule } from '@angular/material/dialog';
import { PromptDialogComponent } from '../../../../shared/components/molecules/prompt-dialog/prompt-dialog.component';

@Component({
  selector: 'app-wfh-dashboard',
  standalone: true,
  imports: [
    CommonModule, 
    ReactiveFormsModule, 
    MatCardModule, 
    MatButtonModule, 
    MatIconModule, 
    MatTabsModule, 
    MatFormFieldModule, 
    MatInputModule, 
    MatSelectModule,
    MatProgressSpinnerModule,
    MatDialogModule,
    WfhPresensiActionComponent,
    WfhWorklogFormComponent,
    WfhPresensiTableComponent,
    WfhWorklogTableComponent
  ],
  templateUrl: './wfh-dashboard.component.html',
  styleUrl: './wfh-dashboard.component.css'
})
export class WfhDashboardComponent implements OnInit, OnDestroy {
  public facade = inject(WfhDashboardFacade);
  private fb = inject(FormBuilder);
  private snackBar = inject(MatSnackBar);
  private dialog = inject(MatDialog);

  // State lokal komponen untuk variabel UI non-global
  currentTime: Date = new Date();
  private timerId: any;

  // Mode kamera: absensi masuk (checkin) atau pulang (checkout)
  captureMode: 'checkin' | 'checkout' = 'checkin';
  isCameraOpen = false;

  presensiDisplayedColumns: string[] = [];
  worklogDisplayedColumns: string[] = [];

  // State untuk edit data presensi (khusus Admin)
  editingPresensiId: string | null = null;
  editPresensiStatusCI = '';
  editPresensiStatusCO = '';

  // State untuk mode ubah (edit) worklog
  isEditMode = false;
  editWorklogId: string | null = null;
  editWorklogActivity = '';
  worklogError = '';
  @ViewChild(WfhWorklogFormComponent) worklogFormComponent?: WfhWorklogFormComponent;

  // State untuk formulir pengajuan izin/sakit
  showIzinForm = false;
  izinForm: FormGroup = this.fb.group({
    jenis_izin: ['Sakit', Validators.required],
    keterangan_izin: ['', [Validators.required, Validators.pattern(/\S/), Validators.maxLength(2000)]]
  });
  selectedIzinFile: File | null = null;
  izinError = '';
  izinFileInputValue = ''; // Variabel untuk mengosongkan nilai input file secara programatis

  // Tombol check-out dinonaktifkan di luar jam pulang (sebelum pukul 16:00 WIB)
  get isCheckoutDisabled(): boolean {
    const hours = this.currentTime.getHours();
    const minutes = this.currentTime.getMinutes();
    const timeInMinutes = hours * 60 + minutes;
    // Batas jam: 08:00 (menit ke-480) dan 16:00 (menit ke-960)
    return timeInMinutes >= 480 && timeInMinutes < 960;
  }

  ngOnInit() {
    // Jalankan timer untuk memperbarui jam digital secara real-time setiap 1 detik
    this.timerId = setInterval(() => {
      this.currentTime = new Date();
    }, 1000);

    // Inisialisasi kolom tabel presensi dan worklog sesuai hak akses pengguna
    if (!this.facade.canViewOthersPresensi()) {
      this.presensiDisplayedColumns = ['jabatan', 'tanggal', 'jam_masuk', 'foto_masuk', 'status_ci', 'jam_keluar', 'foto_keluar', 'status_co', 'keterangan_izin', 'lokasi'];
    } else {
      this.presensiDisplayedColumns = ['nama', 'jabatan', 'tanggal', 'jam_masuk', 'foto_masuk', 'status_ci', 'jam_keluar', 'foto_keluar', 'status_co', 'keterangan_izin', 'lokasi'];
      if (this.facade.isAdmin()) {
        this.presensiDisplayedColumns.push('aksi');
      }
    }

    if (this.facade.canApprove() || this.facade.canViewOthersWorklog()) {
      this.worklogDisplayedColumns = ['nama', 'jabatan', 'tanggal', 'aktivitas', 'lampiran', 'status', 'aksi'];
    } else {
      this.worklogDisplayedColumns = ['jabatan', 'tanggal', 'aktivitas', 'lampiran', 'status', 'aksi'];
    }

    // Muat data status hari ini, daftar worklog, dan riwayat presensi
    this.facade.loadStatusHariIni();
    this.facade.loadWorklogs();
    this.facade.loadPresensi();
  }

  ngOnDestroy() {
    // Bersihkan timer interval saat komponen dihancurkan
    if (this.timerId) {
      clearInterval(this.timerId);
    }
  }

  // --- Aksi Kamera dan Presensi ---
  onOpenCamera(mode: 'checkin' | 'checkout') {
    this.captureMode = mode;
    this.isCameraOpen = true;
  }

  onStopCamera() {
    this.isCameraOpen = false;
  }

  // Menangani pengambilan foto absensi dan deteksi koordinat GPS pengguna
  onCapturePhoto(file: File) {
    this.facade.setGettingLocation(true);
    
    if (navigator.geolocation) {
      navigator.geolocation.getCurrentPosition(
        (position) => {
          const coords = `${position.coords.latitude}, ${position.coords.longitude}`;
          if (this.captureMode === 'checkin') {
            this.facade.processCheckin(file, coords);
          } else {
            this.facade.processCheckout(file, coords);
          }
        },
        (error) => {
          console.error('Error getting location:', error);
          this.facade.setGettingLocation(false);
          this.snackBar.open('Gagal mendapatkan lokasi. Pastikan izin lokasi (GPS) diaktifkan di browser Anda.', 'Tutup', { duration: 5000 });
        },
        { enableHighAccuracy: true, timeout: 10000, maximumAge: 0 }
      );
    } else {
      this.facade.setGettingLocation(false);
      this.snackBar.open('Geolokasi tidak didukung oleh browser ini.', 'Tutup', { duration: 5000 });
    }
  }

  // --- Aksi Formulir dan Manajemen Worklog ---
  onSubmitWorklog(event: { activity: string, file: File | null }) {
    if (this.facade.isSubmittingWorklog()) return;
    this.worklogError = '';
    const editing = this.isEditMode && !!this.editWorklogId;
    const request = editing
      ? this.facade.updateWorklog(this.editWorklogId!, event.activity, event.file)
      : this.facade.submitWorklog(event.activity, event.file);
    request.subscribe({
      next: () => {
        this.snackBar.open(editing ? 'Worklog berhasil diperbarui.' : 'Worklog berhasil dikirim.', 'Tutup', { duration: 4000 });
        this.cancelEditWorklog();
        this.facade.loadWorklogs();
      },
      error: (err) => {
        this.worklogError = err.error?.errors
          ? (Object.values(err.error.errors).flat() as string[]).join(' ')
          : err.error?.message || 'Worklog gagal dikirim. Periksa koneksi lalu coba lagi.';
      }
    });
  }

  onEditWorklog(log: any) {
    if (this.facade.isSubmittingWorklog()) return;
    this.worklogError = '';
    this.worklogFormComponent?.resetForm();
    this.isEditMode = true;
    this.editWorklogId = log.worklog_id;
    this.editWorklogActivity = log.rincian_aktivitas || log.activity;
    window.scrollTo({ top: 0, behavior: 'smooth' });
  }

  cancelEditWorklog() {
    this.worklogError = '';
    this.worklogFormComponent?.resetForm();
    this.isEditMode = false;
    this.editWorklogId = null;
    this.editWorklogActivity = '';
  }

  onDeleteWorklog(id: string) {
    if (confirm('Yakin ingin menghapus laporan kerja ini?')) {
      this.facade.deleteWorklog(id).subscribe({
        next: () => {
          this.snackBar.open('Worklog berhasil dihapus.', 'Tutup', { duration: 3000 });
          this.facade.loadWorklogs();
        },
        error: () => this.snackBar.open('Gagal menghapus worklog.', 'Tutup', { duration: 3000 })
      });
    }
  }

  // Menangani peninjauan worklog (Disetujui atau Diminta Revisi disertai catatan)
  onApproveWorklog(event: {id: string, status: 'Approved' | 'Revised'}) {
    if (event.status === 'Revised') {
      const dialogRef = this.dialog.open(PromptDialogComponent, {
        width: '400px',
        disableClose: true,
        data: {
          title: 'Catatan Revisi',
          message: 'Silakan berikan catatan mengenai bagian laporan yang perlu direvisi oleh pegawai.',
          inputLabel: 'Catatan',
          inputPlaceholder: 'Tuliskan catatan revisi...',
          confirmText: 'Simpan',
          required: true
        }
      });

      dialogRef.afterClosed().subscribe(note => {
        if (note !== null && note !== undefined) {
          this.processApproveWorklog(event.id, event.status, note);
        }
      });
    } else {
      this.processApproveWorklog(event.id, event.status, '');
    }
  }

  private processApproveWorklog(id: string, status: 'Approved' | 'Revised', catatan: string) {
    this.facade.approveWorklog(id, status, catatan).subscribe({
      next: () => {
        this.snackBar.open(`Status laporan berhasil diubah menjadi ${status}.`, 'Tutup', { duration: 3000 });
        this.facade.loadWorklogs();
      },
      error: () => this.snackBar.open('Gagal mengubah status laporan.', 'Tutup', { duration: 3000 })
    });
  }

  // --- Aksi Tabel Presensi ---
  onEditPresensi(presensi: any) {
    this.editingPresensiId = presensi.presensi_id;
    this.editPresensiStatusCI = presensi.status_ci || 'Hadir';
    this.editPresensiStatusCO = presensi.status_co || 'Hadir';
  }

  cancelEditPresensi() {
    this.editingPresensiId = null;
    this.editPresensiStatusCI = '';
    this.editPresensiStatusCO = '';
  }

  onSavePresensi(event: { id: string, statusCI: string, statusCO: string }) {
    this.facade.updatePresensiStatus(event.id, event.statusCI, event.statusCO).subscribe({
      next: () => {
        this.editingPresensiId = null;
        this.facade.loadPresensi();
      }
    });
  }

  // --- Aksi Pengajuan Izin dan Sakit ---
  toggleIzinForm() {
    if (this.facade.isSubmittingIzin()) return;
    this.izinError = '';
    this.showIzinForm = !this.showIzinForm;
    if (!this.showIzinForm) this.cancelIzin();
  }

  cancelIzin() {
    this.showIzinForm = false;
    this.izinForm.reset({ jenis_izin: 'Sakit' });
    this.selectedIzinFile = null;
    this.izinFileInputValue = '';
  }

  onIzinFileSelected(event: Event) {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0];
    this.izinError = '';
    this.selectedIzinFile = null;
    if (!file) return;
    if (!/\.(pdf|jpe?g|png)$/i.test(file.name) || file.size > 2 * 1024 * 1024) {
      this.izinError = 'Gunakan file PDF, JPG, atau PNG dengan ukuran maksimal 2 MB.';
      input.value = '';
      return;
    }
    this.selectedIzinFile = file;
  }

  submitIzin() {
    if (this.facade.isSubmittingIzin()) return;
    this.izinError = '';
    if (this.izinForm.invalid || !this.selectedIzinFile) {
      this.izinForm.markAllAsTouched();
      this.izinError = 'Lengkapi jenis ketidakhadiran, keterangan, dan lampiran.';
      return;
    }

    this.facade.submitIzin(this.izinForm.value.jenis_izin, this.izinForm.value.keterangan_izin.trim(), this.selectedIzinFile).subscribe({
      next: (res) => {
        this.snackBar.open(res.message || 'Pengajuan berhasil dicatat.', 'Tutup', { duration: 4000 });
        this.cancelIzin();
        this.facade.loadPresensi();
      },
      error: (err) => {
        const errors = err.error?.errors;
        this.izinError = errors
          ? (Object.values(errors).flat() as string[]).join(' ')
          : err.error?.message || 'Pengajuan gagal dikirim. Periksa koneksi lalu coba lagi.';
      }
    });
  }

  // --- Ekspor Data ke Format CSV ---
  exportPresensi() {
    let csvData = 'Nama Pegawai,Jabatan,Waktu Check-In,Status CI,Waktu Check-Out,Status CO,Koordinat GPS\n';
    this.facade.presensiData().forEach((p: any) => {
      const nama = `"${p.nama_pegawai || 'Anda'}"`;
      const jabatan = `"${p.role || '-'}"`;
      const ci = `"${p.timestamp_checkin || '-'}"`;
      const stCI = `"${p.status_ci || 'Hadir'}"`;
      const co = `"${p.timestamp_checkout || '-'}"`;
      const stCO = `"${p.status_co || '-'}"`;
      const gps = `"${p.gps_koordinat || '-'}"`;
      csvData += `${nama},${jabatan},${ci},${stCI},${co},${stCO},${gps}\n`;
    });
    this.triggerDownload(csvData, `Laporan_Presensi_${new Date().toISOString().split('T')[0]}.csv`);
  }

  exportWorklog() {
    let csvData = 'Nama Pegawai,Jabatan,Tanggal,Aktivitas,Status\n';
    this.facade.worklogData().forEach((log: any) => {
      const nama = `"${log.nama_pegawai || 'Anda'}"`;
      const jabatan = `"${log.role || '-'}"`;
      const tgl = `"${log.created_at || '-'}"`;
      const aktivitas = `"${(log.rincian_aktivitas || log.activity || '').replace(/"/g, '""')}"`;
      const status = `"${log.status_approval || 'Pending'}"`;
      csvData += `${nama},${jabatan},${tgl},${aktivitas},${status}\n`;
    });
    this.triggerDownload(csvData, `Laporan_Worklog_${new Date().toISOString().split('T')[0]}.csv`);
  }

  private triggerDownload(csvData: string, filename: string) {
    const blob = new Blob(['\ufeff' + csvData], { type: 'text/csv;charset=utf-8;' });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = filename;
    document.body.appendChild(a);
    a.click();
    setTimeout(() => {
      document.body.removeChild(a);
      window.URL.revokeObjectURL(url);
    }, 0);
  }
}
