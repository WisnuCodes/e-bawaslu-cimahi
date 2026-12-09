import { Injectable, inject, signal } from '@angular/core';
import { HttpParams } from '@angular/common/http';
import { Observable, tap } from 'rxjs';
import { ApiService } from '../api.service';

export type SifatDisposisi = 'BIASA' | 'PENTING' | 'SEGERA' | 'SANGAT_SEGERA' | 'RAHASIA';
export type StatusDisposisi = 'PENDING' | 'READ' | 'IN_PROGRESS' | 'COMPLETED' | 'CANCELLED';
export type DeadlineStatus = 'NONE' | 'ON_TRACK' | 'DUE_SOON' | 'OVERDUE';

export interface DisposisiUserSummary {
  user_id: string;
  username?: string;
  name: string;
  role: string;
  divisi?: string | null;
}

export interface PenerimaDisposisi {
  user_id: string;
  username: string;
  name: string;
  email: string;
  role: string;
  divisi_id?: string | null;
  nama_divisi: string;
  has_whatsapp: boolean;
  same_divisi?: boolean;
}

export interface RiwayatDisposisiItem {
  id: string;
  disposisi_id?: string;
  parent_id?: string | null;
  sifat?: SifatDisposisi;
  pengirim_nama?: string;
  penerima_nama?: string;
  status_lama: StatusDisposisi | null;
  status_baru: StatusDisposisi;
  keterangan: string;
  created_at: string;
  actor: DisposisiUserSummary | null;
}

export interface DisposisiSuratBalasanItem {
  draft_id: string;
  jenis_naskah: string;
  jenis_naskah_label: string;
  perihal: string;
  status: string;
  versi_revisi: number;
  nomor_surat_resmi: string | null;
  arsip_id: string | null;
  qr_verification_token: string | null;
  published_at: string | null;
  created_at: string | null;
}

export interface DisposisiAgendaRapatItem {
  rapat_id: string;
  judul_rapat: string;
  tanggal_rapat: string | null;
  waktu_mulai: string;
  status: string;
  notulensi_status: string | null;
  qr_verification_token: string | null;
}

export interface DisposisiItem {
  id: string;
  arsip_id: string;
  parent_id: string | null;
  pengirim_id: string;
  penerima_id: string;
  instruksi: string;
  catatan_pimpinan: string | null;
  sifat: SifatDisposisi;
  status: StatusDisposisi;
  batas_waktu: string | null;
  is_overdue: boolean;
  is_due_soon?: boolean;
  deadline_status?: DeadlineStatus;
  reminder_h1_sent_at?: string | null;
  reminder_overdue_sent_at?: string | null;
  laporan_tindak_lanjut: string | null;
  file_bukti_url: string | null;
  has_bukti: boolean;
  read_at: string | null;
  completed_at: string | null;
  cancelled_at: string | null;
  alasan_batal: string | null;
  created_at: string;
  updated_at?: string;
  children_count?: number;
  arsip?: {
    id: string;
    no_surat: string;
    tgl_surat: string;
    perihal: string;
    kategori: string;
    klasifikasi: string;
    pengirim?: string | null;
    divisi?: string | null;
    file_path?: string;
  } | null;
  pengirim?: DisposisiUserSummary | null;
  penerima?: DisposisiUserSummary | null;
  parent?: {
    id: string;
    instruksi: string;
    sifat: SifatDisposisi;
    pengirim_nama?: string | null;
  } | null;
  riwayat?: RiwayatDisposisiItem[];
  surat_balasan?: DisposisiSuratBalasanItem[];
  agenda_rapat?: DisposisiAgendaRapatItem[];
}

export interface DisposisiInboxSummary {
  total_inbox: number;
  unread_count: number;
  read_count?: number;
  in_progress_count: number;
  completed_count: number;
  due_soon_count?: number;
  overdue_count: number;
  total_sent: number;
}

export interface DisposisiMonitoringSummary {
  total_all: number;
  pending_count: number;
  read_count: number;
  in_progress_count: number;
  completed_count: number;
  cancelled_count: number;
  due_soon_count: number;
  overdue_count: number;
}

export interface DisposisiInboxResponse {
  success: boolean;
  data: DisposisiItem[];
  meta: {
    tab: string;
    unread_count: number;
    summary: DisposisiInboxSummary;
    monitoring_summary?: DisposisiMonitoringSummary | null;
  };
}

export interface DisposisiTimelineResponse {
  success: boolean;
  data: {
    dokumen: {
      id: string;
      no_surat: string;
      tgl_surat: string;
      perihal: string;
      kategori: string;
      klasifikasi: string;
      pengirim?: string | null;
      divisi?: string | null;
      divisi_tujuan?: string | null;
      created_at?: string | null;
    };
    disposisi: DisposisiItem[];
    timeline: RiwayatDisposisiItem[];
    hidden_rahasia_count: number;
  };
}

export interface CreateDisposisiPayload {
  arsip_id: string;
  parent_id?: string | null;
  penerima_id: string;
  instruksi: string;
  catatan_pimpinan?: string | null;
  sifat: SifatDisposisi;
  batas_waktu?: string | null;
}

@Injectable({
  providedIn: 'root'
})
export class DisposisiService {
  private api = inject(ApiService);

  // Signal global jumlah disposisi masuk yang belum dibaca (ditampilkan di badge sidebar)
  readonly unreadCount = signal<number>(0);

