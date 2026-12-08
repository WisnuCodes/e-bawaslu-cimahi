import { Injectable, inject } from '@angular/core';
import { HttpClient, HttpParams } from '@angular/common/http';
import { Observable } from 'rxjs';
import { environment } from '../../../environments/environment';

@Injectable({
  providedIn: 'root'
})
export class ApiService {
  private http = inject(HttpClient);
  // URL dasar endpoint backend API dari konfigurasi environment
  private baseUrl = environment.apiUrl;

  // Request HTTP GET standar untuk mengambil data terstruktur (JSON)
  get<T>(path: string, params: HttpParams = new HttpParams()): Observable<T> {
    return this.http.get<T>(`${this.baseUrl}${path}`, { params });
  }

  // Request HTTP GET khusus untuk berkas biner (blob seperti unduhan PDF/gambar)
  getBlob(path: string, params: HttpParams = new HttpParams()): Observable<Blob> {
    return this.http.get(`${this.baseUrl}${path}`, { params, responseType: 'blob' });
  }

  // Request HTTP POST untuk mengirimkan data baru
  post<T>(path: string, body: any = {}): Observable<T> {
    return this.http.post<T>(`${this.baseUrl}${path}`, body);
  }

  // Request HTTP PUT untuk memperbarui data
  put<T>(path: string, body: any = {}): Observable<T> {
    return this.http.put<T>(`${this.baseUrl}${path}`, body);
  }

  // Request HTTP PATCH untuk memperbarui sebagian data (misal status disposisi)
  patch<T>(path: string, body: any = {}): Observable<T> {
    return this.http.patch<T>(`${this.baseUrl}${path}`, body);
  }

  // Request HTTP DELETE untuk menghapus data
  delete<T>(path: string, body?: any): Observable<T> {
    return this.http.request<T>('delete', `${this.baseUrl}${path}`, { body });
  }
}
