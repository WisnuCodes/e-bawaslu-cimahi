import { Component, OnInit, inject } from '@angular/core';
import { CommonModule } from '@angular/common';
import { FormsModule } from '@angular/forms';
import { ActivatedRoute, RouterModule } from '@angular/router';
import { MatCardModule } from '@angular/material/card';
import { MatButtonModule } from '@angular/material/button';
import { MatIconModule } from '@angular/material/icon';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatInputModule } from '@angular/material/input';
import { MatSelectModule } from '@angular/material/select';
import { MatProgressSpinnerModule } from '@angular/material/progress-spinner';
import { MatTooltipModule } from '@angular/material/tooltip';
import { MatSnackBar } from '@angular/material/snack-bar';
import { AuthService } from '../../../../core/services/auth.service';
import {
  DisposisiService,
  DisposisiItem,
  DisposisiInboxSummary
} from '../../../../core/services/disposisi/disposisi.service';
import { DisposisiModalComponent } from './components/disposisi-modal/disposisi-modal.component';
import { DisposisiTimelineComponent } from './components/disposisi-timeline/disposisi-timeline.component';
import {
  DisposisiBalasanContext,
  SuratKeluarFormModalComponent
} from '../surat-keluar-dashboard/components/surat-keluar-form-modal/surat-keluar-form-modal.component';
import { RapatPrefillContext } from '../../../../core/services/rapat/rapat.service';
import { RapatFormModalComponent } from '../rapat-dashboard/components/rapat-form-modal/rapat-form-modal.component';

@Component({
  selector: 'app-disposisi-dashboard',
  standalone: true,
  imports: [
    CommonModule,
    FormsModule,
    RouterModule,
    MatCardModule,
    MatButtonModule,
    MatIconModule,
    MatFormFieldModule,
    MatInputModule,
    MatSelectModule,
    MatProgressSpinnerModule,
    MatTooltipModule,
    DisposisiModalComponent,
    DisposisiTimelineComponent,
    SuratKeluarFormModalComponent,
    RapatFormModalComponent
  ],
  templateUrl: './disposisi-dashboard.component.html',
  styleUrl: './disposisi-dashboard.component.css'
})
export class DisposisiDashboardComponent implements OnInit {
  public authService = inject(AuthService);
  public disposisiService = inject(DisposisiService);
  private route = inject(ActivatedRoute);
  private snackBar = inject(MatSnackBar);

  activeTab: 'inbox' | 'sent' | 'monitoring' = 'inbox';
  filterStatus = '';
  filterSifat = '';
  filterDeadline: '' | 'due_soon' | 'overdue' = '';
  searchQuery = '';

  items: DisposisiItem[] = [];
  summary: DisposisiInboxSummary = {
    total_inbox: 0,
    unread_count: 0,
    read_count: 0,
    in_progress_count: 0,
    completed_count: 0,
    due_soon_count: 0,
    overdue_count: 0,
    total_sent: 0
  };
  isLoading = false;

  // State modal detail disposisi
  showDetailModal = false;
  isLoadingDetail = false;
  selectedDisposisi: DisposisiItem | null = null;

  // State aksi penyelesaian (COMPLETED)
  showCompleteForm = false;
  laporanTindakLanjut = '';
  buktiFile: File | null = null;
  buktiError = '';
  selectedBalasanDraftId = '';
  isUpdatingStatus = false;

  // State modal Buat Surat Balasan / Tindak Lanjut (Integrasi 2-Arah Opsi 1)
  showBalasanModal = false;
  balasanContext: DisposisiBalasanContext | null = null;

  // State modal Jadwalkan Rapat Tindak Lanjut (Integrasi 3-Arah Opsi 4)
  showRapatModal = false;
  rapatPrefillContext: RapatPrefillContext | null = null;

  // State pembatalan disposisi (CANCELLED)
  showCancelForm = false;
  alasanBatal = '';
  isCancelling = false;

  // State cetak PDF
  isPrintingPdf = false;

