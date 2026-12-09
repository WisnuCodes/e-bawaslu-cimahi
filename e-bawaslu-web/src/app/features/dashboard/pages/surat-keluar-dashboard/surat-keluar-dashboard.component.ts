import { Component, OnInit, inject } from '@angular/core';
import { CommonModule } from '@angular/common';
import { FormsModule } from '@angular/forms';
import { ActivatedRoute } from '@angular/router';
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
  KodeKlasifikasiItem,
  SuratKeluarDraftItem,
  SuratKeluarService,
  SuratKeluarSummary
} from '../../../../core/services/surat-keluar/surat-keluar.service';
import {
  DisposisiBalasanContext,
  SuratKeluarFormModalComponent
} from './components/surat-keluar-form-modal/surat-keluar-form-modal.component';
import { SuratKeluarDetailModalComponent } from './components/surat-keluar-detail-modal/surat-keluar-detail-modal.component';

type ActiveTabType = 'all' | 'my_drafts' | 'need_my_paraf' | 'need_revision' | 'published';

@Component({
  selector: 'app-surat-keluar-dashboard',
  standalone: true,
  imports: [
    CommonModule,
    FormsModule,
    MatCardModule,
    MatButtonModule,
    MatIconModule,
    MatFormFieldModule,
    MatInputModule,
    MatSelectModule,
    MatProgressSpinnerModule,
    MatTooltipModule,
    SuratKeluarFormModalComponent,
    SuratKeluarDetailModalComponent
  ],
  templateUrl: './surat-keluar-dashboard.component.html',
  styleUrl: './surat-keluar-dashboard.component.css'
})
export class SuratKeluarDashboardComponent implements OnInit {
  public authService = inject(AuthService);
  public suratKeluarService = inject(SuratKeluarService);
  private route = inject(ActivatedRoute);
  private snackBar = inject(MatSnackBar);

  activeTab: ActiveTabType = 'all';
  filterJenis = '';
  filterSifat = '';
  filterStatus = '';
  searchQuery = '';

  items: SuratKeluarDraftItem[] = [];
  summary: SuratKeluarSummary = {
    draft_saya: 0,
    perlu_revisi_saya: 0,
    sedang_diproses_saya: 0,
    menunggu_paraf_saya: 0,
    terbit_count: 0,
    total_visible: 0,
    badge_count: 0
  };
  isLoading = false;

  // Modal Form Buat/Edit Draft
  showFormModal = false;
  editTargetDraft: SuratKeluarDraftItem | null = null;
  disposisiContextForForm: DisposisiBalasanContext | null = null;

  // Modal Detail Draft & Stepper Paraf
  showDetailModal = false;
  selectedDraftId: string | null = null;
  detailReloadTrigger = 0;

  // Modal Kelola Master Klasifikasi (Super Admin)
  showKlasifikasiModal = false;
  klasifikasiList: KodeKlasifikasiItem[] = [];
  newKode = '';
  newNamaKlasifikasi = '';
  newDeskripsiKlasifikasi = '';
  isSavingKlasifikasi = false;

  ngOnInit(): void {
    const params = this.route.snapshot.queryParamMap;
    const tabParam = params.get('tab');
    if (
      tabParam === 'all' ||
      tabParam === 'my_drafts' ||
      tabParam === 'need_my_paraf' ||
      tabParam === 'need_revision' ||
      tabParam === 'published'
    ) {
      this.activeTab = tabParam;
    }

    const jenisParam = params.get('jenis_naskah');
    if (jenisParam) this.filterJenis = jenisParam.toUpperCase();

    this.loadDrafts();

    const draftIdParam = params.get('draft_id');
    if (draftIdParam) {
      this.openDetailById(draftIdParam);
    }
  }

  switchTab(tab: ActiveTabType): void {
    if (this.activeTab === tab) return;
    this.activeTab = tab;
    this.loadDrafts();
  }

