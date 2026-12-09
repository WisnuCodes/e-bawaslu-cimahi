import { Component, EventEmitter, Input, OnChanges, OnDestroy, Output, SimpleChanges, inject } from '@angular/core';
import { CommonModule } from '@angular/common';
import { FormsModule } from '@angular/forms';
import { RouterModule } from '@angular/router';
import { DomSanitizer, SafeResourceUrl } from '@angular/platform-browser';
import { MatButtonModule } from '@angular/material/button';
import { MatIconModule } from '@angular/material/icon';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatInputModule } from '@angular/material/input';
import { MatSelectModule } from '@angular/material/select';
import { MatCheckboxModule } from '@angular/material/checkbox';
import { MatProgressSpinnerModule } from '@angular/material/progress-spinner';
import { MatTooltipModule } from '@angular/material/tooltip';
import { MatSnackBar } from '@angular/material/snack-bar';
import { AuthService } from '../../../../../../core/services/auth.service';
import {
  AgendaRapatItem,
  PegawaiRapatOption,
  PeranRapat,
  PesertaRapatItem,
  RapatActionItem,
  RapatService,
  StatusActionItem,
  StatusKehadiranRapat,
  StatusRapat
} from '../../../../../../core/services/rapat/rapat.service';

@Component({
  selector: 'app-rapat-detail-modal',
  standalone: true,
  imports: [
    CommonModule,
    FormsModule,
    RouterModule,
    MatButtonModule,
    MatIconModule,
    MatFormFieldModule,
    MatInputModule,
    MatSelectModule,
    MatCheckboxModule,
    MatProgressSpinnerModule,
    MatTooltipModule
  ],
  templateUrl: './rapat-detail-modal.component.html',
  styleUrl: './rapat-detail-modal.component.css'
})
export class RapatDetailModalComponent implements OnChanges, OnDestroy {
  public authService = inject(AuthService);
  private rapatService = inject(RapatService);
  private sanitizer = inject(DomSanitizer);
  private snackBar = inject(MatSnackBar);

  @Input() isOpen = false;
  @Input() rapatId: string | null = null;
  @Input() reloadTrigger = 0;

  @Output() closed = new EventEmitter<void>();
  @Output() editRequested = new EventEmitter<AgendaRapatItem>();
  @Output() changed = new EventEmitter<AgendaRapatItem>();

  activeTab: 'info' | 'notulensi' | 'action_items' = 'info';
  isLoadingDetail = false;
  rapat: AgendaRapatItem | null = null;
  pegawaiOptions: PegawaiRapatOption[] = [];

  // State ubah status & pembatalan rapat
  isUpdatingStatus = false;
  showCancelForm = false;
  alasanBatal = '';

  // State tambah peserta internal/eksternal
  showAddPeserta = false;
  pesertaMode: 'internal' | 'eksternal' = 'internal';
  newPesertaUserId = '';
  newPesertaNamaExt = '';
  newPesertaInstansiExt = '';
  newPesertaJabatan = '';
  newPesertaPeran: PeranRapat = 'PESERTA';
  isSavingPeserta = false;

  // State presensi
  isUpdatingPresensi = false;

  // State E-Notulensi & Pratinjau PDF
  ringkasanPembahasan = '';
  keputusanRapat = '';
  catatanTambahan = '';
  autoAttachDisposisi = true;
  isSavingNotulensi = false;
  isFinalizingNotulensi = false;
  showFinalizeConfirm = false;

  showPdfPreview = false;
  isLoadingPdf = false;
  isDownloadingSigned = false;
  pdfSafeUrl: SafeResourceUrl | null = null;
  private currentPdfObjectUrl: string | null = null;

  // State Action Item Tracker
  showAddActionForm = false;
  newActionPicId = '';
  newActionUraian = '';
  newActionBatasWaktu = '';
  isSavingAction = false;
  editingActionId: string | null = null;
  editingActionStatus: StatusActionItem = 'TODO';
  editingActionCatatan = '';

  ngOnChanges(changes: SimpleChanges): void {
    if ((changes['isOpen'] || changes['rapatId'] || changes['reloadTrigger']) && this.isOpen && this.rapatId) {
      this.activeTab = 'info';
      this.loadDetail(this.rapatId);
      this.loadPegawai();
    }
    if (changes['isOpen'] && !this.isOpen) {
      this.closePdfPreview();
      this.resetInlineForms();
    }
  }