  // State modal teruskan sub-disposisi & timeline penuh dokumen
  showForwardModal = false;
  forwardParent: DisposisiItem | null = null;
  showTimelineModal = false;
  timelineDokumenId: string | null = null;

  ngOnInit(): void {
    // Sinkronkan filter awal dari query params apabila dinavigasi dari widget Dashboard
    const params = this.route.snapshot.queryParamMap;
    const tabParam = params.get('tab');
    if (tabParam === 'sent' || (tabParam === 'monitoring' && this.canMonitorAll) || tabParam === 'inbox') {
      this.activeTab = tabParam;
    }
    const statusParam = params.get('status');
    if (statusParam) this.filterStatus = statusParam.toUpperCase();
    const sifatParam = params.get('sifat');
    if (sifatParam) this.filterSifat = sifatParam.toUpperCase();
    const deadlineParam = params.get('deadline');
    if (deadlineParam === 'due_soon' || deadlineParam === 'overdue') {
      this.filterDeadline = deadlineParam;
    }

    this.loadDisposisi();
  }

  get canMonitorAll(): boolean {
    return this.authService.isSuperAdmin || this.authService.isPimpinan;
  }

  get currentUserId(): string {
    return this.authService.currentUser()?.user_id || this.authService.currentUser()?.id || '';
  }

  switchTab(tab: 'inbox' | 'sent' | 'monitoring'): void {
    if (this.activeTab === tab) return;
    this.activeTab = tab;
    this.loadDisposisi();
  }

  loadDisposisi(): void {
    this.isLoading = true;
    this.disposisiService.getInbox({
      tab: this.activeTab,
      status: this.filterStatus || undefined,
      sifat: this.filterSifat || undefined,
      deadline: this.filterDeadline || undefined,
      search: this.searchQuery.trim() || undefined
    }).subscribe({
      next: res => {
        this.items = res.data || [];
        if (res.meta?.summary) {
          this.summary = res.meta.summary;
        }
        this.isLoading = false;
      },
      error: err => {
        this.items = [];
        this.isLoading = false;
        this.notify(err.error?.message || 'Gagal memuat daftar disposisi.', 'error');
      }
    });
  }

  resetFilters(): void {
    this.filterStatus = '';
    this.filterSifat = '';
    this.filterDeadline = '';
    this.searchQuery = '';
    this.loadDisposisi();
  }

  // Membuka modal detail disposisi (otomatis menandai READ apabila penerima membuka pertama kali)
  openDetail(item: DisposisiItem): void {
    this.showDetailModal = true;
    this.isLoadingDetail = true;
    this.selectedDisposisi = item;
    this.showCompleteForm = false;
    this.showCancelForm = false;
    this.laporanTindakLanjut = '';
    this.buktiFile = null;
    this.buktiError = '';
    this.selectedBalasanDraftId = '';
    this.alasanBatal = '';

    const wasPendingRecipient = item.status === 'PENDING' && item.penerima_id === this.currentUserId;

    this.disposisiService.getDetail(item.id).subscribe({
      next: res => {
        this.selectedDisposisi = res.data;
        this.isLoadingDetail = false;
        // Perbarui daftar dan badge unread bila status berubah otomatis PENDING -> READ
        if (wasPendingRecipient) {
          this.loadDisposisi();
        }
      },
      error: err => {
        this.isLoadingDetail = false;
        this.showDetailModal = false;
        this.notify(err.error?.message || 'Gagal membuka detail disposisi.', 'error');
      }
    });
  }

  closeDetail(): void {
    this.showDetailModal = false;
    this.selectedDisposisi = null;
  }

  // Hak aksi pada detail disposisi
  isRecipient(d: DisposisiItem | null): boolean {
    if (!d) return false;
    return d.penerima_id === this.currentUserId || this.authService.isSuperAdmin;
  }

  canStartWork(d: DisposisiItem | null): boolean {
    if (!d) return false;
    return this.isRecipient(d) && (d.status === 'PENDING' || d.status === 'READ');
  }

