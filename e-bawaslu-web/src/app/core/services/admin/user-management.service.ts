import { Injectable, inject } from '@angular/core';
import { Observable } from 'rxjs';
import { ApiService } from '../api.service';

export interface UserManagementUser {
  user_id?: string;
  username?: string;
  name?: string;
  email?: string;
  whatsapp_number?: string;
  role?: string;
  divisi_id?: string | null;
  tps_id?: string | null;
  status_aktif?: boolean;
  created_at?: string;
}

@Injectable({
  providedIn: 'root'
})
export class UserManagementService {
  private api = inject(ApiService);

  // Mengambil daftar seluruh pengguna dari endpoint admin
  getUsers(): Observable<{ success: boolean; data: UserManagementUser[] }> {
    return this.api.get<{ success: boolean; data: UserManagementUser[] }>('/admin/users');
  }

  // Mengambil data detail satu pengguna berdasarkan ID
  getUserById(id: string): Observable<{ success: boolean; data: UserManagementUser }> {
    return this.api.get<{ success: boolean; data: UserManagementUser }>(`/admin/users/${id}`);
  }

  // Menambahkan akun pengguna baru
  createUser(payload: any): Observable<any> {
    return this.api.post<any>('/admin/users', payload);
  }

  // Memperbarui informasi atau peran pengguna
  updateUser(id: string, payload: any): Observable<any> {
    return this.api.put<any>(`/admin/users/${id}`, payload);
  }

  // Menghapus akun pengguna dari sistem
  deleteUser(id: string): Observable<any> {
    return this.api.delete<any>(`/admin/users/${id}`);
  }
}
