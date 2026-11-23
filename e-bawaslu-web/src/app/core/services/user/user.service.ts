import { Injectable, inject } from '@angular/core';
import { ApiService } from '../api.service';
import { Observable } from 'rxjs';

export interface User {
  user_id: string;
  username: string;
  email: string;
  whatsapp_number?: string;
  role: string;
  koordinat_acuan?: string;
  divisi_id?: string;
  nama_divisi?: string;
  tps_id?: string;
  status_aktif: boolean;
  created_at?: string;
  updated_at?: string;
}

@Injectable({
  providedIn: 'root'
})
export class UserService {
  private api = inject(ApiService);

  // Mengambil daftar seluruh data pengguna
  getUsers(): Observable<{ success: boolean; data: User[] }> {
    return this.api.get<{ success: boolean; data: User[] }>('/users');
  }

  // Mengambil data detail satu pengguna berdasarkan ID
  getUser(id: string): Observable<{ success: boolean; data: User }> {
    return this.api.get<{ success: boolean; data: User }>(`/users/${id}`);
  }

  // Menambahkan akun pengguna baru
  createUser(data: Partial<User> & { password?: string }): Observable<any> {
    return this.api.post('/users', data);
  }

  // Memperbarui data pengguna yang sudah ada
  updateUser(id: string, data: Partial<User> & { password?: string }): Observable<any> {
    return this.api.put(`/users/${id}`, data);
  }

  // Menghapus akun pengguna dari sistem
  deleteUser(id: string): Observable<any> {
    return this.api.delete(`/users/${id}`);
  }
}