  canComplete(d: DisposisiItem | null): boolean {
    if (!d) return false;
    return this.isRecipient(d) && (d.status === 'READ' || d.status === 'IN_PROGRESS');
  }

  canForwardItem(d: DisposisiItem | null): boolean {
    if (!d) return false;
    if (d.status === 'CANCELLED') return false;
    if (this.authService.isSuperAdmin || this.authService.isPimpinan) return true;
    return this.authService.canForwardDisposisi && d.penerima_id === this.currentUserId;
  }

  canCancelItem(d: DisposisiItem | null): boolean {
    if (!d) return false;
    if (d.status === 'COMPLETED' || d.status === 'CANCELLED') return false;
    return this.authService.isSuperAdmin
      || this.authService.isPimpinan
      || d.pengirim_id === this.currentUserId;
  }

  // Hak membuat surat balasan/tindak lanjut dari disposisi aktif (Integrasi 2-Arah E-Surat Keluar)
  canCreateSuratBalasan(d: DisposisiItem | null): boolean {
    if (!d) return false;
    if (d.status === 'CANCELLED') return false;
    return this.authService.canCreateSuratKeluar;
  }

  // Daftar surat balasan pada disposisi yang sudah terbit & terverifikasi QR (bisa langsung dijadikan bukti sah)
  getPublishedBalasanList(d: DisposisiItem | null) {
    if (!d?.surat_balasan) return [];
    return d.surat_balasan.filter(sb => sb.status === 'TERBIT_TERVERIFIKASI');
  }

  openBuatSuratBalasan(d: DisposisiItem): void {
    this.balasanContext = {
      disposisi_id: d.id,
      no_surat_masuk: d.arsip?.no_surat || null,
      perihal_surat_masuk: d.arsip?.perihal || null,
      tgl_surat_masuk: d.arsip?.tgl_surat || null,
      pengirim_surat_masuk: d.arsip?.pengirim || null,
      sifat: d.sifat,
      instruksi: d.instruksi
    };
    this.showBalasanModal = true;
  }

  onBalasanSaved(): void {
    this.showBalasanModal = false;
    this.balasanContext = null;
    this.loadDisposisi();
    if (this.selectedDisposisi) {
      this.openDetail(this.selectedDisposisi);
    }
  }

  // Hak menjadwalkan rapat tindak lanjut dari disposisi aktif (Integrasi 3-Arah Opsi 4)
  canScheduleRapat(d: DisposisiItem | null): boolean {
    if (!d) return false;
    if (d.status === 'CANCELLED') return false;
    return this.authService.canCreateRapat;
  }

  hasVerifiedNotulensi(d: DisposisiItem | null): boolean {
    if (!d?.agenda_rapat) return false;
    return d.agenda_rapat.some(r => r.notulensi_status === 'FINAL_TERVERIFIKASI');
  }

  openJadwalkanRapat(d: DisposisiItem): void {
    const mappedSifat = d.sifat === 'SANGAT_SEGERA' ? 'SEGERA' : d.sifat;
    this.rapatPrefillContext = {
      source: 'DISPOSISI',
      disposisi_id: d.id,
      judul_rapat: `Rapat Tindak Lanjut: ${d.arsip?.perihal || 'Disposisi Surat Masuk'}`,
      nomor_undangan: d.arsip?.no_surat || null,
      kategori_rapat: 'KOORDINASI_INTERNAL',
      sifat: mappedSifat as any,
      agenda_pembahasan: `Pembahasan & tindak lanjut disposisi surat ${d.arsip?.no_surat || '-'}.\nInstruksi Pimpinan: ${d.instruksi}`,
      source_label: `Surat Masuk ${d.arsip?.no_surat || '-'} — ${d.arsip?.perihal || ''}`
    };
    this.showRapatModal = true;
  }

  onRapatSaved(): void {
    this.showRapatModal = false;
    this.rapatPrefillContext = null;
    this.loadDisposisi();
    if (this.selectedDisposisi) {
      this.openDetail(this.selectedDisposisi);
    }
  }

