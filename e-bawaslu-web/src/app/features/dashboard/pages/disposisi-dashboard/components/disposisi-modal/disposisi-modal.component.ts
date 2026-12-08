import { Component, Input, Output, EventEmitter, OnInit, OnChanges, SimpleChanges, inject } from '@angular/core';
import { CommonModule } from '@angular/common';
import { FormBuilder, FormGroup, ReactiveFormsModule, Validators } from '@angular/forms';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatInputModule } from '@angular/material/input';
import { MatSelectModule } from '@angular/material/select';
import { MatButtonModule } from '@angular/material/button';
import { MatIconModule } from '@angular/material/icon';
import { MatProgressSpinnerModule } from '@angular/material/progress-spinner';
import { MatSnackBar } from '@angular/material/snack-bar';
import {
  DisposisiService,
  PenerimaDisposisi,
  SifatDisposisi,
  DisposisiItem
} from '../../../../../../core/services/disposisi/disposisi.service';

export interface DisposisiTargetDokumen {
  id: string;
  no_surat: string;
  perihal: string;
  tgl_surat?: string;
  pengirim?: string | null;
}

@Component({
  selector: 'app-disposisi-modal',
  standalone: true,
  imports: [
    CommonModule,
    ReactiveFormsModule,
    MatFormFieldModule,
    MatInputModule,
    MatSelectModule,
    MatButtonModule,
    MatIconModule,
    MatProgressSpinnerModule
  ],
  templateUrl: './disposisi-modal.component.html',
  styleUrl: './disposisi-modal.component.css'
})
export class DisposisiModalComponent implements OnInit, OnChanges {
  private fb = inject(FormBuilder);
  private disposisiService = inject(DisposisiService);
  private snackBar = inject(MatSnackBar);

  @Input() isOpen = false;
  @Input() dokumen: DisposisiTargetDokumen | null = null;
  // Jika parentDisposisi diisi, modal beroperasi dalam mode penerusan sub-disposisi berjenjang
  @Input() parentDisposisi: DisposisiItem | null = null;

  @Output() closed = new EventEmitter<void>();
  @Output() submitted = new EventEmitter<DisposisiItem>();

  form: FormGroup;
  penerimaList: PenerimaDisposisi[] = [];
  isLoadingPenerima = false;
  isSubmitting = false;
  errorMessage = '';

  readonly sifatOptions: { value: SifatDisposisi; label: string; desc: string; cssClass: string }[] = [
    { value: 'BIASA', label: 'Biasa', desc: 'Tindak lanjut rutin sesuai jadwal kerja', cssClass: 'sifat-biasa' },
    { value: 'PENTING', label: 'Penting', desc: 'Memerlukan perhatian khusus divisi', cssClass: 'sifat-penting' },
    { value: 'SEGERA', label: 'Segera', desc: 'Harap diprioritaskan penyelesaiannya', cssClass: 'sifat-segera' },
    { value: 'SANGAT_SEGERA', label: 'Sangat Segera', desc: 'Prioritas darurat / kilat hari ini', cssClass: 'sifat-sangat-segera' },
    { value: 'RAHASIA', label: 'Rahasia', desc: 'Akses terbatas pengirim, penerima & Super Admin', cssClass: 'sifat-rahasia' }
  ];

  // Pilihan template instruksi cepat untuk mempercepat kerja pimpinan & kepala divisi
  readonly quickInstruksiList: string[] = [
    'Tindak lanjuti sesuai ketentuan peraturan perundang-undangan.',
    'Telaah dan laporkan hasil kajian kepada pimpinan.',
    'Koordinasikan dengan divisi terkait dan siapkan surat jawaban.',
    'Jadwalkan untuk dihadiri / diwakili serta buat laporan hasil kegiatan.',
    'Arsipkan dan pantau perkembangan pelaksanaannya.'
  ];

  constructor() {
    this.form = this.fb.group({
      penerima_id: ['', Validators.required],
      sifat: ['PENTING' as SifatDisposisi, Validators.required],
      batas_waktu: [''],
      instruksi: ['', [Validators.required, Validators.minLength(5)]],
      catatan_pimpinan: ['']
    });
  }

  ngOnInit(): void {
    if (this.isOpen) {
      this.prepareForm();
    }
  }

