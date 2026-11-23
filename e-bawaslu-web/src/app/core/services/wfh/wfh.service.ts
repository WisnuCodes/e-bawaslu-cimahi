import { Injectable, inject } from '@angular/core';
import { ApiService } from '../api.service';
import { Observable } from 'rxjs';

@Injectable({
  providedIn: 'root'
})
export class WfhService {
  private api = inject(ApiService);

  // Mengirim data absensi masuk (check-in) beserta foto selfie dan koordinat GPS
  checkIn(data: any): Observable<any> {
    return this.api.post<any>('/wfh/presensi/check-in', data);
  }

  // Mengambil status jadwal kehadiran dan informasi hari libur hari ini
  getStatusHariIni(): Observable<any> {
    return this.api.get<any>('/wfh/presensi/status-hari-ini');
  }

  // Mengajukan permohonan izin atau sakit disertai unggahan berkas lampiran
  submitIzin(data: FormData): Observable<any> {
    return this.api.post<any>('/wfh/izin', data);
  }

  // Mengirim data absensi pulang (check-out)
  checkOut(data: any): Observable<any> {
    return this.api.post<any>('/wfh/checkout', data);
  }

  // Mengambil data riwayat presensi pegawai dengan filter tanggal opsional
  getPresensi(startDate?: string, endDate?: string): Observable<any> {
    let params = new URLSearchParams();
    if (startDate) params.append('start_date', startDate);
    if (endDate) params.append('end_date', endDate);
    
    const queryString = params.toString();
    return this.api.get<any>(`/wfh/presensi${queryString ? '?' + queryString : ''}`);
  }

  // Memperbarui status presensi (khusus wewenang Admin)
  updatePresensi(id: string, data: any): Observable<any> {
    return this.api.put<any>(`/wfh/presensi/${id}`, data);
  }

  // Menghapus data presensi tertentu
  deletePresensi(id: string): Observable<any> {
    return this.api.delete<any>(`/wfh/presensi/${id}`);
  }

  // Mengambil daftar laporan kerja harian (worklog) pegawai
  getWorklogs(startDate?: string, endDate?: string): Observable<any> {
    let params = new URLSearchParams();
    if (startDate) params.append('start_date', startDate);
    if (endDate) params.append('end_date', endDate);
    
    const queryString = params.toString();
    return this.api.get<any>(`/wfh/worklogs${queryString ? '?' + queryString : ''}`);
  }

  // Mengirim pengajuan laporan kerja harian (worklog) baru
  submitWorklog(data: FormData | any): Observable<any> {
    return this.api.post<any>('/wfh/worklogs', data);
  }

  // Memperbarui data laporan kerja harian (worklog)
  updateWorklog(id: string, data: FormData | any): Observable<any> {
    return this.api.post<any>(`/wfh/worklogs/${id}`, data);
  }

  // Menghapus laporan kerja harian (worklog)
  deleteWorklog(id: string): Observable<any> {
    return this.api.delete<any>(`/wfh/worklogs/${id}`);
  }

  // Menyetujui atau meminta revisi laporan kerja harian oleh atasan/Kepala Divisi
  approveWorklog(id: string, status: 'Approved' | 'Revised', notes?: string): Observable<any> {
    return this.api.post<any>(`/wfh/worklogs/${id}/approve`, { status, catatan_revisi: notes });
  }
}
