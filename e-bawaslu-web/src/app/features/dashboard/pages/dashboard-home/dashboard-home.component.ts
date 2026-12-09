import { Component, inject, OnInit } from '@angular/core';
import { CommonModule } from '@angular/common';
import { RouterModule, Router } from '@angular/router';
import { CardComponent } from '../../../../shared/components/molecules/card/card.component';
import { DateFormatPipe } from '../../../../shared/pipes/date-format.pipe';
import { MatIconModule } from '@angular/material/icon';
import { MatButtonModule } from '@angular/material/button';
import { MatProgressBarModule } from '@angular/material/progress-bar';
import { ArsipService } from '../../../../core/services/arsip/arsip.service';
import { C1Service, C1Item } from '../../../../core/services/c1/c1.service';
import { WfhService } from '../../../../core/services/wfh/wfh.service';
import { AuthService } from '../../../../core/services/auth.service';
import { MasterDataService } from '../../../../core/services/master-data.service';
import {
  DisposisiService,
  DisposisiInboxSummary,
  DisposisiMonitoringSummary
} from '../../../../core/services/disposisi/disposisi.service';
import {
  SuratKeluarService,
  SuratKeluarSummary
} from '../../../../core/services/surat-keluar/surat-keluar.service';
import {
  RapatService,
  RapatSummary
} from '../../../../core/services/rapat/rapat.service';

interface PresensiItem {
  presensi_id?: string;
  user_id?: string;
  nama_pegawai?: string;
  timestamp_checkin?: string;
  timestamp_checkout?: string;
  status_ci?: string;
  status_co?: string;
}

@Component({
  selector: 'app-dashboard-home',
  standalone: true,
  imports: [
    CommonModule, 
    RouterModule, 
    CardComponent, 
    DateFormatPipe, 
    MatIconModule, 
    MatButtonModule,
    MatProgressBarModule
  ],
  templateUrl: './dashboard-home.component.html',
  styleUrl: './dashboard-home.component.css'
})
export class DashboardHomeComponent implements OnInit {
  private arsipService = inject(ArsipService);
  private c1Service = inject(C1Service);
  private wfhService = inject(WfhService);
  public authService = inject(AuthService);
  public disposisiService = inject(DisposisiService);
  public suratKeluarService = inject(SuratKeluarService);
  public rapatService = inject(RapatService);
  private masterDataService = inject(MasterDataService);

  today: Date = new Date();
  
  totalArsip: number = 0;
  totalArsipSignedQr: number = 0;
  totalC1: number = 0;
  c1MismatchCount: number = 0;
  totalTpsTarget: number = 15;
  c1ProgressPercentage: number = 0;
  totalC1Pilkada: number = 0;
  c1PilkadaProgressPercentage: number = 0;
  pendingApprovalWorklog: number = 0;
  presensiTodayStatus: 'Checked In' | 'Checked Out' | 'Belum Presensi' = 'Belum Presensi';

  // Ringkasan E-Disposisi untuk widget Dashboard utama (sinkron dengan peran user)
  disposisiSummary: DisposisiInboxSummary = {
    total_inbox: 0,
    unread_count: 0,
    read_count: 0,
    in_progress_count: 0,
    completed_count: 0,
    due_soon_count: 0,
    overdue_count: 0,
    total_sent: 0
  };
  disposisiMonitoring: DisposisiMonitoringSummary | null = null;

  // Ringkasan antrean paraf & E-Surat Keluar untuk widget Dashboard Utama
  suratKeluarSummary: SuratKeluarSummary = {
    draft_saya: 0,
    perlu_revisi_saya: 0,
    sedang_diproses_saya: 0,
    menunggu_paraf_saya: 0,
    terbit_count: 0,
    total_visible: 0,
    badge_count: 0
  };

  // Ringkasan Agenda Rapat, E-Notulensi QR, & Action Items untuk widget Dashboard Utama (Opsi 4)
  rapatSummary: RapatSummary = {
    mendatang_count: 0,
    berlangsung_count: 0,
    selesai_count: 0,
    butuh_notulensi_count: 0,
    notulensi_terverifikasi_count: 0,
    action_items_aktif_saya: 0,
    total_visible: 0,
    badge_count: 0
  };

  private router = inject(Router);

  ngOnInit(): void {
    const user = this.authService.currentUser();
    if (user?.role === 'PTPS' || user?.role === 'Saksi TPS') {
      this.router.navigate(['/dashboard/wfh']);
      return;
    }
    this.loadStats();
  }

