import { Injectable, inject, signal } from '@angular/core';
import { HttpParams } from '@angular/common/http';
import { Observable, tap } from 'rxjs';
import { ApiService } from '../api.service';

export type KategoriRapat = 'PLENO' | 'KOORDINASI_INTERNAL' | 'GAKKUMDU' | 'EKSTERNAL' | 'LAINNYA';
export type SifatRapat = 'BIASA' | 'PENTING' | 'SEGERA' | 'RAHASIA';
export type StatusRapat = 'TERJADWAL' | 'BERLANGSUNG' | 'SELESAI' | 'DIBATALKAN';
export type PeranRapat = 'PIMPINAN' | 'NOTULIS' | 'PESERTA' | 'NARASUMBER';
export type StatusKehadiranRapat = 'BELUM_KONFIRMASI' | 'HADIR' | 'IZIN' | 'TIDAK_HADIR';
export type StatusNotulensi = 'DRAFT' | 'FINAL_TERVERIFIKASI';
export type StatusActionItem = 'TODO' | 'IN_PROGRESS' | 'DONE';

export interface PegawaiRapatOption {
  user_id: string;
  name: string;
  username: string;
  email: string;
  role: string;
  divisi_id: string | null;
  nama_divisi: string;
  has_whatsapp: boolean;
}

export interface RapatUserMini {
  user_id: string;
  name: string;
  role: string;
  divisi?: string | null;
}

export interface PesertaRapatItem {
  id: string;
  user_id: string | null;
  is_eksternal: boolean;
  nama: string;
  nama_eksternal: string | null;
  instansi: string;
  instansi_eksternal: string | null;
  jabatan_peserta: string;
  peran_rapat: PeranRapat;
  status_kehadiran: StatusKehadiranRapat;
  waktu_hadir: string | null;
  catatan_kehadiran: string | null;
}

export interface NotulensiRapatDetail {
  notulensi_id: string;
  notulis_id: string;
  notulis_nama?: string | null;
  ringkasan_pembahasan: string;
  keputusan_rapat: string;
  catatan_tambahan: string | null;
  status: StatusNotulensi;
  arsip_id: string | null;
  nomor_notulensi: string | null;
  document_hash: string | null;
  qr_verification_token: string | null;
  verify_url: string | null;
  finalized_at: string | null;
  finalized_by: RapatUserMini | null;
  updated_at: string | null;
}

export interface RapatActionItem {
  id: string;
  pic_user_id: string;
  pic: RapatUserMini | null;
  uraian_tugas: string;
  batas_waktu: string | null;
  status: StatusActionItem;
  catatan_hasil: string | null;
  completed_at: string | null;
  can_update: boolean;
  can_delete: boolean;
}

export interface AgendaRapatItem {
  rapat_id: string;
  disposisi_id: string | null;
  surat_undangan_id: string | null;
  divisi_id: string;
  pembuat_id: string;
  pimpinan_rapat_id: string | null;
  notulis_id: string | null;
  judul_rapat: string;
  nomor_undangan: string | null;
  kategori_rapat: KategoriRapat;
  kategori_label: string;
  sifat: SifatRapat;
  tanggal_rapat: string;
  waktu_mulai: string;
  waktu_selesai: string | null;
  lokasi: string;
  tautan_daring: string | null;
  agenda_pembahasan: string;
  status: StatusRapat;
  reminder_h1_sent_at: string | null;
  catatan_pembatalan: string | null;
  created_at: string;
  updated_at: string;
  divisi: { divisi_id: string; nama_divisi: string } | null;
  pembuat: RapatUserMini | null;
  pimpinan_rapat: RapatUserMini | null;
  notulis: RapatUserMini | null;
  disposisi: {
    id: string;
    status: string;
    sifat: string;
    instruksi: string;
    no_surat_masuk: string | null;
    perihal_surat_masuk: string | null;
  } | null;
  surat_undangan: {
    draft_id: string;
    nomor_surat_resmi: string | null;
    perihal: string;
    status: string;
    qr_verification_token: string | null;
  } | null;
  stats: {
    total_peserta: number;
    hadir_count: number;
    izin_count: number;
    total_action_items: number;
    done_action_items: number;
  };
  my_presensi: {
    peserta_id: string;
    peran_rapat: PeranRapat;
    status_kehadiran: StatusKehadiranRapat;
    waktu_hadir: string | null;
  } | null;
  notulensi_summary: {
    notulensi_id: string;
    status: StatusNotulensi;
    arsip_id: string | null;
    nomor_notulensi: string | null;
    qr_verification_token: string | null;
    document_hash: string | null;
    verify_url: string | null;
    finalized_at: string | null;
  } | null;
  permissions: {
    can_manage: boolean;
    can_edit_rapat: boolean;
    can_edit_notulensi: boolean;
    can_finalize_notulensi: boolean;
    can_self_checkin: boolean;
  };
  peserta?: PesertaRapatItem[];
  notulensi?: NotulensiRapatDetail | null;
  action_items?: RapatActionItem[];
}

