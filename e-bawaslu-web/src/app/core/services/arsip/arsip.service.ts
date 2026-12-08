import { Injectable, inject } from '@angular/core';
import { ApiService } from '../api.service';
import { Observable } from 'rxjs';
import { HttpParams } from '@angular/common/http';

export interface ArsipItem {
  id: string;
  divisi_id: string;
  created_by: string;
  no_surat: string;
  tgl_surat: string;
  perihal: string;
  pengirim?: string;
  divisi_tujuan?: string;
  kategori: string;
  catatan_kejadian?: string[];
  kondisi_kotak_surat?: string;
  jenjang_pengawas?: string;
  jenis_pemilihan?: 'Pemilu' | 'Pilkada';
  tahapan_id?: string;
  klasifikasi: string;
  file_path: string;
  version: string;
  is_locked: boolean;
  is_deleted: boolean;
  created_at?: string;
  updated_at?: string;
  // Metadata tambahan modul E-Disposisi & Pengesahan QR-Code SHA-256
  disposisi_count?: number;
  document_hash?: string | null;
  qr_verification_token?: string | null;
  signed_at?: string | null;
  signed_by_id?: string | null;
  signed_file_url?: string | null;
  signed_by?: {
    user_id: string;
    username: string;
    name?: string;
    role: string;
  } | null;
}

export interface VersionHistoryItem {
  history_id: string;
  arsip_id: string;
  version_name: string;
  file_path: string;
  uploaded_by: string;
  catatan_revisi: string;
  created_at: string;
}

@Injectable({
  providedIn: 'root'
})
export class ArsipService {
  private api = inject(ApiService);

  // Mengambil daftar dokumen arsip dengan opsi filter divisi
  getArsip(divisiId?: string): Observable<{ success: boolean; data: ArsipItem[] }> {
    let params = new HttpParams();
    if (divisiId) {
      params = params.set('divisi_id', divisiId);
    }
    return this.api.get<{ success: boolean; data: ArsipItem[] }>('/arsip', params);
  }

  // Mengunggah dokumen arsip baru
  uploadArsip(formData: FormData): Observable<any> {
    return this.api.post<any>('/arsip', formData);
  }

  // Mengunggah berkas revisi versi baru dari arsip
  uploadRevisi(id: string, formData: FormData): Observable<any> {
    return this.api.post<any>(`/arsip/${id}/revisi`, formData);
  }

  // Mengambil riwayat versi (version history) dokumen arsip
  getVersions(id: string): Observable<{ success: boolean; data: { current_version: ArsipItem; history: VersionHistoryItem[] } }> {
    return this.api.get<{ success: boolean; data: { current_version: ArsipItem; history: VersionHistoryItem[] } }>(`/arsip/${id}/versions`);
  }

  // Mengambil stream pratinjau dokumen digital (inline preview)
  previewDocument(id: string): Observable<Blob> {
    return this.api.getBlob(`/arsip/${id}/preview`);
  }

  // Mengunduh dokumen yang telah disematkan watermark dinamis (nama pengakses, IP, timestamp)
  downloadWatermarked(id: string): Observable<Blob> {
    return this.api.getBlob(`/arsip/${id}/download`);
  }

  // Mencari dokumen arsip berdasarkan nomor surat atau perihal
  searchArsip(query: string): Observable<{ success: boolean; message?: string; data: ArsipItem[] }> {
    const params = new HttpParams().set('q', query);
    return this.api.get<{ success: boolean; message?: string; data: ArsipItem[] }>('/arsip/search', params);
  }

  // Menghapus arsip (Soft Delete) disertai alasan penghapusan
  deleteArsip(id: string, reason: string): Observable<any> {
    return this.api.delete<any>(`/arsip/${id}`, { alasan_penghapusan: reason });
  }

  // Mengambil log jejak audit (Audit Trail) dokumen arsip
  getArsipLogs(): Observable<{ success: boolean; data: any[] }> {
    return this.api.get<{ success: boolean; data: any[] }>('/arsip/logs');
  }
}
