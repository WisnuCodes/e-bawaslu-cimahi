import { Injectable, inject, signal } from '@angular/core';
import { HttpParams } from '@angular/common/http';
import { Observable, tap } from 'rxjs';
import { ApiService } from '../api.service';

export type JenisNaskah = 'SURAT_BALASAN' | 'SURAT_TUGAS' | 'SURAT_UNDANGAN' | 'NOTA_DINAS';
export type SifatSuratKeluar = 'BIASA' | 'PENTING' | 'SEGERA' | 'RAHASIA';
export type StatusSuratKeluar =
  | 'DRAFT'
  | 'MENUNGGU_PARAF_KADIV'
  | 'MENUNGGU_PARAF_KOORSEK'
  | 'MENUNGGU_PERSETUJUAN_KETUA'
  | 'PERLU_REVISI'
  | 'TERBIT_TERVERIFIKASI'
  | 'DIBATALKAN';

export interface KodeKlasifikasiItem {
  id: string;
  kode: string;
  nama_klasifikasi: string;
  deskripsi?: string | null;
  is_active: boolean;
}

export interface PreviewNomorData {
  kode_klasifikasi: string;
  nama_klasifikasi: string;
  kode_satker: string;
  jenis_naskah: JenisNaskah;
  counter_bucket: string;
  tahun: number;
  bulan: string;
  estimasi_urutan: number;
  estimasi_nomor: string;
  pola_nomor: string;
}

export interface ReviewerOption {
  user_id: string;
  name: string;
  username: string;
  email: string;
  role: string;
  divisi_id?: string | null;
  nama_divisi: string;
  has_whatsapp: boolean;
  same_divisi?: boolean;
}

export interface ReviewersResponseData {
  kadiv: ReviewerOption[];
  koorsek: ReviewerOption[];
  ketua: ReviewerOption[];
  pegawai: ReviewerOption[];
}

export interface SuratKeluarSummary {
  draft_saya: number;
  perlu_revisi_saya: number;
  sedang_diproses_saya: number;
  menunggu_paraf_saya: number;
  terbit_count: number;
  total_visible: number;
  badge_count: number;
}

export interface SuratKeluarStepperStep {
  step: number;
  key: 'PEMBUAT' | 'KADIV' | 'KOORSEK' | 'KETUA';
  label: string;
  state: 'pending' | 'active' | 'completed' | 'revision' | 'skipped' | 'cancelled';
  actor_name?: string | null;
  actor_role?: string | null;
  timestamp?: string | null;
}

export interface RiwayatParafItem {
  id: string;
  aksi: string;
  status_lama: StatusSuratKeluar | null;
  status_baru: StatusSuratKeluar;
  versi_revisi: number;
  catatan: string | null;
  created_at: string;
  actor: {
    user_id: string;
    name: string;
    role: string;
    divisi?: string | null;
  } | null;
}

export interface PegawaiDitugaskanItem {
  nama: string;
  jabatan?: string;
  nip?: string;
}

export interface MetaSuratKeluar {
  // SURAT_UNDANGAN
  hari_tanggal?: string;
  waktu_mulai?: string;
  waktu_selesai?: string;
  tempat?: string;
  acara?: string;
  // SURAT_TUGAS
  dasar_tugas?: string;
  daftar_pegawai_ditugaskan?: PegawaiDitugaskanItem[];
  tanggal_mulai?: string;
  tanggal_selesai?: string;
  lokasi_tugas?: string;
  // SURAT_BALASAN
  nomor_surat_rujukan?: string;
  tanggal_surat_rujukan?: string;
}

