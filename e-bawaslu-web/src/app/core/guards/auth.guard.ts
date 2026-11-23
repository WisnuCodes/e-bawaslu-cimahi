import { inject } from '@angular/core';
import { CanActivateFn, Router } from '@angular/router';
import { AuthService } from '../services/auth.service';

// Guard navigasi untuk memproteksi halaman yang membutuhkan login
export const authGuard: CanActivateFn = (route, state) => {
  const authService = inject(AuthService);
  const router = inject(Router);

  // Izinkan akses jika pengguna sudah terautentikasi
  if (authService.isAuthenticated()) {
    return true;
  }

  // Alihkan ke halaman login jika pengguna belum terautentikasi
  return router.parseUrl('/auth/login');
};
