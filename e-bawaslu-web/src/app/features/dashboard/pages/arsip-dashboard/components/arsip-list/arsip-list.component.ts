import { A11yModule } from '@angular/cdk/a11y';
import { Component, inject, ViewChild, ElementRef, OnInit, effect, OnDestroy, untracked } from '@angular/core';
import { CommonModule } from '@angular/common';
import { FormsModule, ReactiveFormsModule } from '@angular/forms';
import { MatCardModule } from '@angular/material/card';
import { MatTableModule, MatTableDataSource } from '@angular/material/table';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatInputModule } from '@angular/material/input';
import { MatIconModule } from '@angular/material/icon';
import { MatButtonModule } from '@angular/material/button';
import { MatTooltipModule } from '@angular/material/tooltip';
import { MatSelectModule } from '@angular/material/select';
import { MatProgressSpinnerModule } from '@angular/material/progress-spinner';
import { MatPaginatorModule, MatPaginator } from '@angular/material/paginator';
import { ArsipFacade } from '../../arsip.facade';
import { ArsipItem } from '../../../../../../core/services/arsip/arsip.service';
import { DigitalSignService, SignQrResponseData } from '../../../../../../core/services/digital-sign/digital-sign.service';
import { DisposisiService } from '../../../../../../core/services/disposisi/disposisi.service';
import { FilePreviewComponent } from '../../../../../../shared/components/molecules/file-preview/file-preview.component';
import { DisposisiModalComponent, DisposisiTargetDokumen } from '../../../disposisi-dashboard/components/disposisi-modal/disposisi-modal.component';
import { DisposisiTimelineComponent } from '../../../disposisi-dashboard/components/disposisi-timeline/disposisi-timeline.component';
import { Subject, Subscription } from 'rxjs';
import { debounceTime, distinctUntilChanged } from 'rxjs/operators';

@Component({
  selector: 'app-arsip-list',
  standalone: true,
  imports: [
    CommonModule,
    A11yModule,
    FormsModule,
    ReactiveFormsModule,
    MatCardModule,
    MatTableModule,
    MatFormFieldModule,
    MatInputModule,
    MatIconModule,
    MatButtonModule,
    MatTooltipModule,
    MatSelectModule,
    MatProgressSpinnerModule,
    MatPaginatorModule,
    FilePreviewComponent,
    DisposisiModalComponent,
    DisposisiTimelineComponent
  ],
  templateUrl: './arsip-list.component.html',
  styleUrls: ['../../arsip-modal.shared.css', './arsip-list.component.css']
})
export class ArsipListComponent implements OnInit, OnDestroy {
  public facade = inject(ArsipFacade);
  private digitalSignService = inject(DigitalSignService);
  private disposisiService = inject(DisposisiService);

  @ViewChild(MatPaginator) paginator!: MatPaginator;
  @ViewChild('revisiFileInput') revisiFileInput!: ElementRef<HTMLInputElement>;

  dataSource = new MatTableDataSource<ArsipItem>([]);
  displayedColumns: string[] = ['no_surat', 'perihal', 'kategori', 'klasifikasi', 'versi', 'tanggal', 'aksi'];

  // Local state for modals
  revisiCatatan: string = '';
  revisiFile: File | null = null;
  revisiFileError: string = '';
  deleteReason: string = '';

  // State modal E-Disposisi (Buat Disposisi & Riwayat Timeline Surat Masuk)
  showDisposisiModal = false;
  selectedDisposisiDokumen: DisposisiTargetDokumen | null = null;
  showTimelineModal = false;
  timelineDokumenId: string | null = null;

  // State modal & proses Pengesahan QR-Code Kriptografis SHA-256 (Sprint 2)
  showSignQrModal = false;
  signQrTargetDoc: ArsipItem | null = null;
  isSigningQr = false;
  signQrResult: SignQrResponseData | null = null;
  signQrError = '';
  isDownloadingSigned: { [id: string]: boolean } = {};
  isPrintingLembar: { [id: string]: boolean } = {};

  private searchSubject = new Subject<string>();
  private searchSubscription?: Subscription;

  constructor() {
    effect(() => {
      const documents = this.facade.documents();
      const query = this.facade.searchQuery();
      // Material creates row views and updates internal signals synchronously.
      // Keep that work outside the reactive effect's tracking context.
      untracked(() => {
        this.dataSource.data = documents;
        this.dataSource.filter = query.trim().toLowerCase();
        this.dataSource.paginator?.firstPage();
      });
    });
  }