  ngOnDestroy(): void {
    this.clearPdfObjectUrl();
  }

  private resetInlineForms(): void {
    this.showCancelForm = false;
    this.alasanBatal = '';
    this.showAddPeserta = false;
    this.showFinalizeConfirm = false;
    this.showAddActionForm = false;
    this.editingActionId = null;
  }

  private loadPegawai(): void {
    if (this.pegawaiOptions.length > 0) return;
    this.rapatService.getPegawai().subscribe({
      next: res => {
        this.pegawaiOptions = res.data || [];
      },
      error: () => {}
    });
  }

  private loadDetail(id: string): void {
    this.isLoadingDetail = true;
    this.resetInlineForms();
    this.closePdfPreview();

    this.rapatService.getDetail(id).subscribe({
      next: res => {
        this.applyRapatData(res.data);
        this.isLoadingDetail = false;
      },
      error: err => {
        this.isLoadingDetail = false;
        this.notify(err.error?.message || 'Gagal memuat detail agenda rapat.', 'error');
        this.closed.emit();
      }
    });
  }

  private applyRapatData(data: AgendaRapatItem): void {
    this.rapat = data;
    this.ringkasanPembahasan = data.notulensi?.ringkasan_pembahasan || '';
    this.keputusanRapat = data.notulensi?.keputusan_rapat || '';
    this.catatanTambahan = data.notulensi?.catatan_tambahan || '';
  }

  onClose(): void {
    this.closePdfPreview();
    this.closed.emit();
  }

  // ==========================
  // TAB 1: STATUS & PRESENSI
  // ==========================

  changeRapatStatus(status: StatusRapat): void {
    if (!this.rapat || this.isUpdatingStatus) return;
    if (status === 'DIBATALKAN') {
      this.showCancelForm = true;
      return;
    }

    this.isUpdatingStatus = true;
    this.rapatService.updateStatus(this.rapat.rapat_id, status).subscribe({
      next: res => {
        this.isUpdatingStatus = false;
        this.applyRapatData(res.data);
        this.notify(`Status rapat diperbarui menjadi ${this.getStatusLabel(status)}.`, 'success');
        this.changed.emit(res.data);
      },
      error: err => {
        this.isUpdatingStatus = false;
        this.notify(err.error?.message || 'Gagal memperbarui status rapat.', 'error');
      }
    });
  }

  submitCancelRapat(): void {
    if (!this.rapat || this.isUpdatingStatus || this.alasanBatal.trim().length < 5) return;
    this.isUpdatingStatus = true;
    this.rapatService.updateStatus(this.rapat.rapat_id, 'DIBATALKAN', this.alasanBatal.trim()).subscribe({
      next: res => {
        this.isUpdatingStatus = false;
        this.showCancelForm = false;
        this.alasanBatal = '';
        this.applyRapatData(res.data);
        this.notify('Agenda rapat telah dibatalkan.', 'success');
        this.changed.emit(res.data);
      },
      error: err => {
        this.isUpdatingStatus = false;
        this.notify(err.error?.message || 'Gagal membatalkan rapat.', 'error');
      }
    });
  }

  selfCheckin(status: 'HADIR' | 'IZIN'): void {
    if (!this.rapat || this.isUpdatingPresensi) return;
    this.isUpdatingPresensi = true;
    this.rapatService.updatePresensi(this.rapat.rapat_id, {
      status_kehadiran: status
    }).subscribe({
      next: res => {
        this.isUpdatingPresensi = false;
        this.applyRapatData(res.data);
        this.notify(status === 'HADIR' ? 'Kehadiran Anda berhasil dikonfirmasi (HADIR).' : 'Status kehadiran dicatat sebagai IZIN.', 'success');
        this.changed.emit(res.data);
      },
      error: err => {
        this.isUpdatingPresensi = false;
        this.notify(err.error?.message || 'Gagal mencatat kehadiran.', 'error');
      }
    });
  }

