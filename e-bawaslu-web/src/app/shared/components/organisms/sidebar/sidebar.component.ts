import { Component, inject, ChangeDetectionStrategy, OnInit } from '@angular/core';
import { CommonModule } from '@angular/common';
import { RouterModule, Router } from '@angular/router';
import { AuthService } from '../../../../core/services/auth.service';
import { DisposisiService } from '../../../../core/services/disposisi/disposisi.service';
import { SuratKeluarService } from '../../../../core/services/surat-keluar/surat-keluar.service';
import { RapatService } from '../../../../core/services/rapat/rapat.service';

import { MatIconModule } from '@angular/material/icon';
import { MatListModule } from '@angular/material/list';
import { MatRippleModule } from '@angular/material/core';
import { MatDividerModule } from '@angular/material/divider';
import { MatExpansionModule } from '@angular/material/expansion';
import { MatButtonModule } from '@angular/material/button';

@Component({
  selector: 'app-sidebar',
  standalone: true,
  imports: [CommonModule, RouterModule, MatIconModule, MatListModule, MatRippleModule, MatDividerModule, MatExpansionModule, MatButtonModule],
  templateUrl: './sidebar.component.html',
  styleUrl: './sidebar.component.css',
  changeDetection: ChangeDetectionStrategy.OnPush
})
export class SidebarComponent implements OnInit {
  public authService = inject(AuthService);
  public disposisiService = inject(DisposisiService);
  public suratKeluarService = inject(SuratKeluarService);
  public rapatService = inject(RapatService);
  private router = inject(Router);

  ngOnInit(): void {
    // Ambil jumlah badge disposisi masuk yang belum dibaca saat sidebar dimuat
    if (this.authService.canAccessDisposisi) {
      setTimeout(() => this.disposisiService.refreshUnreadCount(), 300);
    }
    // Ambil jumlah badge antrean paraf / revisi E-Surat Keluar saat sidebar dimuat
    if (this.authService.canAccessSuratKeluar) {
      setTimeout(() => this.suratKeluarService.refreshSummary(), 350);
    }
    // Ambil jumlah badge rapat aktif (mendatang & berlangsung) saat sidebar dimuat
    if (this.authService.canAccessRapat) {
      setTimeout(() => this.rapatService.refreshSummary(), 400);
    }
  }

  private _isCollapsed = false;
  isPemiluOpen = true;
  isPilkadaOpen = true;

  /** Di mobile (≤768px), sidebar selalu expanded karena menggunakan mat-sidenav overlay. */
  get isCollapsed(): boolean {
    if (typeof window !== 'undefined' && window.innerWidth <= 768) {
      return false;
    }
    return this._isCollapsed;
  }

  toggleSidebar() {
    this._isCollapsed = !this._isCollapsed;
  }

  togglePemilu() {
    if (!this.isCollapsed) {
      this.isPemiluOpen = !this.isPemiluOpen;
    }
  }

  togglePilkada() {
    if (!this.isCollapsed) {
      this.isPilkadaOpen = !this.isPilkadaOpen;
    }
  }

  get userRole(): string {
    const user = this.authService.currentUser();
    return user?.role || 'Aparatur Bawaslu';
  }

  get isPTPS(): boolean {
    return this.userRole === 'PTPS' || this.userRole === 'Pengawas TPS';
  }

  get isPimpinan(): boolean {
    return this.authService.isPimpinan;
  }

  get isSuperAdmin(): boolean {
    return this.authService.isSuperAdmin;
  }

  onLogout() {
    // Reset badge unread disposisi, antrean paraf, & rapat agar tidak terbawa pada sesi pengguna berikutnya
    this.disposisiService.resetUnreadCount();
    this.suratKeluarService.resetSummary();
    this.rapatService.resetSummary();
    this.authService.logout().subscribe({
      next: () => this.router.navigate(['/auth/login']),
      error: () => {
        this.authService.clearAuth();
        this.router.navigate(['/auth/login']);
      }
    });
  }
}