  ngOnInit(): void {
    this.facade.loadDocuments();
    if (this.facade.canViewLogs()) {
      this.facade.loadLogs();
    }

    this.searchSubscription = this.searchSubject.pipe(
      debounceTime(300),
      distinctUntilChanged()
    ).subscribe(filterValue => {
      this.facade.setFilter('searchQuery', filterValue);
      this.dataSource.filter = filterValue.trim().toLowerCase();
      if (this.dataSource.paginator) {
        this.dataSource.paginator.firstPage();
      }
    });
  }

  ngOnDestroy(): void {
    this.searchSubscription?.unsubscribe();
    this.facade.closePreview();
  }

  ngAfterViewInit() {
    this.dataSource.paginator = this.paginator;
  }

  onSearchInput(event: Event) {
    const filterValue = (event.target as HTMLInputElement).value;
    this.searchSubject.next(filterValue);
  }

  getDivisiName(divisiId: string): string {
    const found = this.facade.divisiList().find(d => d.divisi_id === divisiId);
    return found ? found.nama_divisi : '-';
  }

  // Revisi
  openRevisiModal(doc: ArsipItem) {
    this.facade.setSelectedArsip(doc);
    this.revisiCatatan = '';
    this.revisiFile = null;
    this.revisiFileError = '';
    this.facade.setModal('showRevisiModal', true);
  }

  onRevisiFileSelected(event: any) {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0];
    this.revisiFile = null;
    this.revisiFileError = '';
    if (!file) return;

    const fileName = file.name.toLowerCase();
    const ext = fileName.split('.').pop() || '';

    // Menolak file format exe, zip, dan executable / archive lainnya
    if (['zip', 'exe', 'rar', '7z', 'tar', 'gz', 'bat', 'cmd', 'sh', 'bin', 'msi', 'com'].includes(ext)) {
      this.revisiFileError = `Format berkas tidak didukung. Sistem menolak pemilihan file berkas .${ext}. Berkas revisi tidak boleh berupa arsip terkompresi (.zip) atau berkas program/executable (.exe). Harap unggah dokumen dengan format PDF, DOC, DOCX, JPG, atau PNG.`;
      input.value = '';
      this.facade.showNotification(`Format berkas tidak didukung: Pemilihan file .${ext} ditolak oleh sistem.`, 'error');
      return;
    }

    // Validasi format dokumen yang diizinkan (PDF, DOC, DOCX, JPG, JPEG, PNG)
    if (!/\.(pdf|docx?|jpe?g|png)$/i.test(file.name)) {
      this.revisiFileError = 'Format berkas tidak didukung. Harap pilih dokumen dengan format PDF, DOC, DOCX, JPG, atau PNG.';
      input.value = '';
      this.facade.showNotification('Format berkas tidak didukung. Harap gunakan format berkas dokumen resmi.', 'error');
      return;
    }

    // Validasi batas ukuran file (maks 5 MB)
    if (file.size > 5 * 1024 * 1024) {
      this.revisiFileError = 'Ukuran berkas melebihi batas maksimal 5 MB.';
      input.value = '';
      this.facade.showNotification('Ukuran berkas melebihi batas maksimal 5 MB.', 'error');
      return;
    }