  loadStats(): void {
    // 1. Arsip count & jumlah dokumen ber-QR terverifikasi digital
    this.arsipService.getArsip().subscribe({
      next: (res: any) => {
        const docs = res?.data || [];
        this.totalArsip = docs.length;
        this.totalArsipSignedQr = docs.filter((d: any) => Boolean(d.qr_verification_token)).length;
      },
      error: () => {
        this.totalArsip = 0;
        this.totalArsipSignedQr = 0;
      }
    });

    // 1b. Ringkasan E-Disposisi (sinkronisasi badge unread & statistik tenggat)
    if (this.authService.canAccessDisposisi) {
      this.disposisiService.getInbox({ tab: 'inbox' }).subscribe({
        next: (res) => {
          if (res?.meta?.summary) {
            this.disposisiSummary = res.meta.summary;
          }
          this.disposisiMonitoring = res?.meta?.monitoring_summary || null;
        },
        error: () => {}
      });
    }

    // 1c. Ringkasan E-Surat Keluar & Antrean Paraf Berjenjang
    if (this.authService.canAccessSuratKeluar) {
      this.suratKeluarService.getSummary().subscribe({
        next: (res) => {
          if (res?.data) {
            this.suratKeluarSummary = res.data;
          }
        },
        error: () => {}
      });
    }

    // 1d. Ringkasan Agenda Rapat, E-Notulensi QR, & Action Items Aktif (Opsi 4)
    if (this.authService.canAccessRapat) {
      this.rapatService.getSummary().subscribe({
        next: (res) => {
          if (res?.data) {
            this.rapatSummary = res.data;
          }
        },
        error: () => {}
      });
    }

    // 2. C1 count, mismatches & live progress
    this.c1Service.getC1List().subscribe({
      next: (res: { data: C1Item[] }) => {
        const list: C1Item[] = (res?.data || []);
        const listPemilu = list.filter(c => (c.jenis_pemilihan || 'Pemilu') === 'Pemilu');
        const listPilkada = list.filter(c => c.jenis_pemilihan === 'Pilkada');
        
        this.totalC1 = listPemilu.length;
        this.totalC1Pilkada = listPilkada.length;
        this.c1MismatchCount = listPemilu.filter((c: C1Item) => c.status_c1 === 'Mismatch').length;
        
        // Fetch actual TPS target from Master Data
        this.masterDataService.getTps().subscribe({
          next: (tpsRes: any) => {
            this.totalTpsTarget = (tpsRes?.data || []).length;
            if (this.totalTpsTarget === 0) this.totalTpsTarget = 1; // Prevent division by zero
            this.c1ProgressPercentage = Math.min(100, Math.round((this.totalC1 / this.totalTpsTarget) * 100));
            this.c1PilkadaProgressPercentage = Math.min(100, Math.round((this.totalC1Pilkada / this.totalTpsTarget) * 100));
          },
          error: () => {
            this.totalTpsTarget = 15; // Fallback
            this.c1ProgressPercentage = Math.min(100, Math.round((this.totalC1 / this.totalTpsTarget) * 100));
            this.c1PilkadaProgressPercentage = Math.min(100, Math.round((this.totalC1Pilkada / this.totalTpsTarget) * 100));
          }
        });
      },
      error: () => {
        this.totalC1 = 0;
        this.totalC1Pilkada = 0;
      }
    });

    // 3. Presensi & Worklog pending status
    this.wfhService.getPresensi().subscribe({
      next: (res: any) => {
        const list: PresensiItem[] = res?.data || [];
        const todayStr = new Date().toISOString().split('T')[0];
        const currentUsername = this.authService.currentUser()?.username;

        const myToday = list.find((p: PresensiItem) => 
          Boolean(p.timestamp_checkin && p.timestamp_checkin.startsWith(todayStr) && p.nama_pegawai === currentUsername)
        );

        if (myToday) {
          this.presensiTodayStatus = myToday.timestamp_checkout ? 'Checked Out' : 'Checked In';
        } else {
          this.presensiTodayStatus = 'Belum Presensi';
        }
      },
      error: () => {
        this.presensiTodayStatus = 'Belum Presensi';
      }
    });

    this.wfhService.getWorklogs().subscribe({
      next: (res: any) => {
        const list = res?.data || [];
        this.pendingApprovalWorklog = list.filter((w: any) => w.status_approval === 'Pending').length;
      },
      error: () => {
        this.pendingApprovalWorklog = 0;
      }
    });
  }

  // Menentukan apakah widget E-Disposisi menampilkan ringkasan monitoring instansi (Pimpinan/Super Admin) atau inbox pribadi
  get useMonitoringWidget(): boolean {
    return (this.authService.isSuperAdmin || this.authService.isPimpinan) && this.disposisiMonitoring !== null;
  }

  get disposisiWaitingCount(): number {
    return this.useMonitoringWidget
      ? (this.disposisiMonitoring?.pending_count || 0)
      : (this.disposisiService.unreadCount() || this.disposisiSummary.unread_count || 0);
  }

  get disposisiInProgressCount(): number {
    return this.useMonitoringWidget
      ? (this.disposisiMonitoring?.in_progress_count || 0)
      : (this.disposisiSummary.in_progress_count || 0);
  }

  get disposisiCompletedCount(): number {
    return this.useMonitoringWidget
      ? (this.disposisiMonitoring?.completed_count || 0)
      : (this.disposisiSummary.completed_count || 0);
  }

  get disposisiDueSoonCount(): number {
    return this.useMonitoringWidget
      ? (this.disposisiMonitoring?.due_soon_count || 0)
      : (this.disposisiSummary.due_soon_count || 0);
  }

  get disposisiOverdueCount(): number {
    return this.useMonitoringWidget
      ? (this.disposisiMonitoring?.overdue_count || 0)
      : (this.disposisiSummary.overdue_count || 0);
  }
}
