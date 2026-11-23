import { Component, Input, Output, EventEmitter, ViewChild, AfterViewInit } from '@angular/core';
import { environment } from '../../../../../../../environments/environment';
import { CommonModule } from '@angular/common';
import { FormsModule } from '@angular/forms';
import { MatCardModule } from '@angular/material/card';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatInputModule } from '@angular/material/input';
import { MatTableModule, MatTableDataSource } from '@angular/material/table';
import { MatIconModule } from '@angular/material/icon';
import { MatButtonModule } from '@angular/material/button';
import { MatTooltipModule } from '@angular/material/tooltip';
import { MatSelectModule } from '@angular/material/select';
import { MatPaginatorModule, MatPaginator } from '@angular/material/paginator';
import { MatDatepickerModule } from '@angular/material/datepicker';
import { MatNativeDateModule } from '@angular/material/core';

/**
 * Komponen Tabel Riwayat Presensi Pegawai
 * Menampilkan log kehadiran (check-in/check-out), bukti foto selfie, koordinat lokasi,
 * serta fasilitas filter tanggal, pencarian, dan ekspor CSV.
 */
@Component({
  selector: 'app-wfh-presensi-table',
  standalone: true,
  imports: [
    CommonModule,
    FormsModule,
    MatCardModule,
    MatFormFieldModule,
    MatInputModule,
    MatTableModule,
    MatIconModule,
    MatButtonModule,
    MatTooltipModule,
    MatSelectModule,
    MatPaginatorModule,
    MatDatepickerModule,
    MatNativeDateModule
  ],
  templateUrl: './wfh-presensi-table.component.html',
  styleUrls: ['../../wfh-table.shared.css', './wfh-presensi-table.component.css']
})
export class WfhPresensiTableComponent implements AfterViewInit {
  @Input() set data(value: any[]) {
    this.dataSource.data = value;
  }
  @Input() displayedColumns: string[] = [];
  @Input() isAdmin = false;
  @Input() canViewOthers = false;
  
  @Input() startDate: Date | null = null;
  @Input() endDate: Date | null = null;
  
  @Input() editingPresensiId: string | null = null;
  @Input() editPresensiStatusCI = '';
  @Input() editPresensiStatusCO = '';

  @Output() filterDate = new EventEmitter<{startDate: Date | null, endDate: Date | null}>();
  @Output() exportToCSV = new EventEmitter<void>();
  @Output() editPresensi = new EventEmitter<any>();
  @Output() deletePresensi = new EventEmitter<string>();
  @Output() savePresensiEvent = new EventEmitter<{id: string, statusCI: string, statusCO: string}>();
  @Output() cancelEditEvent = new EventEmitter<void>();

  @ViewChild('presensiPaginator') paginator!: MatPaginator;

  dataSource = new MatTableDataSource<any>([]);

  // Menginisialisasi paginator setelah view selesai dimuat
  ngAfterViewInit() {
    this.dataSource.paginator = this.paginator;
  }

  // Memfilter data tabel presensi berdasarkan kata kunci pencarian
  applyFilter(event: Event) {
    const filterValue = (event.target as HTMLInputElement).value;
    this.dataSource.filter = filterValue.trim().toLowerCase();
    if (this.dataSource.paginator) {
      this.dataSource.paginator.firstPage();
    }
  }

  // Mengirim event filter rentang tanggal ke komponen induk
  onFilterDate() {
    this.filterDate.emit({ startDate: this.startDate, endDate: this.endDate });
  }

  // Mengosongkan filter tanggal dan memuat ulang seluruh riwayat
  clearDateFilter() {
    this.startDate = null;
    this.endDate = null;
    this.onFilterDate();
  }

  // Memicu proses ekspor data tabel presensi ke berkas CSV
  onExport() {
    this.exportToCSV.emit();
  }

  // Masuk ke mode ubah status presensi
  onEdit(row: any) {
    this.editPresensi.emit(row);
  }

  // Memicu penghapusan catatan presensi
  onDelete(id: string) {
    this.deletePresensi.emit(id);
  }

  // Menyimpan perubahan status check-in / check-out presensi
  onSave(id: string) {
    this.savePresensiEvent.emit({
      id,
      statusCI: this.editPresensiStatusCI,
      statusCO: this.editPresensiStatusCO
    });
  }

  // Membatalkan mode pengubahan status presensi
  onCancel() {
    this.cancelEditEvent.emit();
  }

  // Memeriksa apakah status absensi merupakan kategori izin, sakit, atau cuti
  isAbsence(row: any): boolean {
    return ['Sakit', 'Izin', 'Cuti'].includes(row.status_ci);
  }

  // Menghasilkan URL lengkap berkas lampiran atau foto dari penyimpanan storage backend
  getAttachmentUrl(path: string | null): string {
    if (!path) return '';
    if (/^https?:\/\//i.test(path)) return path;
    const baseUrl = environment.apiUrl.replace(/\/api\/?$/, '');
    const relativePath = path.replace(/\\/g, '/').replace(/^\/+/, '').replace(/^storage\//, '');
    return `${baseUrl}/storage/${relativePath}`;
  }

  // Mengonversi string tanggal ke objek Date dengan kompatibilitas browser Safari dan iOS
  safeDate(dateStr: string | null): Date | null {
    if (!dateStr) return null;
    // Ganti spasi dengan huruf 'T' agar kompatibel dengan parser ISO date di browser Safari / iOS
    const safeStr = dateStr.replace(' ', 'T');
    return new Date(safeStr);
  }
}
