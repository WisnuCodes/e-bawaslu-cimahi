import { Injectable, inject } from '@angular/core';
import { ApiService } from '../api.service';
import { Observable } from 'rxjs';
import { HttpParams } from '@angular/common/http';

export interface C1Item {
  id: string;
  tps_id: string;
  approval_divisi_id?: string;
  kecamatan?: string;
  kelurahan?: string;
  jenis_pemilihan?: 'Pemilu' | 'Pilkada';
  sub_jenis_pemilihan?: string;
  uploaded_by: string;
  total_suara_sah: number;
  total_suara_tidak_sah: number;
  total_pemilih: number;
  suara_paslon?: Record<string, number>;
  sha256_hash: string;
  file_url: string;
  status_c1: 'Draft' | 'Approved' | 'Rejected' | 'Revision' | 'Mismatch';
  created_at: string;
}

@Injectable({
  providedIn: 'root'
})
export class C1Service {
  private api = inject(ApiService);

  // Mengambil daftar berkas Formulir C1 dengan filter TPS, Kecamatan, atau Kelurahan
  getC1List(tpsId?: string, kecamatan?: string, kelurahan?: string): Observable<{ data: C1Item[] }> {
    let params = new HttpParams();
    if (tpsId) {
      params = params.set('tps_id', tpsId);
    }
    if (kecamatan) params = params.set('kecamatan', kecamatan);
    if (kelurahan) params = params.set('kelurahan', kelurahan);
    return this.api.get<{ data: C1Item[] }>('/c1', params);
  }

  // Menetapkan divisi yang berwenang melakukan persetujuan (approval) Formulir C1
  assignApproval(id: string, division: string) {
    return this.api.put(`/c1/${id}/approval-divisi`, { approval_divisi_id: division });
  }

  // Mengunduh berkas fisik Formulir C1 terenkripsi
  download(id: string) { 
    return this.api.getBlob(`/c1/${id}/download`); 
  }

  // Mengunggah Formulir C1 baru beserta data perolehan suara
  uploadC1(formData: FormData): Observable<any> {
    return this.api.post<any>('/c1', formData);
  }

  // Mengubah status persetujuan Formulir C1 (Approved, Rejected, Revision)
  approveC1(id: string, status: 'Approved' | 'Rejected' | 'Revision'): Observable<any> {
    return this.api.post<any>(`/c1/${id}/approve`, { status });
  }

  // Memperbarui data angka dan hasil perolehan suara C1
  updateC1(id: string, data: any): Observable<any> {
    return this.api.put<any>(`/c1/${id}`, data);
  }

  // Menghapus data dan berkas Formulir C1
  deleteC1(id: string): Observable<any> {
    return this.api.delete<any>(`/c1/${id}`);
  }

  // Memindai gambar Formulir C1 menggunakan AI Spatial OCR
  scanC1Ocr(formData: FormData): Observable<any> {
    return this.api.post<any>('/c1/scan', formData);
  }
}