export interface SuratKeluarDraftItem {
  draft_id: string;
  disposisi_id: string | null;
  klasifikasi_id: string;
  divisi_id: string;
  pembuat_id: string;
  jenis_naskah: JenisNaskah;
  jenis_naskah_label: string;
  sifat: SifatSuratKeluar;
  tujuan_penerima: string;
  alamat_tujuan: string | null;
  perihal: string;
  lampiran: string | null;
  tanggal_surat: string;
  isi_surat: string;
  tembusan: string | null;
  meta_surat: MetaSuratKeluar | null;
  status: StatusSuratKeluar;
  versi_revisi: number;
  current_reviewer_id: string | null;
  nomor_surat_resmi: string | null;
  arsip_id: string | null;
  signed_file_path: string | null;
  catatan_revisi_terakhir: string | null;
  published_at: string | null;
  created_at: string;
  updated_at: string;
  klasifikasi?: {
    id: string;
    kode: string;
    nama_klasifikasi: string;
  } | null;
  divisi?: {
    divisi_id: string;
    nama_divisi: string;
  } | null;
  pembuat?: {
    user_id: string;
    name: string;
    role: string;
    divisi?: string | null;
  } | null;
  current_reviewer?: {
    user_id: string;
    name: string;
    role: string;
    divisi?: string | null;
  } | null;
  disposisi?: {
    id: string;
    status: string;
    sifat: string;
    instruksi: string;
    no_surat_masuk?: string | null;
    perihal_surat_masuk?: string | null;
    tgl_surat_masuk?: string | null;
    pengirim_surat_masuk?: string | null;
  } | null;
  arsip?: {
    id: string;
    no_surat: string;
    kategori: string;
    document_hash?: string | null;
    qr_verification_token?: string | null;
    verify_url?: string | null;
    signed_at?: string | null;
    signed_by_name?: string | null;
    signed_by_role?: string | null;
    is_locked?: boolean;
  } | null;
  stepper: SuratKeluarStepperStep[];
  agenda_rapat?: Array<{
    rapat_id: string;
    judul_rapat: string;
    tanggal_rapat: string | null;
    waktu_mulai: string;
    status: string;
    notulensi_status: string | null;
    qr_verification_token: string | null;
  }>;
  permissions: {
    can_edit: boolean;
    can_ajukan: boolean;
    can_paraf: boolean;
    can_revisi: boolean;
    can_terbitkan: boolean;
    can_batalkan: boolean;
  };
  riwayat_paraf?: RiwayatParafItem[];
}

export interface SuratKeluarListResponse {
  success: boolean;
  data: SuratKeluarDraftItem[];
  meta: {
    tab: string;
    summary: SuratKeluarSummary;
  };
}

export interface CreateSuratKeluarPayload {
  disposisi_id?: string | null;
  klasifikasi_id: string;
  divisi_id?: string | null;
  jenis_naskah: JenisNaskah;
  sifat: SifatSuratKeluar;
  tujuan_penerima: string;
  alamat_tujuan?: string | null;
  perihal: string;
  lampiran?: string | null;
  tanggal_surat: string;
  isi_surat: string;
  tembusan?: string | null;
  meta_surat?: MetaSuratKeluar | null;
}

const DEFAULT_SUMMARY: SuratKeluarSummary = {
  draft_saya: 0,
  perlu_revisi_saya: 0,
  sedang_diproses_saya: 0,
  menunggu_paraf_saya: 0,
  terbit_count: 0,
  total_visible: 0,
  badge_count: 0,
};

@Injectable({
  providedIn: 'root'
})
export class SuratKeluarService {
  private api = inject(ApiService);

  // Signal global ringkasan & badge counter untuk Sidebar dan Dashboard Utama
  readonly summary = signal<SuratKeluarSummary>({ ...DEFAULT_SUMMARY });
  readonly badgeCount = signal<number>(0);

  private applySummary(sum?: SuratKeluarSummary | null): void {
    if (!sum) return;
    this.summary.set(sum);
    this.badgeCount.set(typeof sum.badge_count === 'number' ? sum.badge_count : 0);
  }