  ngOnChanges(changes: SimpleChanges): void {
    if ((changes['isOpen'] && this.isOpen) || changes['parentDisposisi'] || changes['dokumen']) {
      if (this.isOpen) {
        this.prepareForm();
      }
    }
  }

  get isSubDisposisi(): boolean {
    return !!this.parentDisposisi;
  }

  get selectedSifat(): SifatDisposisi {
    return this.form.get('sifat')?.value || 'BIASA';
  }

  // Menyiapkan nilai awal formulir dan memuat daftar penerima aktif
  private prepareForm(): void {
    this.errorMessage = '';
    const defaultSifat: SifatDisposisi = this.parentDisposisi?.sifat || 'PENTING';

    // Format default batas waktu (+3 hari dari hari ini) jika belum ada
    let defaultDeadline = '';
    if (this.parentDisposisi?.batas_waktu) {
      const dt = new Date(this.parentDisposisi.batas_waktu);
      if (!isNaN(dt.getTime())) {
        defaultDeadline = this.toDateTimeLocal(dt);
      }
    }

    this.form.reset({
      penerima_id: '',
      sifat: defaultSifat,
      batas_waktu: defaultDeadline,
      instruksi: '',
      catatan_pimpinan: ''
    });

    this.loadPenerima();
  }

  private toDateTimeLocal(date: Date): string {
    const pad = (n: number) => String(n).padStart(2, '0');
    return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}T${pad(date.getHours())}:${pad(date.getMinutes())}`;
  }

  private loadPenerima(): void {
    this.isLoadingPenerima = true;
    this.disposisiService.getPenerima().subscribe({
      next: res => {
        this.penerimaList = res.data || [];
        this.isLoadingPenerima = false;
      },
      error: err => {
        this.penerimaList = [];
        this.isLoadingPenerima = false;
        this.errorMessage = err.error?.message || 'Gagal memuat daftar pegawai penerima disposisi.';
      }
    });
  }

  selectSifat(sifat: SifatDisposisi): void {
    this.form.patchValue({ sifat });
  }

  applyQuickInstruksi(text: string): void {
    this.form.patchValue({ instruksi: text });
  }

  close(): void {
    if (this.isSubmitting) return;
    this.closed.emit();
  }

  onSubmit(): void {
    if (this.form.invalid || this.isSubmitting) {
      this.form.markAllAsTouched();
      return;
    }

    const arsipId = this.parentDisposisi?.arsip_id || this.dokumen?.id;
    if (!arsipId) {
      this.errorMessage = 'Referensi dokumen surat masuk tidak ditemukan.';
      return;
    }

    this.isSubmitting = true;
    this.errorMessage = '';

    const val = this.form.value;
    const payload = {
      arsip_id: arsipId,
      parent_id: this.parentDisposisi?.id || null,
      penerima_id: val.penerima_id,
      sifat: val.sifat as SifatDisposisi,
      batas_waktu: val.batas_waktu ? new Date(val.batas_waktu).toISOString() : null,
      instruksi: (val.instruksi || '').trim(),
      catatan_pimpinan: (val.catatan_pimpinan || '').trim() || null
    };

    const request$ = this.parentDisposisi
      ? this.disposisiService.forwardDisposisi(this.parentDisposisi.id, {
          penerima_id: payload.penerima_id,
          sifat: payload.sifat,
          batas_waktu: payload.batas_waktu,
          instruksi: payload.instruksi,
          catatan_pimpinan: payload.catatan_pimpinan
        })
      : this.disposisiService.createDisposisi(payload);

    request$.subscribe({
      next: res => {
        this.isSubmitting = false;
        const waInfo = res.meta?.whatsapp_notified
          ? ' Notifikasi WhatsApp telah dikirim.'
          : '';
        this.snackBar.open(`${res.message}${waInfo}`, 'Tutup', {
          duration: 5000,
          horizontalPosition: 'right',
          verticalPosition: 'bottom'
        });
        this.submitted.emit(res.data);
        this.closed.emit();
      },
      error: err => {
        this.isSubmitting = false;
        let msg = err.error?.message || 'Gagal menyimpan instruksi disposisi.';
        if (err.error?.errors) {
          msg = Object.values(err.error.errors).flat().join(' ');
        }
        this.errorMessage = msg;
      }
    });
  }
}