export interface RapatSummary {
  mendatang_count: number;
  berlangsung_count: number;
  selesai_count: number;
  butuh_notulensi_count: number;
  notulensi_terverifikasi_count: number;
  action_items_aktif_saya: number;
  total_visible: number;
  badge_count: number;
}

export interface RapatPrefillContext {
  source: 'DISPOSISI' | 'SURAT_UNDANGAN';
  disposisi_id?: string | null;
  surat_undangan_id?: string | null;
  judul_rapat?: string;
  nomor_undangan?: string | null;
  kategori_rapat?: KategoriRapat;
  sifat?: SifatRapat;
  tanggal_rapat?: string;
  waktu_mulai?: string;
  waktu_selesai?: string;
  lokasi?: string;
  agenda_pembahasan?: string;
  source_label?: string;
}

export interface CreateRapatPayload {
  disposisi_id?: string | null;
  surat_undangan_id?: string | null;
  pimpinan_rapat_id?: string | null;
  notulis_id?: string | null;
  judul_rapat: string;
  nomor_undangan?: string | null;
  kategori_rapat: KategoriRapat;
  sifat: SifatRapat;
  tanggal_rapat: string;
  waktu_mulai: string;
  waktu_selesai?: string | null;
  lokasi: string;
  tautan_daring?: string | null;
  agenda_pembahasan: string;
  peserta_internal?: string[];
  peserta_eksternal?: Array<{
    nama_eksternal: string;
    instansi_eksternal?: string;
    jabatan_peserta?: string;
    peran_rapat?: PeranRapat;
  }>;
}

@Injectable({
  providedIn: 'root'
})
export class RapatService {
  private api = inject(ApiService);

  // Signal global badge jumlah rapat aktif (mendatang + berlangsung) untuk Sidebar & Dashboard
  readonly badgeCount = signal<number>(0);
  readonly summarySignal = signal<RapatSummary | null>(null);

  getSummary(): Observable<{ success: boolean; data: RapatSummary }> {
    return this.api.get<{ success: boolean; data: RapatSummary }>('/rapat/summary').pipe(
      tap(res => {
        if (res?.data) {
          this.summarySignal.set(res.data);
          this.badgeCount.set(res.data.badge_count || 0);
        }
      })
    );
  }

  refreshSummary(): void {
    this.getSummary().subscribe({ next: () => {}, error: () => {} });
  }

  resetSummary(): void {
    this.badgeCount.set(0);
    this.summarySignal.set(null);
  }

  getPegawai(): Observable<{ success: boolean; data: PegawaiRapatOption[] }> {
    return this.api.get<{ success: boolean; data: PegawaiRapatOption[] }>('/rapat/pegawai');
  }

  getList(filters?: {
    status?: string;
    kategori?: string;
    sifat?: string;
    bulan?: number;
    tahun?: number;
    disposisi_id?: string;
    surat_undangan_id?: string;
    search?: string;
  }): Observable<{ success: boolean; data: AgendaRapatItem[]; meta: { summary: RapatSummary } }> {
    let params = new HttpParams();
    if (filters?.status) params = params.set('status', filters.status);
    if (filters?.kategori) params = params.set('kategori', filters.kategori);
    if (filters?.sifat) params = params.set('sifat', filters.sifat);
    if (filters?.bulan) params = params.set('bulan', String(filters.bulan));
    if (filters?.tahun) params = params.set('tahun', String(filters.tahun));
    if (filters?.disposisi_id) params = params.set('disposisi_id', filters.disposisi_id);
    if (filters?.surat_undangan_id) params = params.set('surat_undangan_id', filters.surat_undangan_id);
    if (filters?.search) params = params.set('search', filters.search);

    return this.api.get<{ success: boolean; data: AgendaRapatItem[]; meta: { summary: RapatSummary } }>('/rapat', params).pipe(
      tap(res => {
        if (res?.meta?.summary) {
          this.summarySignal.set(res.meta.summary);
          this.badgeCount.set(res.meta.summary.badge_count || 0);
        }
      })
    );
  }

  getDetail(id: string): Observable<{ success: boolean; data: AgendaRapatItem }> {
    return this.api.get<{ success: boolean; data: AgendaRapatItem }>(`/rapat/${id}`);
  }