    this.revisiFile = file;
  }

  submitRevisi() {
    if (!this.revisiFile) {
      this.facade.showNotification('Mohon pilih berkas revisi yang valid.', 'error');
      return;
    }

    const fileName = this.revisiFile.name.toLowerCase();
    const ext = fileName.split('.').pop() || '';
    if (['zip', 'exe'].includes(ext) || !/\.(pdf|docx?|jpe?g|png)$/i.test(this.revisiFile.name)) {
      this.revisiFileError = 'Format berkas tidak didukung. Berkas format .zip atau .exe ditolak oleh sistem.';
      this.facade.showNotification('Format berkas tidak didukung. Revisi ditolak.', 'error');
      return;
    }

    if (!this.revisiCatatan.trim()) {
      this.facade.showNotification('Mohon berikan catatan alasan revisi.', 'error');
      return;
    }

    const doc = this.facade.selectedArsip();
    if (doc) {
      const formData = new FormData();
      formData.append('file_dokumen', this.revisiFile);
      formData.append('catatan_revisi', this.revisiCatatan);
      this.facade.uploadRevisi(doc.id, formData);
    }
  }

  // Soft Delete
  openDeleteModal(doc: ArsipItem) {
    this.facade.setSelectedArsip(doc);
    this.deleteReason = '';
    this.facade.setModal('showDeleteModal', true);
  }

  submitDelete() {
    if (this.deleteReason.trim().length < 10) {
      this.facade.showNotification('Alasan wajib diisi minimal 10 karakter untuk Audit Trail.', 'error');
      return;
    }
    const doc = this.facade.selectedArsip();
    if (doc) {
      this.facade.deleteArsip(doc.id, this.deleteReason);
    }
  }

  // Pengecekan apakah dokumen termasuk kategori Surat Masuk (memenuhi syarat untuk E-Disposisi)
  isSuratMasuk(doc: ArsipItem): boolean {
    const k = (doc.kategori || '').trim().toLowerCase();
    return k === 'surat masuk' || k === 'surat_masuk';
  }

  // Membuka modal Buat Disposisi untuk dokumen Surat Masuk
  openDisposisiModal(doc: ArsipItem): void {
    this.selectedDisposisiDokumen = {
      id: doc.id,
      no_surat: doc.no_surat,
      perihal: doc.perihal,
      tgl_surat: doc.tgl_surat,
      pengirim: doc.pengirim
    };
    this.showDisposisiModal = true;
  }

  // Menutup modal dan menyegarkan daftar arsip setelah disposisi dibuat
  onDisposisiSubmitted(): void {
    this.showDisposisiModal = false;
    this.selectedDisposisiDokumen = null;
    this.facade.loadDocuments();
    if (this.facade.canViewLogs()) {
      this.facade.loadLogs();
    }
  }

  // Membuka modal Timeline & Riwayat Disposisi suatu Surat Masuk
  openDisposisiTimeline(doc: ArsipItem): void {
    this.timelineDokumenId = doc.id;
    this.showTimelineModal = true;
  }

  // Pengecekan apakah dokumen memenuhi syarat Stamping QR-Code (PDF & kategori persuratan resmi)
  canGenerateQrForDoc(doc: ArsipItem): boolean {
    if (!this.facade.authService.canSignQr) return false;
    const kat = (doc.kategori || '').trim().toLowerCase();
    const isSignableCategory = [
      'surat keluar',
      'surat_keluar',
      'surat keputusan',
      'surat_keputusan',
      'nota dinas',
      'nota_dinas',
      'lembar disposisi',
      'lembar_disposisi'
    ].includes(kat);
    const isPdf = (doc.file_path || '').toLowerCase().endsWith('.pdf');
    return isSignableCategory && isPdf;
  }

  // Membuka modal Generate QR Sign & Stamp PDF
  openSignQrModal(doc: ArsipItem): void {
    this.signQrTargetDoc = doc;
    this.signQrResult = null;
    this.signQrError = '';
    this.showSignQrModal = true;
  }

  closeSignQrModal(): void {
    if (this.isSigningQr) return;
    this.showSignQrModal = false;
    this.signQrTargetDoc = null;
    this.signQrResult = null;
    this.signQrError = '';
  }

  // Menjalankan proses stamping QR-Code Kriptografis SHA-256 di backend
  confirmSignQr(): void {
    if (!this.signQrTargetDoc || this.isSigningQr) return;

    this.isSigningQr = true;
    this.signQrError = '';

    this.digitalSignService.signQr(this.signQrTargetDoc.id).subscribe({
      next: res => {
        this.isSigningQr = false;
        this.signQrResult = res.data;
        this.facade.showNotification('Dokumen berhasil disahkan dengan QR-Code Kriptografis (SHA-256)!', 'success');
        this.facade.loadDocuments();
        if (this.facade.canViewLogs()) {
          this.facade.loadLogs();
        }
      },
      error: err => {
        this.isSigningQr = false;
        this.signQrError = err.error?.message || 'Gagal melakukan pengesahan QR-Code pada dokumen PDF.';
        this.facade.showNotification(this.signQrError, 'error');
      }
    });
  }

  // Mengunduh berkas PDF hasil stamping QR-Code (utuh tanpa watermark dinamis agar hash SHA-256 identik)
  downloadSignedPdf(doc: ArsipItem | { id: string; no_surat: string }): void {
    if (this.isDownloadingSigned[doc.id]) return;
    this.isDownloadingSigned[doc.id] = true;

    this.digitalSignService.downloadSignedPdf(doc.id).subscribe({
      next: blob => {
        this.isDownloadingSigned[doc.id] = false;
        const pdfBlob = new Blob([blob], { type: 'application/pdf' });
        const url = window.URL.createObjectURL(pdfBlob);
        const a = document.createElement('a');
        const safeNo = (doc.no_surat || doc.id).replace(/[^A-Za-z0-9_-]/g, '_');
        a.href = url;
        a.download = `TERVERIFIKASI_QR_${safeNo}.pdf`;
        document.body.appendChild(a);
        a.click();
        document.body.removeChild(a);
        setTimeout(() => window.URL.revokeObjectURL(url), 4000);
      },
      error: err => {
        this.isDownloadingSigned[doc.id] = false;
        this.facade.showNotification(err.error?.message || 'Gagal mengunduh berkas PDF ber-QR.', 'error');
      }
    });
  }

  // Membuka halaman Portal Publik Verifikasi Dokumen (/verify-doc/:token) di tab baru
  openPublicVerifyPage(token: string | null | undefined): void {
    if (!token) return;
    window.open(`/verify-doc/${encodeURIComponent(token)}`, '_blank', 'noopener');
  }

  // Menyalin tautan halaman Portal Publik Verifikasi Dokumen ke papan klip (clipboard)
  copyPublicVerifyLink(token: string | null | undefined): void {
    if (!token) return;
    const url = `${window.location.origin}/verify-doc/${encodeURIComponent(token)}`;
    if (navigator.clipboard && navigator.clipboard.writeText) {
      navigator.clipboard.writeText(url).then(() => {
        this.facade.showNotification('Tautan verifikasi publik QR-Code berhasil disalin!', 'success');
      }).catch(() => {
        this.fallbackCopyText(url);
      });
    } else {
      this.fallbackCopyText(url);
    }
  }

  private fallbackCopyText(text: string): void {
    const textarea = document.createElement('textarea');
    textarea.value = text;
    textarea.style.position = 'fixed';
    textarea.style.opacity = '0';
    document.body.appendChild(textarea);
    textarea.select();
    try {
      document.execCommand('copy');
      this.facade.showNotification('Tautan verifikasi publik QR-Code berhasil disalin!', 'success');
    } catch {
      this.facade.showNotification('Gagal menyalin tautan otomatis. Silakan salin manual dari Portal Verifikasi.', 'error');
    } finally {
      document.body.removeChild(textarea);
    }
  }

  // Mencetak langsung PDF Lembar Disposisi Resmi Bawaslu dari baris dokumen Surat Masuk
  printLembarDisposisi(doc: ArsipItem): void {
    if (this.isPrintingLembar[doc.id]) return;
    this.isPrintingLembar[doc.id] = true;

    this.disposisiService.downloadLembarPdfByDokumen(doc.id).subscribe({
      next: blob => {
        this.isPrintingLembar[doc.id] = false;
        const pdfBlob = new Blob([blob], { type: 'application/pdf' });
        const url = window.URL.createObjectURL(pdfBlob);
        const a = document.createElement('a');
        const safeNo = (doc.no_surat || doc.id).replace(/[^A-Za-z0-9_-]/g, '_');
        a.href = url;
        a.download = `Lembar_Disposisi_${safeNo}.pdf`;
        document.body.appendChild(a);
        a.click();
        document.body.removeChild(a);
        setTimeout(() => window.URL.revokeObjectURL(url), 5000);
        if (this.facade.canViewLogs()) {
          this.facade.loadLogs();
        }
      },
      error: err => {
        this.isPrintingLembar[doc.id] = false;
        this.facade.showNotification(err.error?.message || 'Gagal mencetak Lembar Disposisi PDF.', 'error');
      }
    });
  }

  // Menampilkan label aktor yang ramah dibaca pada tabel Log Aktivitas E-Arsip
  getLogActorLabel(log: any): string {
    if (log?.user?.username) return log.user.username;
    const action = (log?.action || '').toUpperCase();
    if (action === 'VERIFY_QR_PUBLIC' || action === 'TAMPER_CHECK_PDF') {
      return 'Verifikator Publik (Tanpa Login)';
    }
    if (action === 'REMIND_DISPOSISI_DEADLINE') {
      return 'Scheduler Pengingat Tenggat';
    }
    return 'Sistem Bawaslu';
  }
}