  loadDrafts(): void {
    this.isLoading = true;
    this.suratKeluarService.getList({
      tab: this.activeTab,
      jenis_naskah: this.filterJenis || undefined,
      sifat: this.filterSifat || undefined,
      status: this.filterStatus || undefined,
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
        this.notify(err.error?.message || 'Gagal memuat daftar E-Surat Keluar.', 'error');
      }
    });
  }

  resetFilters(): void {
    this.filterJenis = '';
    this.filterSifat = '';
    this.filterStatus = '';
    this.searchQuery = '';
    this.loadDrafts();
  }

  openCreateModal(): void {
    this.editTargetDraft = null;
    this.disposisiContextForForm = null;
    this.showFormModal = true;
  }

  openEditModal(draft: SuratKeluarDraftItem): void {
    this.editTargetDraft = draft;
    this.disposisiContextForForm = null;
    this.showFormModal = true;
  }

  onFormSaved(savedDraft: SuratKeluarDraftItem): void {
    this.showFormModal = false;
    this.editTargetDraft = null;
    this.disposisiContextForForm = null;
    this.loadDrafts();

    if (this.showDetailModal && this.selectedDraftId === savedDraft.draft_id) {
      this.detailReloadTrigger++;
    }
  }

  openDetail(item: SuratKeluarDraftItem): void {
    this.openDetailById(item.draft_id);
  }

  openDetailById(draftId: string): void {
    this.selectedDraftId = draftId;
    this.showDetailModal = true;
    this.detailReloadTrigger++;
  }

  closeDetail(): void {
    this.showDetailModal = false;
    this.selectedDraftId = null;
  }

  onDetailStatusChanged(): void {
    this.loadDrafts();
  }

  openPdfNewTab(draft: SuratKeluarDraftItem, event?: Event): void {
    event?.stopPropagation();
    this.suratKeluarService.getPreviewPdf(draft.draft_id).subscribe({
      next: blob => {
        const url = window.URL.createObjectURL(new Blob([blob], { type: 'application/pdf' }));
        window.open(url, '_blank');
        setTimeout(() => window.URL.revokeObjectURL(url), 15000);
      },
      error: err => this.notify(err.error?.message || 'Gagal membuka pratinjau PDF.', 'error')
    });
  }

  openPublicVerifyPage(token: string | null | undefined, event?: Event): void {
    event?.stopPropagation();
    if (!token) return;
    window.open(`/verify-doc/${encodeURIComponent(token)}`, '_blank', 'noopener');
  }

  // Kelola Master Kode Klasifikasi (khusus Super Admin)
  openKlasifikasiModal(): void {
    this.showKlasifikasiModal = true;
    this.newKode = '';
    this.newNamaKlasifikasi = '';
    this.newDeskripsiKlasifikasi = '';
    this.suratKeluarService.getKlasifikasi(false).subscribe({
      next: res => {
        this.klasifikasiList = res.data || [];
      },
      error: () => {}
    });
  }

  submitKlasifikasi(): void {
    if (!this.newKode.trim() || !this.newNamaKlasifikasi.trim() || this.isSavingKlasifikasi) return;
    this.isSavingKlasifikasi = true;

    this.suratKeluarService.createKlasifikasi({
      kode: this.newKode.trim().toUpperCase(),
      nama_klasifikasi: this.newNamaKlasifikasi.trim(),
      deskripsi: this.newDeskripsiKlasifikasi.trim() || undefined,
      is_active: true
    }).subscribe({
      next: res => {
        this.isSavingKlasifikasi = false;
        this.newKode = '';
        this.newNamaKlasifikasi = '';
        this.newDeskripsiKlasifikasi = '';
        this.klasifikasiList = [...this.klasifikasiList, res.data].sort((a, b) => a.kode.localeCompare(b.kode));
        this.notify('Kode klasifikasi baru berhasil ditambahkan!', 'success');
      },
      error: err => {
        this.isSavingKlasifikasi = false;
        this.notify(err.error?.message || 'Gagal menambah kode klasifikasi.', 'error');
      }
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