  createRapat(payload: CreateRapatPayload): Observable<{ success: boolean; message: string; data: AgendaRapatItem; meta?: any }> {
    return this.api.post<{ success: boolean; message: string; data: AgendaRapatItem; meta?: any }>('/rapat', payload).pipe(
      tap(() => this.refreshSummary())
    );
  }

  updateRapat(id: string, payload: Partial<CreateRapatPayload>): Observable<{ success: boolean; message: string; data: AgendaRapatItem }> {
    return this.api.put<{ success: boolean; message: string; data: AgendaRapatItem }>(`/rapat/${id}`, payload).pipe(
      tap(() => this.refreshSummary())
    );
  }

  updateStatus(id: string, status: StatusRapat, catatan_pembatalan?: string | null): Observable<{ success: boolean; message: string; data: AgendaRapatItem }> {
    return this.api.patch<{ success: boolean; message: string; data: AgendaRapatItem }>(`/rapat/${id}/status`, {
      status,
      catatan_pembatalan: catatan_pembatalan || null
    }).pipe(
      tap(() => this.refreshSummary())
    );
  }

  addPeserta(id: string, payload: {
    user_id?: string | null;
    nama_eksternal?: string | null;
    instansi_eksternal?: string | null;
    jabatan_peserta?: string | null;
    peran_rapat?: PeranRapat;
  }): Observable<{ success: boolean; message: string; data: AgendaRapatItem }> {
    return this.api.post<{ success: boolean; message: string; data: AgendaRapatItem }>(`/rapat/${id}/peserta`, payload);
  }

  removePeserta(id: string, pesertaId: string): Observable<{ success: boolean; message: string; data: AgendaRapatItem }> {
    return this.api.delete<{ success: boolean; message: string; data: AgendaRapatItem }>(`/rapat/${id}/peserta/${pesertaId}`);
  }

  updatePresensi(id: string, payload: {
    peserta_id?: string | null;
    status_kehadiran: StatusKehadiranRapat;
    catatan_kehadiran?: string | null;
  }): Observable<{ success: boolean; message: string; data: AgendaRapatItem }> {
    return this.api.patch<{ success: boolean; message: string; data: AgendaRapatItem }>(`/rapat/${id}/presensi`, payload);
  }

  saveNotulensi(id: string, payload: {
    ringkasan_pembahasan: string;
    keputusan_rapat: string;
    catatan_tambahan?: string | null;
  }): Observable<{ success: boolean; message: string; data: AgendaRapatItem }> {
    return this.api.put<{ success: boolean; message: string; data: AgendaRapatItem }>(`/rapat/${id}/notulensi`, payload);
  }

  getNotulensiPreviewPdf(id: string): Observable<Blob> {
    return this.api.getBlob(`/rapat/${id}/notulensi/preview-pdf`);
  }

  downloadSignedNotulensi(id: string): Observable<Blob> {
    return this.api.getBlob(`/rapat/${id}/notulensi/download-signed`);
  }

  finalisasiNotulensi(id: string, payload?: {
    ringkasan_pembahasan?: string;
    keputusan_rapat?: string;
    catatan_tambahan?: string | null;
    auto_attach_disposisi?: boolean;
  }): Observable<{ success: boolean; message: string; data: AgendaRapatItem; meta?: any }> {
    return this.api.post<{ success: boolean; message: string; data: AgendaRapatItem; meta?: any }>(`/rapat/${id}/notulensi/finalisasi`, payload || {}).pipe(
      tap(() => this.refreshSummary())
    );
  }

  addActionItem(id: string, payload: {
    pic_user_id: string;
    uraian_tugas: string;
    batas_waktu?: string | null;
    catatan_hasil?: string | null;
  }): Observable<{ success: boolean; message: string; data: AgendaRapatItem }> {
    return this.api.post<{ success: boolean; message: string; data: AgendaRapatItem }>(`/rapat/${id}/action-items`, payload).pipe(
      tap(() => this.refreshSummary())
    );
  }

  updateActionItem(id: string, itemId: string, payload: {
    status?: StatusActionItem;
    catatan_hasil?: string | null;
    uraian_tugas?: string;
    batas_waktu?: string | null;
  }): Observable<{ success: boolean; message: string; data: AgendaRapatItem }> {
    return this.api.patch<{ success: boolean; message: string; data: AgendaRapatItem }>(`/rapat/${id}/action-items/${itemId}`, payload).pipe(
      tap(() => this.refreshSummary())
    );
  }

  deleteActionItem(id: string, itemId: string): Observable<{ success: boolean; message: string; data: AgendaRapatItem }> {
    return this.api.delete<{ success: boolean; message: string; data: AgendaRapatItem }>(`/rapat/${id}/action-items/${itemId}`).pipe(
      tap(() => this.refreshSummary())
    );
  }
}