  setPesertaKehadiran(peserta: PesertaRapatItem, status: StatusKehadiranRapat): void {
    if (!this.rapat || this.isUpdatingPresensi) return;
    this.isUpdatingPresensi = true;
    this.rapatService.updatePresensi(this.rapat.rapat_id, {
      peserta_id: peserta.id,
      status_kehadiran: status
    }).subscribe({
      next: res => {
        this.isUpdatingPresensi = false;
        this.applyRapatData(res.data);
        this.notify(`Presensi ${peserta.nama} diperbarui menjadi ${this.getKehadiranLabel(status)}.`, 'success');
        this.changed.emit(res.data);
      },
      error: err => {
        this.isUpdatingPresensi = false;
        this.notify(err.error?.message || 'Gagal memperbarui presensi peserta.', 'error');
      }
    });
  }

  submitAddPeserta(): void {
    if (!this.rapat || this.isSavingPeserta) return;
    if (this.pesertaMode === 'internal' && !this.newPesertaUserId) {
      this.notify('Pilih pegawai internal terlebih dahulu.', 'error');
      return;
    }
    if (this.pesertaMode === 'eksternal' && !this.newPesertaNamaExt.trim()) {
      this.notify('Nama peserta eksternal wajib diisi.', 'error');
      return;
    }

    this.isSavingPeserta = true;
    const payload = this.pesertaMode === 'internal'
      ? { user_id: this.newPesertaUserId, peran_rapat: this.newPesertaPeran }
      : {
          nama_eksternal: this.newPesertaNamaExt.trim(),
          instansi_eksternal: this.newPesertaInstansiExt.trim() || null,
          jabatan_peserta: this.newPesertaJabatan.trim() || null,
          peran_rapat: this.newPesertaPeran
        };

    this.rapatService.addPeserta(this.rapat.rapat_id, payload).subscribe({
      next: res => {
        this.isSavingPeserta = false;
        this.showAddPeserta = false;
        this.newPesertaUserId = '';
        this.newPesertaNamaExt = '';
        this.newPesertaInstansiExt = '';
        this.newPesertaJabatan = '';
        this.newPesertaPeran = 'PESERTA';
        this.applyRapatData(res.data);
        this.notify('Peserta berhasil ditambahkan ke daftar hadir.', 'success');
        this.changed.emit(res.data);
      },
      error: err => {
        this.isSavingPeserta = false;
        this.notify(err.error?.message || 'Gagal menambahkan peserta.', 'error');
      }
    });
  }

  deletePeserta(peserta: PesertaRapatItem): void {
    if (!this.rapat || this.isSavingPeserta) return;
    this.isSavingPeserta = true;
    this.rapatService.removePeserta(this.rapat.rapat_id, peserta.id).subscribe({
      next: res => {
        this.isSavingPeserta = false;
        this.applyRapatData(res.data);
        this.notify(`Peserta ${peserta.nama} dihapus dari rapat.`, 'success');
        this.changed.emit(res.data);
      },
      error: err => {
        this.isSavingPeserta = false;
        this.notify(err.error?.message || 'Gagal menghapus peserta.', 'error');
      }
    });
  }

  // ==========================
  // TAB 2: E-NOTULENSI & QR
  // ==========================

  saveDraftNotulensi(): void {
    if (!this.rapat || this.isSavingNotulensi) return;
    if (this.ringkasanPembahasan.trim().length < 5 || this.keputusanRapat.trim().length < 5) {
      this.notify('Ringkasan pembahasan dan keputusan rapat masing-masing minimal 5 karakter.', 'error');
      return;
    }

    this.isSavingNotulensi = true;
    this.rapatService.saveNotulensi(this.rapat.rapat_id, {
      ringkasan_pembahasan: this.ringkasanPembahasan.trim(),
      keputusan_rapat: this.keputusanRapat.trim(),
      catatan_tambahan: this.catatanTambahan.trim() || null
    }).subscribe({
      next: res => {
        this.isSavingNotulensi = false;
        this.applyRapatData(res.data);
        this.notify('Draft E-Notulensi berhasil disimpan.', 'success');
        this.changed.emit(res.data);
      },
      error: err => {
        this.isSavingNotulensi = false;
        this.notify(err.error?.message || 'Gagal menyimpan draft notulensi.', 'error');
      }
    });
  }