  openPublicVerifyQr(token: string | null | undefined): void {
    if (!token) return;
    window.open(`/verify-doc/${encodeURIComponent(token)}`, '_blank', 'noopener');
  }

  getBalasanStatusLabel(status: string): string {
    switch (status) {
      case 'DRAFT': return 'Draft';
      case 'MENUNGGU_PARAF_KADIV': return 'Menunggu Paraf Kordiv';
      case 'MENUNGGU_PARAF_KOORSEK': return 'Menunggu Paraf Koorsek';
      case 'MENUNGGU_PERSETUJUAN_KETUA': return 'Menunggu Persetujuan Ketua';
      case 'PERLU_REVISI': return 'Perlu Revisi';
      case 'TERBIT_TERVERIFIKASI': return 'Terbit & Terverifikasi QR';
      case 'DIBATALKAN': return 'Dibatalkan';
      default: return status;
    }
  }

  // Mulai mengerjakan disposisi (status -> IN_PROGRESS)
  mulaiKerjakan(): void {
    if (!this.selectedDisposisi || this.isUpdatingStatus) return;
    this.isUpdatingStatus = true;

    const formData = new FormData();
    formData.append('status', 'IN_PROGRESS');

    this.disposisiService.updateStatus(this.selectedDisposisi.id, formData).subscribe({
      next: res => {
        this.isUpdatingStatus = false;
        this.selectedDisposisi = res.data;
        this.notify('Status disposisi diperbarui menjadi Sedang Dikerjakan.', 'success');
        this.loadDisposisi();
      },
      error: err => {
        this.isUpdatingStatus = false;
        this.notify(err.error?.message || 'Gagal memperbarui status disposisi.', 'error');
      }
    });
  }

  // Validasi file bukti tindak lanjut (PDF/JPG/PNG maks 5 MB)
  onBuktiFileSelected(event: Event): void {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0];
    this.buktiFile = null;
    this.buktiError = '';
    if (!file) return;

    if (!/\.(pdf|jpe?g|png)$/i.test(file.name)) {
      this.buktiError = 'Format file bukti hanya mendukung PDF, JPG, JPEG, atau PNG.';
      input.value = '';
      return;
    }

    if (file.size > 5 * 1024 * 1024) {
      this.buktiError = 'Ukuran file bukti melebihi batas maksimal 5 MB.';
      input.value = '';
      return;
    }

