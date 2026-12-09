import { Component, EventEmitter, Input, OnChanges, Output, SimpleChanges, inject } from '@angular/core';
import { CommonModule } from '@angular/common';
import { FormsModule } from '@angular/forms';
import { MatButtonModule } from '@angular/material/button';
import { MatIconModule } from '@angular/material/icon';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatInputModule } from '@angular/material/input';
import { MatSelectModule } from '@angular/material/select';
import { MatProgressSpinnerModule } from '@angular/material/progress-spinner';
import { MatSnackBar } from '@angular/material/snack-bar';
import { AuthService } from '../../../../../../core/services/auth.service';
import {
  AgendaRapatItem,
  CreateRapatPayload,
  KategoriRapat,
  PegawaiRapatOption,
  PeranRapat,
  RapatPrefillContext,
  RapatService,
  SifatRapat
} from '../../../../../../core/services/rapat/rapat.service';

interface ExternalDraftRow {
  nama_eksternal: string;
  instansi_eksternal: string;
  jabatan_peserta: string;
  peran_rapat: PeranRapat;
}

@Component({
  selector: 'app-rapat-form-modal',
  standalone: true,
  imports: [
    CommonModule,
    FormsModule,
    MatButtonModule,
    MatIconModule,
    MatFormFieldModule,
    MatInputModule,
    MatSelectModule,
    MatProgressSpinnerModule
  ],
  templateUrl: './rapat-form-modal.component.html',
  styleUrl: './rapat-form-modal.component.css'
})
export class RapatFormModalComponent implements OnChanges {
  private rapatService = inject(RapatService);
  public authService = inject(AuthService);
  private snackBar = inject(MatSnackBar);

  @Input() isOpen = false;
  @Input() editRapat: AgendaRapatItem | null = null;
  @Input() prefillContext: RapatPrefillContext | null = null;

  @Output() closed = new EventEmitter<void>();
  @Output() saved = new EventEmitter<AgendaRapatItem>();

  pegawaiOptions: PegawaiRapatOption[] = [];
  isLoadingPegawai = false;
  isSubmitting = false;

  // Field form agenda rapat
  judul_rapat = '';
  nomor_undangan = '';
  kategori_rapat: KategoriRapat = 'KOORDINASI_INTERNAL';
  sifat: SifatRapat = 'BIASA';
  tanggal_rapat = '';
  waktu_mulai = '09:00';
  waktu_selesai = '11:30';
  lokasi = 'Ruang Rapat Pleno Lt. 2 Kantor Bawaslu Kota Cimahi';
  tautan_daring = '';
  agenda_pembahasan = '';
  pimpinan_rapat_id = '';
  notulis_id = '';

  // Peserta internal multi-select & peserta eksternal dinamis
  selectedInternalIds: string[] = [];
  pesertaEksternal: ExternalDraftRow[] = [];

  // Input sementara untuk tambah peserta eksternal
  extNama = '';
  extInstansi = '';
  extJabatan = '';
  extPeran: PeranRapat = 'PESERTA';

  ngOnChanges(changes: SimpleChanges): void {
    if ((changes['isOpen'] || changes['editRapat'] || changes['prefillContext']) && this.isOpen) {
      this.loadPegawai();
      this.initForm();
    }
  }

  get isEditMode(): boolean {
    return !!this.editRapat;
  }

  private loadPegawai(): void {
    if (this.pegawaiOptions.length > 0) return;
    this.isLoadingPegawai = true;
    this.rapatService.getPegawai().subscribe({
      next: res => {
        this.pegawaiOptions = res.data || [];
        this.isLoadingPegawai = false;
      },
      error: () => {
        this.isLoadingPegawai = false;
      }
    });
  }

