import { Component, Input, Output, EventEmitter, OnChanges, SimpleChanges, inject } from '@angular/core';
import { CommonModule } from '@angular/common';
import { MatIconModule } from '@angular/material/icon';
import { MatButtonModule } from '@angular/material/button';
import { MatProgressSpinnerModule } from '@angular/material/progress-spinner';
import { MatSnackBar } from '@angular/material/snack-bar';
import {
  DisposisiService,
  DisposisiItem,
  RiwayatDisposisiItem
} from '../../../../../../core/services/disposisi/disposisi.service';

@Component({
  selector: 'app-disposisi-timeline',
  standalone: true,
  imports: [CommonModule, MatIconModule, MatButtonModule, MatProgressSpinnerModule],
  templateUrl: './disposisi-timeline.component.html',
  styleUrl: './disposisi-timeline.component.css'
})
export class DisposisiTimelineComponent implements OnChanges {
  private disposisiService = inject(DisposisiService);
  private snackBar = inject(MatSnackBar);

  @Input() dokumenId: string | null = null;
  @Input() isModal = false;
  @Input() isOpen = true;
  @Output() closed = new EventEmitter<void>();

  isLoading = false;
  isPrintingPdf = false;
  errorMessage = '';

  dokumen: any = null;
  disposisiList: DisposisiItem[] = [];
  timeline: RiwayatDisposisiItem[] = [];
  hiddenRahasiaCount = 0;

  ngOnChanges(changes: SimpleChanges): void {
    if ((changes['dokumenId'] || changes['isOpen']) && this.dokumenId && this.isOpen) {
      this.loadTimeline();
    }
  }

  loadTimeline(): void {
    if (!this.dokumenId) return;
    this.isLoading = true;
    this.errorMessage = '';

    this.disposisiService.getByDokumen(this.dokumenId).subscribe({
      next: res => {
        this.dokumen = res.data?.dokumen || null;
        this.disposisiList = res.data?.disposisi || [];
        this.timeline = res.data?.timeline || [];
        this.hiddenRahasiaCount = res.data?.hidden_rahasia_count || 0;
        this.isLoading = false;
      },
      error: err => {
        this.isLoading = false;
        this.errorMessage = err.error?.message || 'Gagal memuat riwayat disposisi dokumen.';
      }
    });
  }

  // Mengunduh berkas bukti tindak lanjut disposisi
  openBukti(disp: DisposisiItem): void {
    this.disposisiService.downloadBukti(disp.id).subscribe({
      next: blob => {
        const url = window.URL.createObjectURL(blob);
        window.open(url, '_blank');
        setTimeout(() => window.URL.revokeObjectURL(url), 10000);
      },
      error: () => {
        this.snackBar.open('Gagal membuka berkas bukti tindak lanjut.', 'Tutup', { duration: 4000 });
      }
    });
  }

  // Mencetak Lembar Disposisi Resmi Bawaslu berformat PDF (Sprint 2)
  cetakLembarPdf(): void {
    if (!this.dokumenId || this.isPrintingPdf) return;
    this.isPrintingPdf = true;

    this.disposisiService.downloadLembarPdfByDokumen(this.dokumenId).subscribe({
      next: blob => {
        this.isPrintingPdf = false;
        const pdfBlob = new Blob([blob], { type: 'application/pdf' });
        const url = window.URL.createObjectURL(pdfBlob);
        const a = document.createElement('a');
        const safeNo = (this.dokumen?.no_surat || this.dokumenId || 'disposisi').replace(/[^A-Za-z0-9_-]/g, '_');
        a.href = url;
        a.download = `Lembar_Disposisi_${safeNo}.pdf`;
        document.body.appendChild(a);
        a.click();
        document.body.removeChild(a);
        setTimeout(() => window.URL.revokeObjectURL(url), 5000);
      },
      error: err => {
        this.isPrintingPdf = false;
        this.snackBar.open(err.error?.message || 'Gagal mencetak PDF Lembar Disposisi.', 'Tutup', { duration: 4000 });
      }
    });
  }

  getStatusLabel(status: string | null): string {
    switch (status) {
      case 'PENDING': return 'Menunggu Dibaca';
      case 'READ': return 'Dibaca';
      case 'IN_PROGRESS': return 'Sedang Dikerjakan';
      case 'COMPLETED': return 'Selesai';
      case 'CANCELLED': return 'Dibatalkan';
      default: return status || '-';
    }
  }

  getStatusIcon(status: string): string {
    switch (status) {
      case 'PENDING': return 'mark_email_unread';
      case 'READ': return 'drafts';
      case 'IN_PROGRESS': return 'autorenew';
      case 'COMPLETED': return 'check_circle';
      case 'CANCELLED': return 'cancel';
      default: return 'radio_button_checked';
    }
  }

  getSifatLabel(sifat?: string): string {
    return (sifat || 'BIASA').replace('_', ' ');
  }
}
