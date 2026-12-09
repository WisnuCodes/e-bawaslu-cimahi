import { Component, OnInit, inject } from '@angular/core';
import { CommonModule } from '@angular/common';
import { FormsModule } from '@angular/forms';
import { ActivatedRoute, RouterModule } from '@angular/router';
import { MatCardModule } from '@angular/material/card';
import { MatButtonModule } from '@angular/material/button';
import { MatIconModule } from '@angular/material/icon';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatInputModule } from '@angular/material/input';
import { MatSelectModule } from '@angular/material/select';
import { MatProgressSpinnerModule } from '@angular/material/progress-spinner';
import { MatTooltipModule } from '@angular/material/tooltip';
import { MatSnackBar } from '@angular/material/snack-bar';
import { AuthService } from '../../../../core/services/auth.service';
import {
  AgendaRapatItem,
  RapatService,
  RapatSummary
} from '../../../../core/services/rapat/rapat.service';
import { RapatFormModalComponent } from './components/rapat-form-modal/rapat-form-modal.component';
import { RapatDetailModalComponent } from './components/rapat-detail-modal/rapat-detail-modal.component';

interface CalendarDayCell {
  dateStr: string;
  dayNumber: number;
  inCurrentMonth: boolean;
  isToday: boolean;
  meetings: AgendaRapatItem[];
}

@Component({
  selector: 'app-rapat-dashboard',
  standalone: true,
  imports: [
    CommonModule,
    FormsModule,
    RouterModule,
    MatCardModule,
    MatButtonModule,
    MatIconModule,
    MatFormFieldModule,
    MatInputModule,
    MatSelectModule,
    MatProgressSpinnerModule,
    MatTooltipModule,
    RapatFormModalComponent,
    RapatDetailModalComponent
  ],
  templateUrl: './rapat-dashboard.component.html',
  styleUrl: './rapat-dashboard.component.css'
})
export class RapatDashboardComponent implements OnInit {
  public authService = inject(AuthService);
  public rapatService = inject(RapatService);
  private route = inject(ActivatedRoute);
  private snackBar = inject(MatSnackBar);

  viewMode: 'list' | 'calendar' = 'list';
  isLoading = false;

  // Filter daftar & kalender
  searchQuery = '';
  filterStatus = '';
  filterKategori = '';

  // Kalender bulanan ringan (tanpa library eksternal)
  calendarYear: number = new Date().getFullYear();
  calendarMonth: number = new Date().getMonth() + 1; // 1..12
  calendarCells: CalendarDayCell[] = [];
  readonly weekdayHeaders = ['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'];
  readonly bulanNames = [
    'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
    'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'
  ];

  items: AgendaRapatItem[] = [];
  summary: RapatSummary = {
    mendatang_count: 0,
    berlangsung_count: 0,
    selesai_count: 0,
    butuh_notulensi_count: 0,
    notulensi_terverifikasi_count: 0,
    action_items_aktif_saya: 0,
    total_visible: 0,
    badge_count: 0
  };

  // State modal buat/edit & detail rapat
  showFormModal = false;
  editingRapat: AgendaRapatItem | null = null;
  showDetailModal = false;
  selectedRapatId: string | null = null;
  detailReloadTrigger = 0;

  ngOnInit(): void {
    const params = this.route.snapshot.queryParamMap;
    const statusParam = params.get('status');
    if (statusParam) this.filterStatus = statusParam.toUpperCase();
    const kategoriParam = params.get('kategori');
    if (kategoriParam) this.filterKategori = kategoriParam.toUpperCase();
    const rapatIdParam = params.get('rapat_id');

    this.loadRapat();

    if (rapatIdParam) {
      this.openDetailById(rapatIdParam);
    }
  }

  get calendarMonthLabel(): string {
    return `${this.bulanNames[this.calendarMonth - 1]} ${this.calendarYear}`;
  }

  switchViewMode(mode: 'list' | 'calendar'): void {
    if (this.viewMode === mode) return;
    this.viewMode = mode;
    this.loadRapat();
  }

  prevMonth(): void {
    if (this.calendarMonth === 1) {
      this.calendarMonth = 12;
      this.calendarYear--;
    } else {
      this.calendarMonth--;
    }
    this.loadRapat();
  }

  nextMonth(): void {
    if (this.calendarMonth === 12) {
      this.calendarMonth = 1;
      this.calendarYear++;
    } else {
      this.calendarMonth++;
    }
    this.loadRapat();
  }