    this.buktiFile = file;
  }

  // Menyelesaikan disposisi dengan laporan & bukti tindak lanjut (status -> COMPLETED)
  submitComplete(): void {
    if (!this.selectedDisposisi || this.isUpdatingStatus) return;

    if (this.laporanTindakLanjut.trim().length < 10) {
      this.notify('Laporan tindak lanjut wajib diisi minimal 10 karakter.', 'error');
      return;
    }

    if (!this.buktiFile && !this.selectedBalasanDraftId) {
      this.notify('Unggah berkas bukti tindak lanjut atau pilih surat balasan resmi yang telah terbit.', 'error');
      return;
    }

    this.isUpdatingStatus = true;
    const formData = new FormData();
    formData.append('status', 'COMPLETED');
    formData.append('laporan_tindak_lanjut', this.laporanTindakLanjut.trim());
    if (this.buktiFile) {
      formData.append('file_bukti', this.buktiFile);
    } else if (this.selectedBalasanDraftId) {
      formData.append('surat_keluar_draft_id', this.selectedBalasanDraftId);
    }

    this.disposisiService.updateStatus(this.selectedDisposisi.id, formData).subscribe({
      next: res => {
        this.isUpdatingStatus = false;
        this.showCompleteForm = false;
        this.selectedDisposisi = res.data;
        this.notify('Disposisi berhasil diselesaikan beserta bukti tindak lanjut!', 'success');
        this.loadDisposisi();
      },
      error: err => {
        this.isUpdatingStatus = false;
        let msg = err.error?.message || 'Gagal menyelesaikan disposisi.';
        if (err.error?.errors) {
          msg = Object.values(err.error.errors).flat().join(' ');
        }
        this.notify(msg, 'error');
      }
    });
  }

  // Membatalkan instruksi disposisi dengan alasan wajib
  submitCancel(): void {
    if (!this.selectedDisposisi || this.isCancelling) return;

    if (this.alasanBatal.trim().length < 5) {
      this.notify('Alasan pembatalan minimal 5 karakter.', 'error');
      return;
    }

    this.isCancelling = true;
    this.disposisiService.cancelDisposisi(this.selectedDisposisi.id, this.alasanBatal.trim()).subscribe({
      next: res => {
        this.isCancelling = false;
        this.showCancelForm = false;
        this.selectedDisposisi = res.data;
        this.notify('Instruksi disposisi berhasil dibatalkan.', 'success');
        this.loadDisposisi();
      },
      error: err => {
        this.isCancelling = false;
        this.notify(err.error?.message || 'Gagal membatalkan disposisi.', 'error');
      }
    });
  }

  // Membuka modal penerusan sub-disposisi berjenjang
  openForward(d: DisposisiItem): void {
    this.forwardParent = d;
    this.showForwardModal = true;
  }

  onForwardSubmitted(): void {
    this.showForwardModal = false;
    this.forwardParent = null;
    this.loadDisposisi();
    if (this.selectedDisposisi) {
      this.openDetail(this.selectedDisposisi);
    }
  }

  // Membuka modal timeline lengkap untuk dokumen surat masuk terkait
  openTimeline(dokumenId: string): void {
    this.timelineDokumenId = dokumenId;
    this.showTimelineModal = true;
  }

  // Mengunduh file bukti tindak lanjut
  openBukti(d: DisposisiItem): void {
    this.disposisiService.downloadBukti(d.id).subscribe({
      next: blob => {
        const url = window.URL.createObjectURL(blob);
        window.open(url, '_blank');
        setTimeout(() => window.URL.revokeObjectURL(url), 10000);
      },
      error: () => this.notify('Gagal membuka berkas bukti tindak lanjut.', 'error')
    });
  }

  // Mencetak Lembar Disposisi Resmi Bawaslu (PDF)
  cetakLembarPdf(d: DisposisiItem): void {
    if (this.isPrintingPdf) return;
    this.isPrintingPdf = true;

    this.disposisiService.downloadLembarPdf(d.id).subscribe({
      next: blob => {
        this.isPrintingPdf = false;
        const pdfBlob = new Blob([blob], { type: 'application/pdf' });
        const url = window.URL.createObjectURL(pdfBlob);
        const a = document.createElement('a');
        const safeNo = (d.arsip?.no_surat || d.id).replace(/[^A-Za-z0-9_-]/g, '_');
        a.href = url;
        a.download = `Lembar_Disposisi_${safeNo}.pdf`;
        document.body.appendChild(a);
        a.click();
        document.body.removeChild(a);
        setTimeout(() => window.URL.revokeObjectURL(url), 5000);
      },
      error: err => {
        this.isPrintingPdf = false;
        this.notify(err.error?.message || 'Gagal mencetak Lembar Disposisi PDF.', 'error');
      }
    });
  }

  getStatusLabel(status: string): string {
    switch (status) {
      case 'PENDING': return 'Belum Dibaca';
      case 'READ': return 'Dibaca';
      case 'IN_PROGRESS': return 'Dikerjakan';
      case 'COMPLETED': return 'Selesai';
      case 'CANCELLED': return 'Dibatalkan';
      default: return status;
    }
  }

  getSifatLabel(sifat: string): string {
    return (sifat || 'BIASA').replace('_', ' ');
  }

  private notify(message: string, type: 'success' | 'error' = 'success'): void {
    this.snackBar.open(message, 'Tutup', {
      duration: 4500,
      horizontalPosition: 'right',
      verticalPosition: 'bottom',
      panelClass: type === 'error' ? ['bg-red-600', 'text-white'] : ['bg-green-600', 'text-white']
    });
  }
}