  // Mereset badge counter saat pengguna logout agar tidak terbawa ke sesi akun berikutnya
  resetSummary(): void {
    this.summary.set({ ...DEFAULT_SUMMARY });
    this.badgeCount.set(0);
  }

  // Menyegarkan angka counter antrean paraf & revisi secara ringan
  refreshSummary(): void {
    this.api.get<{ success: boolean; data: SuratKeluarSummary }>('/surat-keluar/summary').subscribe({
      next: res => this.applySummary(res?.data),
      error: () => {}
    });
  }

  getSummary(): Observable<{ success: boolean; data: SuratKeluarSummary }> {
    return this.api.get<{ success: boolean; data: SuratKeluarSummary }>('/surat-keluar/summary').pipe(
      tap(res => this.applySummary(res?.data))
    );
  }

  // Mengambil daftar master kode klasifikasi Perbawaslu 11/2020
  getKlasifikasi(activeOnly = true): Observable<{ success: boolean; data: KodeKlasifikasiItem[] }> {
    const params = activeOnly ? new HttpParams().set('active_only', '1') : new HttpParams();
    return this.api.get<{ success: boolean; data: KodeKlasifikasiItem[] }>('/surat-keluar/klasifikasi', params);
  }

  // Menambahkan kode klasifikasi surat baru (khusus Super Admin)
  createKlasifikasi(payload: {
    kode: string;
    nama_klasifikasi: string;
    deskripsi?: string;
    is_active?: boolean;
  }): Observable<{ success: boolean; message: string; data: KodeKlasifikasiItem }> {
    return this.api.post<{ success: boolean; message: string; data: KodeKlasifikasiItem }>('/surat-keluar/klasifikasi', payload);
  }

  // Mengambil daftar pejabat reviewer & daftar pegawai aktif
  getReviewers(): Observable<{ success: boolean; data: ReviewersResponseData }> {
    return this.api.get<{ success: boolean; data: ReviewersResponseData }>('/surat-keluar/reviewers');
  }

  // Pratinjau format Nomor Surat Otomatis Perbawaslu tanpa menaikkan counter
  previewNomor(klasifikasiId: string, jenisNaskah: JenisNaskah, tanggalSurat?: string): Observable<{ success: boolean; data: PreviewNomorData }> {
    let params = new HttpParams()
      .set('klasifikasi_id', klasifikasiId)
      .set('jenis_naskah', jenisNaskah);
    if (tanggalSurat) {
      params = params.set('tanggal_surat', tanggalSurat);
    }
    return this.api.get<{ success: boolean; data: PreviewNomorData }>('/surat-keluar/preview-nomor', params);
  }

  // Mengambil daftar draft surat keluar sesuai tab dan filter
  getList(options?: {
    tab?: 'all' | 'my_drafts' | 'need_my_paraf' | 'need_revision' | 'published';
    jenis_naskah?: string;
    sifat?: string;
    status?: string;
    disposisi_id?: string;
    search?: string;
  }): Observable<SuratKeluarListResponse> {
    let params = new HttpParams();
    if (options?.tab) params = params.set('tab', options.tab);
    if (options?.jenis_naskah) params = params.set('jenis_naskah', options.jenis_naskah);
    if (options?.sifat) params = params.set('sifat', options.sifat);
    if (options?.status) params = params.set('status', options.status);
    if (options?.disposisi_id) params = params.set('disposisi_id', options.disposisi_id);
    if (options?.search) params = params.set('search', options.search);

    return this.api.get<SuratKeluarListResponse>('/surat-keluar', params).pipe(
      tap(res => this.applySummary(res?.meta?.summary))
    );
  }

  // Mengambil detail lengkap satu draft beserta stepper & riwayat paraf
  getDetail(draftId: string): Observable<{ success: boolean; data: SuratKeluarDraftItem }> {
    return this.api.get<{ success: boolean; data: SuratKeluarDraftItem }>(`/surat-keluar/${draftId}`);
  }