  goTodayMonth(): void {
    const now = new Date();
    this.calendarYear = now.getFullYear();
    this.calendarMonth = now.getMonth() + 1;
    this.loadRapat();
  }

  loadRapat(): void {
    this.isLoading = true;

    const filters: any = {
      status: this.filterStatus || undefined,
      kategori: this.filterKategori || undefined,
      search: this.searchQuery.trim() || undefined
    };

    if (this.viewMode === 'calendar') {
      filters.bulan = this.calendarMonth;
      filters.tahun = this.calendarYear;
    }

    this.rapatService.getList(filters).subscribe({
      next: res => {
        this.items = res.data || [];
        if (res.meta?.summary) {
          this.summary = res.meta.summary;
        }
        if (this.viewMode === 'calendar') {
          this.buildCalendarGrid();
        }
        this.isLoading = false;
      },
      error: err => {
        this.items = [];
        this.isLoading = false;
        this.snackBar.open(err.error?.message || 'Gagal memuat daftar agenda rapat.', 'Tutup', {
          duration: 4000,
          panelClass: ['snack-error']
        });
      }
    });
  }

  resetFilters(): void {
    this.searchQuery = '';
    this.filterStatus = '';
    this.filterKategori = '';
    this.loadRapat();
  }

  private buildCalendarGrid(): void {
    const year = this.calendarYear;
    const monthIdx = this.calendarMonth - 1;
    const firstDay = new Date(year, monthIdx, 1);
    const lastDay = new Date(year, monthIdx + 1, 0);

    // Konversi getDay() (0=Min..6=Sab) ke grid mulai Senin (0=Sen..6=Min)
    const startOffset = (firstDay.getDay() + 6) % 7;
    const totalDays = lastDay.getDate();
    const totalCells = Math.ceil((startOffset + totalDays) / 7) * 7;

    const todayStr = this.formatYmd(new Date());
    const mapByDate = new Map<string, AgendaRapatItem[]>();
    for (const item of this.items) {
      const key = item.tanggal_rapat;
      if (!mapByDate.has(key)) mapByDate.set(key, []);
      mapByDate.get(key)!.push(item);
    }

    const cells: CalendarDayCell[] = [];
    for (let i = 0; i < totalCells; i++) {
      const cellDate = new Date(year, monthIdx, 1 - startOffset + i);
      const dateStr = this.formatYmd(cellDate);
      cells.push({
        dateStr,
        dayNumber: cellDate.getDate(),
        inCurrentMonth: cellDate.getMonth() === monthIdx,
        isToday: dateStr === todayStr,
        meetings: mapByDate.get(dateStr) || []
      });
    }
    this.calendarCells = cells;
  }

  private formatYmd(d: Date): string {
    const yyyy = d.getFullYear();
    const mm = String(d.getMonth() + 1).padStart(2, '0');
    const dd = String(d.getDate()).padStart(2, '0');
    return `${yyyy}-${mm}-${dd}`;
  }

  openCreateModal(): void {
    this.editingRapat = null;
    this.showFormModal = true;
  }

  openEditFromDetail(rapat: AgendaRapatItem): void {
    this.editingRapat = rapat;
    this.showFormModal = true;
  }

  onFormSaved(savedRapat: AgendaRapatItem): void {
    this.showFormModal = false;
    const wasEditing = !!this.editingRapat;
    this.editingRapat = null;
    this.loadRapat();
    if (wasEditing && this.showDetailModal && this.selectedRapatId === savedRapat.rapat_id) {
      this.detailReloadTrigger++;
    } else if (!wasEditing) {
      this.openDetailById(savedRapat.rapat_id);
    }
  }

  openDetail(item: AgendaRapatItem): void {
    this.openDetailById(item.rapat_id);
  }

  openDetailById(rapatId: string): void {
    this.selectedRapatId = rapatId;
    this.showDetailModal = true;
  }

  onDetailChanged(): void {
    this.loadRapat();
  }

  openPublicVerify(token: string | null | undefined, event: Event): void {
    event.stopPropagation();
    if (!token) return;
    window.open(`/verify-doc/${encodeURIComponent(token)}`, '_blank', 'noopener');
  }

  getStatusLabel(status: string): string {
    switch (status) {
      case 'TERJADWAL': return 'Terjadwal';
      case 'BERLANGSUNG': return 'Berlangsung';
      case 'SELESAI': return 'Selesai';
      case 'DIBATALKAN': return 'Dibatalkan';
      default: return status;
    }
  }
}
