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
import { MatProgressSpinnerModule } from '@angular/material/progress-spinner';
import { MatSnackBar } from '@angular/material/snack-bar';
import { AuthService } from '../../../../../../core/services/auth.service';
import {
  PreviewNomorData,
  ReviewerOption,
  SuratKeluarDraftItem,
  SuratKeluarService
} from '../../../../../../core/services/surat-keluar/surat-keluar.service';
import { AgendaRapatItem, RapatPrefillContext } from '../../../../../../core/services/rapat/rapat.service';
import { RapatFormModalComponent } from '../../../rapat-dashboard/components/rapat-form-modal/rapat-form-modal.component';

@Component({
  selector: 'app-surat-keluar-detail-modal',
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
    MatProgressSpinnerModule,
    RapatFormModalComponent
  ],
  templateUrl: './surat-keluar-detail-modal.component.html',
  styleUrl: './surat-keluar-detail-modal.component.css'
})
export class SuratKeluarDetailModalComponent implements OnChanges, OnDestroy {
  public authService = inject(AuthService);
  private suratKeluarService = inject(SuratKeluarService);
  private sanitizer = inject(DomSanitizer);
  private snackBar = inject(MatSnackBar);

  @Input() isOpen = false;
  @Input() draftId: string | null = null;
  @Input() reloadTrigger = 0;

  @Output() closed = new EventEmitter<void>();
  @Output() editRequested = new EventEmitter<SuratKeluarDraftItem>();
  @Output() statusChanged = new EventEmitter<SuratKeluarDraftItem>();

  isLoadingDetail = false;
  draft: SuratKeluarDraftItem | null = null;

  // Pratinjau PDF live inline
  showPdfPreview = false;
  isLoadingPdf = false;
  pdfSafeUrl: SafeResourceUrl | null = null;
  private currentPdfObjectUrl: string | null = null;

  // State inline form aksi paraf / ajukan / revisi / terbitkan / batalkan
  activeActionForm: '' | 'ajukan' | 'paraf' | 'revisi' | 'terbitkan' | 'batalkan' = '';
  actionCatatan = '';
  actionAlasan = '';
  selectedReviewerId = '';
  kadivOptions: ReviewerOption[] = [];
  publishNomorPreview: PreviewNomorData | null = null;
  isLoadingPublishPreview = false;
  isExecutingAction = false;
  isDownloadingSigned = false;

  // State konversi 1-klik Surat Undangan Terbit -> Agenda Rapat (Integrasi 3-Arah Opsi 4)
  showConvertRapatModal = false;
  convertRapatContext: RapatPrefillContext | null = null;

  ngOnChanges(changes: SimpleChanges): void {
    if ((changes['isOpen'] || changes['draftId'] || changes['reloadTrigger']) && this.isOpen && this.draftId) {
      this.loadDetail(this.draftId);
    }
    if (changes['isOpen'] && !this.isOpen) {
      this.closePdfPreview();
      this.activeActionForm = '';
    }
  }

  ngOnDestroy(): void {
    this.clearPdfObjectUrl();
  }

  get showKadivSelectorOnAjukan(): boolean {
    return !this.authService.isKepalaDivisi
      && !this.authService.isKoordinatorSekretariat
      && !this.authService.isKetuaBawaslu;
  }

  private loadDetail(id: string): void {
    this.isLoadingDetail = true;
    this.activeActionForm = '';
    this.actionCatatan = '';
    this.actionAlasan = '';
    this.publishNomorPreview = null;
    this.closePdfPreview();

    this.suratKeluarService.getDetail(id).subscribe({
      next: res => {
        this.draft = res.data;
        this.isLoadingDetail = false;
        // Muat awal estimasi nomor surat otomatis khusus Ketua/Super Admin agar tampil instan saat konfirmasi terbit
        if (this.draft?.permissions?.can_terbitkan) {
          this.fetchPublishNomorPreview(this.draft);
        }
      },
      error: err => {
        this.isLoadingDetail = false;
        this.notify(err.error?.message || 'Gagal memuat detail draft surat keluar.', 'error');
        this.closed.emit();
      }
    });
  }

  onClose(): void {
    this.closePdfPreview();
    this.closed.emit();
  }

  togglePdfPreview(): void {
    if (!this.draft) return;
    if (this.showPdfPreview && this.pdfSafeUrl) {
      this.closePdfPreview();
      return;
    }

    this.showPdfPreview = true;
    this.isLoadingPdf = true;
    this.clearPdfObjectUrl();

    this.suratKeluarService.getPreviewPdf(this.draft.draft_id).subscribe({
      next: blob => {
        const pdfBlob = new Blob([blob], { type: 'application/pdf' });
        this.currentPdfObjectUrl = window.URL.createObjectURL(pdfBlob);
        this.pdfSafeUrl = this.sanitizer.bypassSecurityTrustResourceUrl(this.currentPdfObjectUrl);
        this.isLoadingPdf = false;
      },
      error: err => {
        this.isLoadingPdf = false;
        this.showPdfPreview = false;
        this.notify(err.error?.message || 'Gagal memuat pratinjau PDF.', 'error');
      }
    });
  }