  submitFinalisasiNotulensi(): void {
    if (!this.rapat || this.isFinalizingNotulensi) return;
    if (this.ringkasanPembahasan.trim().length < 5 || this.keputusanRapat.trim().length < 5) {
      this.notify('Lengkapi ringkasan pembahasan dan keputusan rapat terlebih dahulu.', 'error');
      return;
    }

    this.isFinalizingNotulensi = true;
    this.rapatService.finalisasiNotulensi(this.rapat.rapat_id, {
      ringkasan_pembahasan: this.ringkasanPembahasan.trim(),
      keputusan_rapat: this.keputusanRapat.trim(),
      catatan_tambahan: this.catatanTambahan.trim() || null,
      auto_attach_disposisi: this.autoAttachDisposisi
    }).subscribe({
      next: res => {
        this.isFinalizingNotulensi = false;
        this.showFinalizeConfirm = false;
        this.closePdfPreview();
        this.applyRapatData(res.data);
        this.notify(res.message || 'Notulensi resmi terbit & tersegel QR SHA-256!', 'success');
        this.changed.emit(res.data);
      },
      error: err => {
        this.isFinalizingNotulensi = false;
        this.notify(err.error?.message || 'Gagal memfinalisasi notulensi.', 'error');
      }
    });
  }

  togglePdfPreview(): void {
    if (!this.rapat) return;
    if (this.showPdfPreview && this.pdfSafeUrl) {
      this.closePdfPreview();
      return;
    }

    this.showPdfPreview = true;
    this.isLoadingPdf = true;
    this.clearPdfObjectUrl();

    this.rapatService.getNotulensiPreviewPdf(this.rapat.rapat_id).subscribe({
      next: blob => {
        const pdfBlob = new Blob([blob], { type: 'application/pdf' });
        this.currentPdfObjectUrl = window.URL.createObjectURL(pdfBlob);
        this.pdfSafeUrl = this.sanitizer.bypassSecurityTrustResourceUrl(this.currentPdfObjectUrl);
        this.isLoadingPdf = false;
      },
      error: err => {
        this.isLoadingPdf = false;
        this.showPdfPreview = false;
        this.notify(err.error?.message || 'Gagal memuat pratinjau PDF notulensi.', 'error');
      }
    });
  }

  openPdfNewTab(): void {
    if (!this.rapat) return;
    this.rapatService.getNotulensiPreviewPdf(this.rapat.rapat_id).subscribe({
      next: blob => {
        const url = window.URL.createObjectURL(new Blob([blob], { type: 'application/pdf' }));
        window.open(url, '_blank');
        setTimeout(() => window.URL.revokeObjectURL(url), 15000);
      },
      error: err => this.notify(err.error?.message || 'Gagal membuka PDF notulensi.', 'error')
    });
  }

  downloadSignedPdf(): void {
    if (!this.rapat || this.isDownloadingSigned) return;
    this.isDownloadingSigned = true;
    const r = this.rapat;

    this.rapatService.downloadSignedNotulensi(r.rapat_id).subscribe({
      next: blob => {
        this.isDownloadingSigned = false;
        const url = window.URL.createObjectURL(new Blob([blob], { type: 'application/pdf' }));
        const a = document.createElement('a');
        const safeNo = (r.notulensi?.nomor_notulensi || r.rapat_id).replace(/[^A-Za-z0-9_-]/g, '_');
        a.href = url;
        a.download = `NOTULENSI_QR_${safeNo}.pdf`;
        document.body.appendChild(a);
        a.click();
        document.body.removeChild(a);
        setTimeout(() => window.URL.revokeObjectURL(url), 5000);
      },
      error: err => {
        this.isDownloadingSigned = false;
        this.notify(err.error?.message || 'Gagal mengunduh PDF notulensi ber-QR.', 'error');
      }
    });
  }

  openPublicVerifyPage(token: string | null | undefined): void {
    if (!token) return;
    window.open(`/verify-doc/${encodeURIComponent(token)}`, '_blank', 'noopener');
  }

  closePdfPreview(): void {
    this.showPdfPreview = false;
    this.isLoadingPdf = false;
    this.clearPdfObjectUrl();
  }

  private clearPdfObjectUrl(): void {
    if (this.currentPdfObjectUrl) {
      window.URL.revokeObjectURL(this.currentPdfObjectUrl);
      this.currentPdfObjectUrl = null;
    }
    this.pdfSafeUrl = null;
  }

  // ==========================
  // TAB 3: ACTION ITEM TRACKER
  // ==========================

