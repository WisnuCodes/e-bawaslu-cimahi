import { Component, OnInit, inject } from '@angular/core';
import { CommonModule } from '@angular/common';
import { ActivatedRoute, RouterModule } from '@angular/router';
import { MatIconModule } from '@angular/material/icon';
import { MatButtonModule } from '@angular/material/button';
import { MatProgressSpinnerModule } from '@angular/material/progress-spinner';
import { MatSnackBar } from '@angular/material/snack-bar';
import {
  DigitalSignService,
  PublicVerifyDocumentData,
  TamperCheckResult
} from '../../../../core/services/digital-sign/digital-sign.service';

@Component({
  selector: 'app-verify-doc',
  standalone: true,
  imports: [
    CommonModule,
    RouterModule,
    MatIconModule,
    MatButtonModule,
    MatProgressSpinnerModule
  ],
  templateUrl: './verify-doc.component.html',
  styleUrl: './verify-doc.component.css'
})
export class VerifyDocComponent implements OnInit {
  private route = inject(ActivatedRoute);
  private digitalSignService = inject(DigitalSignService);
  private snackBar = inject(MatSnackBar);

  token = '';
  isLoading = true;
  isValid = false;
  errorMessage = '';
  docData: PublicVerifyDocumentData | null = null;

  // State Uji Keutuhan File PDF Mandiri (SHA-256 Tamper Check)
  selectedFile: File | null = null;
  fileError = '';
  isCheckingPdf = false;
  tamperResult: TamperCheckResult | null = null;
  isDragOver = false;

  ngOnInit(): void {
    this.route.paramMap.subscribe(params => {
      this.token = params.get('token') || '';
      this.verifyToken();
    });
  }

  // Memanggil endpoint publik GET /api/verify-doc/{token} tanpa login
  verifyToken(): void {
    if (!this.token.trim()) {
      this.isLoading = false;
      this.isValid = false;
      this.errorMessage = 'Token verifikasi QR-Code tidak ditemukan pada tautan URL.';
      return;
    }

    this.isLoading = true;
    this.isValid = false;
    this.errorMessage = '';
    this.docData = null;
    this.tamperResult = null;
    this.selectedFile = null;
    this.fileError = '';

    this.digitalSignService.verifyPublic(this.token).subscribe({
      next: res => {
        this.isLoading = false;
        this.isValid = !!(res?.valid && res?.data);
        this.docData = res?.data || null;
        if (!this.isValid) {
          this.errorMessage = res?.message || 'Dokumen tidak terdaftar atau token tidak valid.';
        }
      },
      error: err => {
        this.isLoading = false;
        this.isValid = false;
        this.docData = null;
        this.errorMessage = err.error?.message
          || 'Dokumen tidak terdaftar atau token verifikasi QR-Code tidak valid pada server resmi Bawaslu Kota Cimahi.';
      }
    });
  }

  // Menangani pemilihan file PDF melalui input file maupun drag-and-drop
  onFileSelected(event: Event): void {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0];
    this.handlePickedFile(file);
    input.value = '';
  }

  onDragOver(event: DragEvent): void {
    event.preventDefault();
    this.isDragOver = true;
  }

  onDragLeave(event: DragEvent): void {
    event.preventDefault();
    this.isDragOver = false;
  }

  onDrop(event: DragEvent): void {
    event.preventDefault();
    this.isDragOver = false;
    const file = event.dataTransfer?.files?.[0];
    this.handlePickedFile(file);
  }

  private handlePickedFile(file?: File): void {
    this.selectedFile = null;
    this.fileError = '';
    this.tamperResult = null;

    if (!file) return;

    if (!/\.pdf$/i.test(file.name)) {
      this.fileError = 'Berkas uji keutuhan wajib berformat PDF (.pdf).';
      return;
    }

    if (file.size > 10 * 1024 * 1024) {
      this.fileError = 'Ukuran berkas PDF maksimal 10 MB.';
      return;
    }

    this.selectedFile = file;
  }

  // Mengirim berkas PDF ke endpoint publik POST /api/verify-doc/{token}/check-pdf untuk uji SHA-256
  runTamperCheck(): void {
    if (!this.selectedFile || !this.token || this.isCheckingPdf) return;

    this.isCheckingPdf = true;
    this.fileError = '';
    this.tamperResult = null;

    this.digitalSignService.checkPdfIntegrity(this.token, this.selectedFile).subscribe({
      next: res => {
        this.isCheckingPdf = false;
        this.tamperResult = res.data;
      },
      error: err => {
        this.isCheckingPdf = false;
        this.fileError = err.error?.message || 'Gagal menjalankan pengujian integritas berkas PDF.';
      }
    });
  }

  copyToClipboard(text: string, label: string): void {
    if (!text) return;
    navigator.clipboard?.writeText(text).then(() => {
      this.snackBar.open(`${label} berhasil disalin ke papan klip.`, 'Tutup', { duration: 3000 });
    }).catch(() => {
      this.snackBar.open(`Gagal menyalin ${label}.`, 'Tutup', { duration: 3000 });
    });
  }

  formatBytes(bytes: number): string {
    if (!bytes || bytes <= 0) return '0 B';
    if (bytes < 1024) return `${bytes} B`;
    if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(1)} KB`;
    return `${(bytes / (1024 * 1024)).toFixed(2)} MB`;
  }
}
