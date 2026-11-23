import { inject } from '@angular/core';
import { CanActivateFn, Router } from '@angular/router';
import { AuthService } from '../services/auth.service';

// Guard navigasi untuk membatasi halaman khusus Super Admin/Administrator
export const adminGuard: CanActivateFn = () => {
  const authService = inject(AuthService);
  const router = inject(Router);

  // Izinkan akses jika pengguna memiliki peran Super Admin
  if (authService.isSuperAdmin) {
    return true;
  }

  // Alihkan ke beranda dashboard jika tidak memiliki wewenang admin
  return router.parseUrl('/dashboard');
};