  submitAddActionItem(): void {
    if (!this.rapat || this.isSavingAction) return;
    if (!this.newActionPicId || this.newActionUraian.trim().length < 5) {
      this.notify('PIC dan uraian tugas (min. 5 karakter) wajib diisi.', 'error');
      return;
    }

    this.isSavingAction = true;
    this.rapatService.addActionItem(this.rapat.rapat_id, {
      pic_user_id: this.newActionPicId,
      uraian_tugas: this.newActionUraian.trim(),
      batas_waktu: this.newActionBatasWaktu || null
    }).subscribe({
      next: res => {
        this.isSavingAction = false;
        this.showAddActionForm = false;
        this.newActionPicId = '';
        this.newActionUraian = '';
        this.newActionBatasWaktu = '';
        this.applyRapatData(res.data);
        this.notify('Action item tindak lanjut ditambahkan.', 'success');
        this.changed.emit(res.data);
      },
      error: err => {
        this.isSavingAction = false;
        this.notify(err.error?.message || 'Gagal menambahkan action item.', 'error');
      }
    });
  }

  startEditAction(item: RapatActionItem): void {
    this.editingActionId = item.id;
    this.editingActionStatus = item.status;
    this.editingActionCatatan = item.catatan_hasil || '';
  }

  saveActionProgress(item: RapatActionItem): void {
    if (!this.rapat || this.isSavingAction) return;
    this.isSavingAction = true;

    this.rapatService.updateActionItem(this.rapat.rapat_id, item.id, {
      status: this.editingActionStatus,
      catatan_hasil: this.editingActionCatatan.trim() || null
    }).subscribe({
      next: res => {
        this.isSavingAction = false;
        this.editingActionId = null;
        this.applyRapatData(res.data);
        this.notify('Progres action item berhasil diperbarui.', 'success');
        this.changed.emit(res.data);
      },
      error: err => {
        this.isSavingAction = false;
        this.notify(err.error?.message || 'Gagal memperbarui action item.', 'error');
      }
    });
  }

  quickSetActionStatus(item: RapatActionItem, status: StatusActionItem): void {
    if (!this.rapat || this.isSavingAction) return;
    this.isSavingAction = true;
    this.rapatService.updateActionItem(this.rapat.rapat_id, item.id, { status }).subscribe({
      next: res => {
        this.isSavingAction = false;
        this.applyRapatData(res.data);
        this.notify(`Status action item diperbarui menjadi ${this.getActionStatusLabel(status)}.`, 'success');
        this.changed.emit(res.data);
      },
      error: err => {
        this.isSavingAction = false;
        this.notify(err.error?.message || 'Gagal memperbarui status action item.', 'error');
      }
    });
  }

  deleteActionItem(item: RapatActionItem): void {
    if (!this.rapat || this.isSavingAction) return;
    this.isSavingAction = true;
    this.rapatService.deleteActionItem(this.rapat.rapat_id, item.id).subscribe({
      next: res => {
        this.isSavingAction = false;
        this.applyRapatData(res.data);
        this.notify('Action item dihapus.', 'success');
        this.changed.emit(res.data);
      },
      error: err => {
        this.isSavingAction = false;
        this.notify(err.error?.message || 'Gagal menghapus action item.', 'error');
      }
    });
  }

  // ==========================
  // LABEL HELPERS
  // ==========================

  getStatusLabel(status: string): string {
    switch (status) {
      case 'TERJADWAL': return 'Terjadwal';
      case 'BERLANGSUNG': return 'Sedang Berlangsung';
      case 'SELESAI': return 'Selesai';
      case 'DIBATALKAN': return 'Dibatalkan';
      default: return status;
    }
  }

  getKehadiranLabel(status: string): string {
    switch (status) {
      case 'HADIR': return 'Hadir';
      case 'IZIN': return 'Izin';
      case 'TIDAK_HADIR': return 'Tidak Hadir';
      default: return 'Belum Konfirmasi';
    }
  }

  getActionStatusLabel(status: string): string {
    switch (status) {
      case 'IN_PROGRESS': return 'Dikerjakan';
      case 'DONE': return 'Selesai';
      default: return 'To Do';
    }
  }

  private notify(message: string, type: 'success' | 'error'): void {
    this.snackBar.open(message, 'Tutup', {
      duration: 4500,
      panelClass: type === 'success' ? ['snack-success'] : ['snack-error']
    });
  }
}
