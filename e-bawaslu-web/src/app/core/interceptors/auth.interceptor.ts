import { HttpInterceptorFn } from '@angular/common/http';
import { inject } from '@angular/core';
import { AuthService } from '../services/auth.service';

// Interceptor HTTP untuk menyematkan token JWT ke setiap permintaan API keluar
export const authInterceptor: HttpInterceptorFn = (req, next) => {
  const authService = inject(AuthService);
  const token = authService.getToken();

  // Aktifkan withCredentials agar HttpOnly cookie dapat dikirim otomatis bersama permintaan
  let authReq = req.clone({
    withCredentials: true
  });

  // Sematkan Authorization Header Bearer token jika token tersimpan di localStorage
  if (token) {
    authReq = authReq.clone({
      setHeaders: {
        Authorization: `Bearer ${token}`
      }
    });
  }

  return next(authReq);
};