  private initForm(): void {
    const today = new Date().toISOString().split('T')[0];
    const currentUserId = this.authService.currentUser()?.user_id || this.authService.currentUser()?.id || '';

    this.extNama = '';
    this.extInstansi = '';
    this.extJabatan = '';
    this.extPeran = 'PESERTA';

    if (this.editRapat) {
      const r = this.editRapat;
      this.judul_rapat = r.judul_rapat || '';
      this.nomor_undangan = r.nomor_undangan || '';
      this.kategori_rapat = r.kategori_rapat || 'KOORDINASI_INTERNAL';
      this.sifat = r.sifat || 'BIASA';
      this.tanggal_rapat = r.tanggal_rapat || today;
      this.waktu_mulai = r.waktu_mulai || '09:00';
      this.waktu_selesai = r.waktu_selesai || '';
      this.lokasi = r.lokasi || '';
      this.tautan_daring = r.tautan_daring || '';
      this.agenda_pembahasan = r.agenda_pembahasan || '';
      this.pimpinan_rapat_id = r.pimpinan_rapat_id || '';
      this.notulis_id = r.notulis_id || currentUserId;
      this.selectedInternalIds = [];
      this.pesertaEksternal = [];
      return;
    }

    if (this.prefillContext) {
      const ctx = this.prefillContext;
      this.judul_rapat = ctx.judul_rapat || '';
      this.nomor_undangan = ctx.nomor_undangan || '';
      this.kategori_rapat = ctx.kategori_rapat || (ctx.source === 'SURAT_UNDANGAN' ? 'KOORDINASI_INTERNAL' : 'KOORDINASI_INTERNAL');
      this.sifat = ctx.sifat || 'PENTING';
      this.tanggal_rapat = ctx.tanggal_rapat || today;
      this.waktu_mulai = ctx.waktu_mulai || '09:00';
      this.waktu_selesai = ctx.waktu_selesai || '11:30';
      this.lokasi = ctx.lokasi || 'Ruang Rapat Pleno Lt. 2 Kantor Bawaslu Kota Cimahi';
      this.tautan_daring = '';
      this.agenda_pembahasan = ctx.agenda_pembahasan || '';
      this.pimpinan_rapat_id = '';
      this.notulis_id = currentUserId;
      this.selectedInternalIds = currentUserId ? [currentUserId] : [];
      this.pesertaEksternal = [];
      return;
    }

    // Default buat agenda rapat baru
    this.judul_rapat = '';
    this.nomor_undangan = '';
    this.kategori_rapat = 'KOORDINASI_INTERNAL';
    this.sifat = 'BIASA';
    this.tanggal_rapat = today;
    this.waktu_mulai = '09:00';
    this.waktu_selesai = '11:30';
    this.lokasi = 'Ruang Rapat Pleno Lt. 2 Kantor Bawaslu Kota Cimahi';
    this.tautan_daring = '';
    this.agenda_pembahasan = '';
    this.pimpinan_rapat_id = '';
    this.notulis_id = currentUserId;
    this.selectedInternalIds = currentUserId ? [currentUserId] : [];
    this.pesertaEksternal = [];
  }

  addEksternalRow(): void {
    const nama = this.extNama.trim();
    if (!nama) {
      this.notify('Nama peserta eksternal wajib diisi.', 'error');
      return;
    }
    this.pesertaEksternal.push({
      nama_eksternal: nama,
      instansi_eksternal: this.extInstansi.trim(),
      jabatan_peserta: this.extJabatan.trim(),
      peran_rapat: this.extPeran
    });
    this.extNama = '';
    this.extInstansi = '';
    this.extJabatan = '';
    this.extPeran = 'PESERTA';
  }

  removeEksternalRow(index: number): void {
    this.pesertaEksternal.splice(index, 1);
  }

  canSubmit(): boolean {
    return this.judul_rapat.trim().length >= 3
      && !!this.tanggal_rapat
      && !!this.waktu_mulai
      && this.lokasi.trim().length >= 3
      && this.agenda_pembahasan.trim().length >= 3;
  }

  submit(): void {
    if (!this.canSubmit() || this.isSubmitting) return;
    this.isSubmitting = true;

    const payload: CreateRapatPayload = {
      disposisi_id: this.editRapat ? undefined : (this.prefillContext?.disposisi_id || null),
      surat_undangan_id: this.editRapat ? undefined : (this.prefillContext?.surat_undangan_id || null),
      pimpinan_rapat_id: this.pimpinan_rapat_id || null,
      notulis_id: this.notulis_id || null,
      judul_rapat: this.judul_rapat.trim(),
      nomor_undangan: this.nomor_undangan.trim() || null,
      kategori_rapat: this.kategori_rapat,
      sifat: this.sifat,
      tanggal_rapat: this.tanggal_rapat,
      waktu_mulai: this.waktu_mulai,
      waktu_selesai: this.waktu_selesai || null,
      lokasi: this.lokasi.trim(),
      tautan_daring: this.tautan_daring.trim() || null,
      agenda_pembahasan: this.agenda_pembahasan.trim(),
      peserta_internal: this.isEditMode ? undefined : this.selectedInternalIds,
      peserta_eksternal: this.isEditMode ? undefined : this.pesertaEksternal
    };

    const req$ = this.isEditMode && this.editRapat
      ? this.rapatService.updateRapat(this.editRapat.rapat_id, payload)
      : this.rapatService.createRapat(payload);

    req$.subscribe({
      next: res => {
        this.isSubmitting = false;
        this.notify(res.message || (this.isEditMode ? 'Agenda rapat diperbarui.' : 'Agenda rapat berhasil dibuat!'), 'success');
        this.saved.emit(res.data);
      },
      error: err => {
        this.isSubmitting = false;
        this.notify(err.error?.message || 'Gagal menyimpan agenda rapat.', 'error');
      }
    });
  }

  onClose(): void {
    if (this.isSubmitting) return;
    this.closed.emit();
  }

  private notify(message: string, type: 'success' | 'error'): void {
    this.snackBar.open(message, 'Tutup', {
      duration: 4500,
      panelClass: type === 'success' ? ['snack-success'] : ['snack-error']
    });
  }
}