  // Mengambil daftar calon penerima disposisi yang aktif
  getPenerima(): Observable<{ success: boolean; data: PenerimaDisposisi[] }> {
    return this.api.get<{ success: boolean; data: PenerimaDisposisi[] }>('/disposisi/penerima');
  }

  // Mengambil daftar disposisi (tab: inbox | sent | monitoring) beserta filter status/sifat/tenggat/pencarian
  getInbox(options?: {
    tab?: 'inbox' | 'sent' | 'monitoring';
    status?: string;
    sifat?: string;
    deadline?: '' | 'due_soon' | 'overdue';
    search?: string;
  }): Observable<DisposisiInboxResponse> {
    let params = new HttpParams();
    if (options?.tab) params = params.set('tab', options.tab);
    if (options?.status) params = params.set('status', options.status);
    if (options?.sifat) params = params.set('sifat', options.sifat);
    if (options?.deadline) params = params.set('deadline', options.deadline);
    if (options?.search) params = params.set('search', options.search);

    return this.api.get<DisposisiInboxResponse>('/disposisi/inbox', params).pipe(
      tap(res => {
        if (typeof res?.meta?.unread_count === 'number') {
          this.unreadCount.set(res.meta.unread_count);
        }
      })
    );
  }

  // Mereset badge unread (dipanggil saat logout agar tidak tersisa untuk sesi akun berikutnya)
  resetUnreadCount(): void {
    this.unreadCount.set(0);
  }

  // Menyegarkan angka badge belum dibaca di sidebar secara ringan
  refreshUnreadCount(): void {
    this.api.get<DisposisiInboxResponse>('/disposisi/inbox', new HttpParams().set('tab', 'inbox')).subscribe({
      next: res => {
        if (typeof res?.meta?.unread_count === 'number') {
          this.unreadCount.set(res.meta.unread_count);
        }
      },
      error: () => {}
    });
  }

  // Mengambil detail disposisi (otomatis menandai READ saat pertama kali dibuka oleh penerima)
  getDetail(id: string): Observable<{ success: boolean; data: DisposisiItem }> {
    return this.api.get<{ success: boolean; data: DisposisiItem }>(`/disposisi/${id}`).pipe(
      tap(() => this.refreshUnreadCount())
    );
  }

  // Mengambil rantai disposisi dan lini masa kronologis untuk satu dokumen Surat Masuk
  getByDokumen(dokumenId: string): Observable<DisposisiTimelineResponse> {
    return this.api.get<DisposisiTimelineResponse>(`/disposisi/dokumen/${dokumenId}`);
  }

  // Membuat disposisi baru atau meneruskan sub-disposisi berjenjang
  createDisposisi(payload: CreateDisposisiPayload): Observable<{ success: boolean; message: string; data: DisposisiItem; meta?: any }> {
    return this.api.post<{ success: boolean; message: string; data: DisposisiItem; meta?: any }>('/disposisi', payload).pipe(
      tap(() => this.refreshUnreadCount())
    );
  }

  // Meneruskan sub-disposisi dari sebuah disposisi induk
  forwardDisposisi(parentId: string, payload: Omit<CreateDisposisiPayload, 'arsip_id' | 'parent_id'>): Observable<{ success: boolean; message: string; data: DisposisiItem; meta?: any }> {
    return this.api.post<{ success: boolean; message: string; data: DisposisiItem; meta?: any }>(`/disposisi/${parentId}/teruskan`, payload).pipe(
      tap(() => this.refreshUnreadCount())
    );
  }

  // Menandai disposisi sebagai sudah dibaca secara eksplisit
  markRead(id: string): Observable<{ success: boolean; message: string; data: DisposisiItem }> {
    return this.api.patch<{ success: boolean; message: string; data: DisposisiItem }>(`/disposisi/${id}/read`, {}).pipe(
      tap(() => this.refreshUnreadCount())
    );
  }

  // Memperbarui status menjadi IN_PROGRESS atau COMPLETED (dengan upload bukti via FormData)
  updateStatus(id: string, formData: FormData): Observable<{ success: boolean; message: string; data: DisposisiItem }> {
    return this.api.post<{ success: boolean; message: string; data: DisposisiItem }>(`/disposisi/${id}/status`, formData).pipe(
      tap(() => this.refreshUnreadCount())
    );
  }

  // Membatalkan instruksi disposisi beserta alasan wajib
  cancelDisposisi(id: string, alasan: string): Observable<{ success: boolean; message: string; data: DisposisiItem }> {
    return this.api.patch<{ success: boolean; message: string; data: DisposisiItem }>(`/disposisi/${id}/cancel`, { alasan }).pipe(
      tap(() => this.refreshUnreadCount())
    );
  }

  // Mengunduh berkas bukti tindak lanjut disposisi
  downloadBukti(id: string): Observable<Blob> {
    return this.api.getBlob(`/disposisi/${id}/bukti`);
  }

  // Mengunduh PDF Lembar Disposisi resmi berdasarkan ID disposisi
  downloadLembarPdf(id: string): Observable<Blob> {
    return this.api.getBlob(`/disposisi/${id}/lembar-pdf`);
  }

  // Mengunduh PDF Lembar Disposisi resmi berdasarkan ID dokumen Surat Masuk
  downloadLembarPdfByDokumen(dokumenId: string): Observable<Blob> {
    return this.api.getBlob(`/disposisi/dokumen/${dokumenId}/lembar-pdf`);
  }
}
