import { Routes } from '@angular/router';
import { authGuard } from './core/guards/auth.guard';

export const routes: Routes = [
  // Portal Publik Verifikasi Keaslian Dokumen QR-Code (Tanpa Login)
  {
    path: 'verify-doc/:token',
    loadComponent: () => import('./features/public/pages/verify-doc/verify-doc.component').then(m => m.VerifyDocComponent)
  },
  {
    path: 'verify/:token',
    redirectTo: 'verify-doc/:token',
    pathMatch: 'full'
  },
  {
    path: 'auth',
    loadComponent: () => import('./shared/components/templates/auth-layout/auth-layout.component').then(m => m.AuthLayoutComponent),
    children: [
      {
        path: 'login',
        loadComponent: () => import('./features/auth/pages/login/login.component').then(m => m.LoginComponent)
      },
      {
        path: 'mfa',
        loadComponent: () => import('./features/auth/pages/mfa/mfa.component').then(m => m.MfaComponent)
      },
      { path: '', redirectTo: 'login', pathMatch: 'full' }
    ]
  },
  {
    path: 'dashboard',
    canActivate: [authGuard],
    loadComponent: () => import('./shared/components/templates/main-layout/main-layout.component').then(m => m.MainLayoutComponent),
    children: [
      {
        path: '',
        loadComponent: () => import('./features/dashboard/pages/dashboard-home/dashboard-home.component').then(m => m.DashboardHomeComponent)
      },
      {
        path: 'struktur-organisasi',
        loadComponent: () => import('./features/dashboard/pages/struktur-organisasi/struktur-organisasi.component').then(m => m.StrukturOrganisasiComponent)
      },
      {
        path: 'wfh',
        loadComponent: () => import('./features/dashboard/pages/wfh-dashboard/wfh-dashboard.component').then(m => m.WfhDashboardComponent)
      },

      {
        path: 'arsip',
        loadComponent: () => import('./features/dashboard/pages/arsip-dashboard/arsip-dashboard.component').then(m => m.ArsipDashboardComponent)
      },
      {
        path: 'disposisi',
        loadComponent: () => import('./features/dashboard/pages/disposisi-dashboard/disposisi-dashboard.component').then(m => m.DisposisiDashboardComponent)
      },
      {
        path: 'surat-keluar',
        loadComponent: () => import('./features/dashboard/pages/surat-keluar-dashboard/surat-keluar-dashboard.component').then(m => m.SuratKeluarDashboardComponent)
      },
      {
        path: 'rapat',
        loadComponent: () => import('./features/dashboard/pages/rapat-dashboard/rapat-dashboard.component').then(m => m.RapatDashboardComponent)
      },
      {
        path: 'c1',
        loadComponent: () => import('./features/dashboard/pages/c1-dashboard/c1-dashboard.component').then(m => m.C1DashboardComponent)
      },
      {
        path: 'lhpp', redirectTo: 'lhp', pathMatch: 'full'
      },
      {
        path: 'lhp',
        loadComponent: () => import('./features/dashboard/pages/lhpp-dashboard/lhpp-dashboard.component').then(m => m.LhppDashboardComponent)
      },
      {
        path: 'saksi',
        loadComponent: () => import('./features/dashboard/pages/saksi-dashboard/saksi-dashboard.component').then(m => m.SaksiDashboardComponent)
      },
      {
        path: 'reports',
        loadComponent: () => import('./features/dashboard/pages/report-dashboard/report-dashboard.component').then(m => m.ReportDashboardComponent)
      },
      {
        path: 'audit-logs',
        loadComponent: () => import('./features/dashboard/pages/audit-dashboard/audit-dashboard.component').then(m => m.AuditDashboardComponent)
      },
      {
        path: 'users',
        loadComponent: () => import('./features/dashboard/pages/user-management/user-management.component').then(m => m.UserManagementComponent)
      }
    ]
  },
  { path: '', redirectTo: 'dashboard', pathMatch: 'full' }
];