  openPdfNewTab(): void {
    if (!this.draft) return;
    this.suratKeluarService.getPreviewPdf(this.draft.draft_id).subscribe({
      next: blob => {
        const url = window.URL.createObjectURL(new Blob([blob], { type: 'application/pdf' }));
        window.open(url, '_blank');
        setTimeout(() => window.URL.revokeObjectURL(url), 15000);
      },
      error: err => this.notify(err.error?.message || 'Gagal membuka pratinjau PDF.', 'error')
    });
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

  openActionForm(mode: 'ajukan' | 'paraf' | 'revisi' | 'terbitkan' | 'batalkan'): void {
    this.activeActionForm = mode;
    this.actionCatatan = '';
    this.actionAlasan = '';
    this.publishNomorPreview = null;

    if (mode === 'ajukan' && this.showKadivSelectorOnAjukan) {
      this.suratKeluarService.getReviewers().subscribe({
        next: res => {
          this.kadivOptions = res.data?.kadiv || [];
          const sameDiv = this.kadivOptions.find(k => k.same_divisi);
          this.selectedReviewerId = (sameDiv || this.kadivOptions[0])?.user_id || '';
        },
        error: () => {}
      });
    }

    if (mode === 'terbitkan' && this.draft && !this.publishNomorPreview) {
      this.fetchPublishNomorPreview(this.draft);
    }
  }

  private fetchPublishNomorPreview(d: SuratKeluarDraftItem): void {
    this.isLoadingPublishPreview = true;
    this.suratKeluarService.previewNomor(
      d.klasifikasi_id,
      d.jenis_naskah,
      d.tanggal_surat
    ).subscribe({
      next: res => {
        this.publishNomorPreview = res.data;
        this.isLoadingPublishPreview = false;
      },
      error: () => {
        this.isLoadingPublishPreview = false;
      }
    });
  }

  submitAjukan(): void {
    if (!this.draft || this.isExecutingAction) return;
    this.isExecutingAction = true;

    this.suratKeluarService.ajukanParaf(this.draft.draft_id, {
      reviewer_id: this.showKadivSelectorOnAjukan && this.selectedReviewerId ? this.selectedReviewerId : null,
      catatan: this.actionCatatan.trim() || null
    }).subscribe({
      next: res => {
        this.isExecutingAction = false;
        this.activeActionForm = '';
        this.draft = res.data;
        this.notify(res.message || 'Draft berhasil diajukan ke jenjang paraf berikutnya!', 'success');
        this.statusChanged.emit(res.data);
      },
      error: err => {
        this.isExecutingAction = false;
        this.notify(err.error?.message || 'Gagal mengajukan paraf.', 'error');
      }
    });
  }

  submitParaf(): void {
    if (!this.draft || this.isExecutingAction) return;
    this.isExecutingAction = true;

    this.suratKeluarService.parafDraft(this.draft.draft_id, {
      catatan: this.actionCatatan.trim() || null
    }).subscribe({
      next: res => {
        this.isExecutingAction = false;
        this.activeActionForm = '';
        this.draft = res.data;
        this.notify(res.message || 'Draft berhasil diparaf dan diteruskan!', 'success');
        this.statusChanged.emit(res.data);
      },
      error: err => {
        this.isExecutingAction = false;
        this.notify(err.error?.message || 'Gagal memaraf draft surat.', 'error');
      }
    });
  }

  submitRevisi(): void {
    if (!this.draft || this.isExecutingAction || this.actionCatatan.trim().length < 5) return;
    this.isExecutingAction = true;

    this.suratKeluarService.kembalikanRevisi(this.draft.draft_id, this.actionCatatan.trim()).subscribe({
      next: res => {
        this.isExecutingAction = false;
        this.activeActionForm = '';
        this.draft = res.data;
        this.notify(res.message || 'Draft dikembalikan kepada pembuat dengan catatan revisi.', 'success');
        this.statusChanged.emit(res.data);
      },
      error: err => {
        this.isExecutingAction = false;
        this.notify(err.error?.message || 'Gagal mengembalikan revisi.', 'error');
      }
    });
  }

  submitTerbitkan(): void {
    if (!this.draft || this.isExecutingAction) return;
    this.isExecutingAction = true;

    this.suratKeluarService.terbitkanSurat(this.draft.draft_id, this.actionCatatan.trim() || null).subscribe({
      next: res => {
        this.isExecutingAction = false;
        this.activeActionForm = '';
        this.draft = res.data;
        this.closePdfPreview();
        this.notify(res.message || 'Surat resmi berhasil diterbitkan & disegel QR-Code SHA-256!', 'success');
        this.statusChanged.emit(res.data);
      },
      error: err => {
        this.isExecutingAction = false;
        this.notify(err.error?.message || 'Gagal menerbitkan surat keluar resmi.', 'error');
      }
    });
  }

  submitBatalkan(): void {
    if (!this.draft || this.isExecutingAction || this.actionAlasan.trim().length < 5) return;
    this.isExecutingAction = true;

    this.suratKeluarService.batalkanDraft(this.draft.draft_id, this.actionAlasan.trim()).subscribe({
      next: res => {
        this.isExecutingAction = false;
        this.activeActionForm = '';
        this.draft = res.data;
        this.notify(res.message || 'Draft surat keluar dibatalkan.', 'success');
        this.statusChanged.emit(res.data);
      },
      error: err => {
        this.isExecutingAction = false;
        this.notify(err.error?.message || 'Gagal membatalkan draft.', 'error');
      }
    });
  }

  downloadSignedPdf(): void {
    if (!this.draft || this.isDownloadingSigned) return;
    this.isDownloadingSigned = true;
    const d = this.draft;

    this.suratKeluarService.downloadSignedPdf(d.draft_id).subscribe({
      next: blob => {
        this.isDownloadingSigned = false;
        const url = window.URL.createObjectURL(new Blob([blob], { type: 'application/pdf' }));
        const a = document.createElement('a');
        const safeNo = (d.nomor_surat_resmi || d.draft_id).replace(/[^A-Za-z0-9_-]/g, '_');
        a.href = url;
        a.download = `TERVERIFIKASI_QR_${safeNo}.pdf`;
        document.body.appendChild(a);
        a.click();
        document.body.removeChild(a);
        setTimeout(() => window.URL.revokeObjectURL(url), 5000);
      },
      error: err => {
        this.isDownloadingSigned = false;
        this.notify(err.error?.message || 'Gagal mengunduh PDF terverifikasi QR.', 'error');
      }
    });
  }

  openPublicVerifyPage(token: string | null | undefined): void {
    if (!token) return;
    window.open(`/verify-doc/${encodeURIComponent(token)}`, '_blank', 'noopener');
  }

  // Konversi 1-klik khusus Surat Undangan berstatus TERBIT_TERVERIFIKASI menjadi Agenda Rapat (Opsi 4)
  get canConvertToRapat(): boolean {
    return !!this.draft
      && this.draft.jenis_naskah === 'SURAT_UNDANGAN'
      && this.draft.status === 'TERBIT_TERVERIFIKASI'
      && this.authService.canCreateRapat;
  }

  openConvertToRapat(): void {
    if (!this.draft) return;
    const d = this.draft;
    const meta = d.meta_surat || {};
    this.convertRapatContext = {
      source: 'SURAT_UNDANGAN',
      surat_undangan_id: d.draft_id,
      judul_rapat: meta.acara || d.perihal,
      nomor_undangan: d.nomor_surat_resmi || null,
      kategori_rapat: 'KOORDINASI_INTERNAL',
      sifat: d.sifat,
      tanggal_rapat: meta.hari_tanggal || new Date().toISOString().split('T')[0],
      waktu_mulai: meta.waktu_mulai || '09:00',
      waktu_selesai: meta.waktu_selesai || '12:00',
      lokasi: meta.tempat || 'Ruang Rapat Pleno Lt. 2 Kantor Bawaslu Kota Cimahi',
      agenda_pembahasan: meta.acara ? `${meta.acara}\n\n${d.isi_surat}` : d.isi_surat,
      source_label: `${d.nomor_surat_resmi || '[Surat Undangan]'} — ${d.perihal}`
    };
    this.showConvertRapatModal = true;
  }

  onConvertedToRapat(_rapat: AgendaRapatItem): void {
    this.showConvertRapatModal = false;
    this.convertRapatContext = null;
    if (this.draft) {
      this.loadDetail(this.draft.draft_id);
    }
  }

  copyVerifyLink(token: string | null | undefined): void {
    if (!token) return;
    const url = `${window.location.origin}/verify-doc/${encodeURIComponent(token)}`;
    navigator.clipboard?.writeText(url).then(() => {
      this.notify('Tautan Portal Verifikasi QR-Code berhasil disalin!', 'success');
    }).catch(() => {
      this.notify('Gagal menyalin tautan otomatis.', 'error');
    });
  }

  getStatusLabel(status: string): string {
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

  getAksiLabel(aksi: string): string {
    switch (aksi) {
      case 'BUAT_DRAFT': return 'Buat Draft';
      case 'AJUKAN_PARAF': return 'Ajukan Paraf';
      case 'PARAF_KADIV': return 'Paraf Kordiv';
      case 'PARAF_KOORSEK': return 'Paraf Koorsek';
      case 'KEMBALIKAN_REVISI': return 'Kembalikan Revisi';
      case 'REVISI_DIAJUKAN': return 'Revisi Diajukan Ulang';
      case 'SETUJUI_TERBITKAN': return 'Disetujui & Diterbitkan (+QR)';
      case 'BATALKAN': return 'Draft Dibatalkan';
      default: return aksi;
    }
  }

  getStepIcon(state: string): string {
    switch (state) {
      case 'completed': return 'check_circle';
      case 'active': return 'pending';
      case 'revision': return 'edit_note';
      case 'skipped': return 'remove_circle_outline';
      case 'cancelled': return 'cancel';
      default: return 'radio_button_unchecked';
    }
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