  // Membuat draft surat keluar baru
  createDraft(payload: CreateSuratKeluarPayload): Observable<{ success: boolean; message: string; data: SuratKeluarDraftItem }> {
    return this.api.post<{ success: boolean; message: string; data: SuratKeluarDraftItem }>('/surat-keluar', payload).pipe(
      tap(() => this.refreshSummary())
    );
  }

  // Memperbarui draft (saat status DRAFT atau PERLU_REVISI)
  updateDraft(draftId: string, payload: Partial<CreateSuratKeluarPayload>): Observable<{ success: boolean; message: string; data: SuratKeluarDraftItem }> {
    return this.api.put<{ success: boolean; message: string; data: SuratKeluarDraftItem }>(`/surat-keluar/${draftId}`, payload).pipe(
      tap(() => this.refreshSummary())
    );
  }

  // Mengajukan draft ke jenjang paraf berikutnya
  ajukanParaf(draftId: string, payload?: { reviewer_id?: string | null; catatan?: string | null }): Observable<{ success: boolean; message: string; data: SuratKeluarDraftItem; meta?: any }> {
    return this.api.post<{ success: boolean; message: string; data: SuratKeluarDraftItem; meta?: any }>(`/surat-keluar/${draftId}/ajukan`, payload || {}).pipe(
      tap(() => this.refreshSummary())
    );
  }

  // Memaraf & meneruskan draft (Kordiv -> Koorsek -> Ketua)
  parafDraft(draftId: string, payload?: { next_reviewer_id?: string | null; catatan?: string | null }): Observable<{ success: boolean; message: string; data: SuratKeluarDraftItem; meta?: any }> {
    return this.api.post<{ success: boolean; message: string; data: SuratKeluarDraftItem; meta?: any }>(`/surat-keluar/${draftId}/paraf`, payload || {}).pipe(
      tap(() => this.refreshSummary())
    );
  }

  // Mengembalikan draft kepada pembuat dengan catatan revisi wajib
  kembalikanRevisi(draftId: string, catatan: string): Observable<{ success: boolean; message: string; data: SuratKeluarDraftItem; meta?: any }> {
    return this.api.post<{ success: boolean; message: string; data: SuratKeluarDraftItem; meta?: any }>(`/surat-keluar/${draftId}/revisi`, { catatan }).pipe(
      tap(() => this.refreshSummary())
    );
  }

  // Persetujuan final Ketua Bawaslu: generate nomor otomatis, PDF resmi, auto-arsip, & auto-QR SHA-256
  terbitkanSurat(draftId: string, catatan?: string | null): Observable<{ success: boolean; message: string; data: SuratKeluarDraftItem; meta?: any }> {
    return this.api.post<{ success: boolean; message: string; data: SuratKeluarDraftItem; meta?: any }>(`/surat-keluar/${draftId}/terbitkan`, { catatan: catatan || null }).pipe(
      tap(() => this.refreshSummary())
    );
  }

  // Membatalkan draft surat keluar dengan alasan wajib
  batalkanDraft(draftId: string, alasan: string): Observable<{ success: boolean; message: string; data: SuratKeluarDraftItem }> {
    return this.api.post<{ success: boolean; message: string; data: SuratKeluarDraftItem }>(`/surat-keluar/${draftId}/batalkan`, { alasan }).pipe(
      tap(() => this.refreshSummary())
    );
  }

  // Mengambil berkas PDF pratinjau draft (atau PDF final ber-QR jika sudah terbit)
  getPreviewPdf(draftId: string): Observable<Blob> {
    return this.api.getBlob(`/surat-keluar/${draftId}/preview-pdf`);
  }

  // Mengunduh berkas PDF final terverifikasi QR-Code secara utuh (identik dengan SHA-256 database)
  downloadSignedPdf(draftId: string): Observable<Blob> {
    return this.api.getBlob(`/surat-keluar/${draftId}/download-signed`);
  }
}
