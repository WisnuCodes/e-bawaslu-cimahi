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
  CreateSuratKeluarPayload,
  JenisNaskah,
  KodeKlasifikasiItem,
  MetaSuratKeluar,
  PegawaiDitugaskanItem,
  PreviewNomorData,
  ReviewerOption,
  SifatSuratKeluar,
  SuratKeluarDraftItem,
  SuratKeluarService
} from '../../../../../../core/services/surat-keluar/surat-keluar.service';

export interface DisposisiBalasanContext {
  disposisi_id: string;
  no_surat_masuk?: string | null;
  perihal_surat_masuk?: string | null;
  tgl_surat_masuk?: string | null;
  pengirim_surat_masuk?: string | null;
  sifat?: string | null;
  instruksi?: string | null;
}

@Component({
  selector: 'app-surat-keluar-form-modal',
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
  templateUrl: './surat-keluar-form-modal.component.html',
  styleUrl: './surat-keluar-form-modal.component.css'
})
export class SuratKeluarFormModalComponent implements OnChanges {
  public authService = inject(AuthService);
  private suratKeluarService = inject(SuratKeluarService);
  private snackBar = inject(MatSnackBar);

  @Input() isOpen = false;
  @Input() editDraft: SuratKeluarDraftItem | null = null;
  @Input() disposisiContext: DisposisiBalasanContext | null = null;

  @Output() closed = new EventEmitter<void>();
  @Output() saved = new EventEmitter<SuratKeluarDraftItem>();

  // Daftar template naskah dinas sesuai Perbawaslu No. 11/2020
  readonly jenisOptions: { value: JenisNaskah; label: string; icon: string; desc: string }[] = [
    { value: 'SURAT_BALASAN', label: 'Surat Balasan / Dinas', icon: 'reply', desc: 'Tindak lanjut surat masuk & korespondensi eksternal' },
    { value: 'SURAT_TUGAS', label: 'Surat Tugas', icon: 'assignment_ind', desc: 'Penugasan pengawasan lapangan & daftar pegawai' },
    { value: 'SURAT_UNDANGAN', label: 'Surat Undangan', icon: 'event', desc: 'Undangan rapat/kegiatan beserta jadwal & lokasi' },
    { value: 'NOTA_DINAS', label: 'Nota Dinas', icon: 'description', desc: 'Komunikasi kedinasan internal antar divisi/pimpinan' }
  ];

  readonly sifatOptions: { value: SifatSuratKeluar; label: string; desc: string }[] = [
    { value: 'BIASA', label: 'Biasa', desc: 'Naskah standar operasional' },
    { value: 'PENTING', label: 'Penting', desc: 'Memerlukan perhatian khusus' },
    { value: 'SEGERA', label: 'Segera', desc: 'Diproses prioritas cepat' },
    { value: 'RAHASIA', label: 'Rahasia', desc: 'Terbatas pembuat, reviewer & Ketua' }
  ];

  klasifikasiList: KodeKlasifikasiItem[] = [];
  kadivList: ReviewerOption[] = [];
  pegawaiList: ReviewerOption[] = [];
  isLoadingMaster = false;

  // Pratinjau format nomor surat otomatis live
  previewNomor: PreviewNomorData | null = null;
  isLoadingPreviewNomor = false;

  // Field form utama
  jenisNaskah: JenisNaskah = 'SURAT_BALASAN';
  klasifikasiId = '';
  sifat: SifatSuratKeluar = 'BIASA';
  tujuanPenerima = '';
  alamatTujuan = '';
  perihal = '';
  lampiran = '';
  tanggalSurat = this.getTodayIso();
  isiSurat = '';
  tembusan = '';
  disposisiId: string | null = null;
  isDisposisiRahasia = false;

  // Field meta_surat dinamis per jenis naskah
  nomorSuratRujukan = '';
  tanggalSuratRujukan = '';

  hariTanggalAcara = '';
  waktuMulaiAcara = '09:00';
  waktuSelesaiAcara = '12:00';
  tempatAcara = '';
  agendaAcara = '';

  dasarTugas = '';
  tanggalMulaiTugas = '';
  tanggalSelesaiTugas = '';
  lokasiTugas = '';
  pegawaiDitugaskan: PegawaiDitugaskanItem[] = [];
  selectedPegawaiUserId = '';
  manualPegawaiNama = '';
  manualPegawaiJabatan = '';
  manualPegawaiNip = '';

  // Opsi pengajuan langsung (Simpan & Ajukan Paraf)
  selectedReviewerId = '';
  catatanPengajuan = '';

  isSubmitting = false;
  submitMode: 'draft' | 'ajukan' = 'draft';
  errorMessage = '';

  ngOnChanges(changes: SimpleChanges): void {
    if (changes['isOpen'] && this.isOpen) {
      this.initializeForm();
      this.loadMasterData();
    }
  }

  get isEditMode(): boolean {
    return !!this.editDraft;
  }

  get modalTitle(): string {
    if (this.editDraft) {
      return this.editDraft.status === 'PERLU_REVISI'
        ? `Perbaiki Draft Revisi (v${this.editDraft.versi_revisi})`
        : 'Ubah Draft Surat Keluar';
    }
    if (this.disposisiContext) {
      return 'Buat Surat Balasan / Tindak Lanjut Disposisi';
    }
    return 'Buat Draft Surat Keluar Baru';
  }

  get showKadivPicker(): boolean {
    return !this.authService.isKepalaDivisi
      && !this.authService.isKoordinatorSekretariat
      && !this.authService.isKetuaBawaslu;
  }

  private getTodayIso(): string {
    const now = new Date();
    const y = now.getFullYear();
    const m = String(now.getMonth() + 1).padStart(2, '0');
    const d = String(now.getDate()).padStart(2, '0');
    return `${y}-${m}-${d}`;
  }

  private initializeForm(): void {
    this.errorMessage = '';
    this.isSubmitting = false;
    this.selectedReviewerId = '';
    this.catatanPengajuan = '';
    this.selectedPegawaiUserId = '';
    this.manualPegawaiNama = '';
    this.manualPegawaiJabatan = '';
    this.manualPegawaiNip = '';
    this.previewNomor = null;

    if (this.editDraft) {
      const d = this.editDraft;
      this.jenisNaskah = d.jenis_naskah;
      this.klasifikasiId = d.klasifikasi_id;
      this.sifat = d.sifat;
      this.tujuanPenerima = d.tujuan_penerima;
      this.alamatTujuan = d.alamat_tujuan || '';
      this.perihal = d.perihal;
      this.lampiran = d.lampiran || '';
      this.tanggalSurat = d.tanggal_surat || this.getTodayIso();
      this.isiSurat = d.isi_surat;
      this.tembusan = d.tembusan || '';
      this.disposisiId = d.disposisi_id;
      this.isDisposisiRahasia = d.disposisi?.sifat === 'RAHASIA';

      const m = d.meta_surat || {};
      this.nomorSuratRujukan = m.nomor_surat_rujukan || '';
      this.tanggalSuratRujukan = m.tanggal_surat_rujukan || '';
      this.hariTanggalAcara = m.hari_tanggal || '';
      this.waktuMulaiAcara = m.waktu_mulai || '09:00';
      this.waktuSelesaiAcara = m.waktu_selesai || '12:00';
      this.tempatAcara = m.tempat || '';
      this.agendaAcara = m.acara || '';
      this.dasarTugas = m.dasar_tugas || '';
      this.tanggalMulaiTugas = m.tanggal_mulai || '';
      this.tanggalSelesaiTugas = m.tanggal_selesai || '';
      this.lokasiTugas = m.lokasi_tugas || '';
      this.pegawaiDitugaskan = Array.isArray(m.daftar_pegawai_ditugaskan)
        ? m.daftar_pegawai_ditugaskan.map(p => ({ ...p }))
        : [];
      return;
    }

    // Mode buat baru (atau dari Disposisi)
    this.jenisNaskah = 'SURAT_BALASAN';
    this.klasifikasiId = '';
    this.sifat = 'BIASA';
    this.tujuanPenerima = '';
    this.alamatTujuan = '';
    this.perihal = '';
    this.lampiran = '-';
    this.tanggalSurat = this.getTodayIso();
    this.isiSurat = '';
    this.tembusan = 'Arsip Bawaslu Kota Cimahi';
    this.disposisiId = null;
    this.isDisposisiRahasia = false;

    this.nomorSuratRujukan = '';
    this.tanggalSuratRujukan = '';
    this.hariTanggalAcara = '';
    this.waktuMulaiAcara = '09:00';
    this.waktuSelesaiAcara = '12:00';
    this.tempatAcara = 'Ruang Rapat Bawaslu Kota Cimahi';
    this.agendaAcara = '';
    this.dasarTugas = 'Undang-Undang Nomor 7 Tahun 2017 tentang Pemilihan Umum dan Program Kerja Pengawasan Bawaslu Kota Cimahi.';
    this.tanggalMulaiTugas = this.getTodayIso();
    this.tanggalSelesaiTugas = this.getTodayIso();
    this.lokasiTugas = 'Wilayah Kota Cimahi';
    this.pegawaiDitugaskan = [];

    if (this.disposisiContext) {
      const ctx = this.disposisiContext;
      this.disposisiId = ctx.disposisi_id;
      this.jenisNaskah = 'SURAT_BALASAN';
      this.tujuanPenerima = ctx.pengirim_surat_masuk
        ? `Yth. Pimpinan / Kepala ${ctx.pengirim_surat_masuk}`
        : '';
      this.perihal = ctx.perihal_surat_masuk
        ? `Tindak Lanjut / Balasan: ${ctx.perihal_surat_masuk}`
        : '';
      this.nomorSuratRujukan = ctx.no_surat_masuk || '';
      this.tanggalSuratRujukan = ctx.tgl_surat_masuk || '';
      if (ctx.sifat === 'RAHASIA') {
        this.sifat = 'RAHASIA';
        this.isDisposisiRahasia = true;
      } else if (ctx.sifat === 'SEGERA' || ctx.sifat === 'SANGAT_SEGERA') {
        this.sifat = 'SEGERA';
      } else if (ctx.sifat === 'PENTING') {
        this.sifat = 'PENTING';
      }
      this.isiSurat = `Menindaklanjuti surat nomor ${ctx.no_surat_masuk || '-'} perihal "${ctx.perihal_surat_masuk || '-'}" serta instruksi disposisi pimpinan, dengan hormat kami sampaikan tanggapan dan hasil pelaksanaan sebagai berikut:\n\nDemikian surat balasan ini kami sampaikan. Atas perhatian dan kerja samanya kami ucapkan terima kasih.`;
    }
  }

  private loadMasterData(): void {
    this.isLoadingMaster = true;
    this.suratKeluarService.getKlasifikasi(true).subscribe({
      next: res => {
        this.klasifikasiList = res.data || [];
        if (!this.klasifikasiId && this.klasifikasiList.length > 0) {
          this.klasifikasiId = this.klasifikasiList[0].id;
        }
        this.isLoadingMaster = false;
        this.refreshPreviewNomor();
      },
      error: () => {
        this.isLoadingMaster = false;
      }
    });

    this.suratKeluarService.getReviewers().subscribe({
      next: res => {
        this.kadivList = res.data?.kadiv || [];
        this.pegawaiList = res.data?.pegawai || [];
        // Pilih otomatis Kordiv pada divisi yang sama sebagai default reviewer Staf
        if (!this.selectedReviewerId && this.kadivList.length > 0) {
          const sameDiv = this.kadivList.find(k => k.same_divisi);
          this.selectedReviewerId = (sameDiv || this.kadivList[0]).user_id;
        }
      },
      error: () => {}
    });
  }

  selectJenisNaskah(jenis: JenisNaskah): void {
    this.jenisNaskah = jenis;
    this.refreshPreviewNomor();
  }

  refreshPreviewNomor(): void {
    if (!this.klasifikasiId || !this.jenisNaskah) {
      this.previewNomor = null;
      return;
    }
    this.isLoadingPreviewNomor = true;
    this.suratKeluarService.previewNomor(this.klasifikasiId, this.jenisNaskah, this.tanggalSurat).subscribe({
      next: res => {
        this.previewNomor = res.data;
        this.isLoadingPreviewNomor = false;
      },
      error: () => {
        this.isLoadingPreviewNomor = false;
      }
    });
  }

  addPegawaiFromDropdown(): void {
    if (!this.selectedPegawaiUserId) return;
    const found = this.pegawaiList.find(p => p.user_id === this.selectedPegawaiUserId);
    if (!found) return;
    if (this.pegawaiDitugaskan.some(p => p.nama === found.name)) {
      this.snackBar.open('Pegawai tersebut sudah ada dalam daftar penugasan.', 'Tutup', { duration: 2500 });
      return;
    }
    this.pegawaiDitugaskan.push({
      nama: found.name,
      jabatan: found.role,
      nip: '-'
    });
    this.selectedPegawaiUserId = '';
  }

  addPegawaiManual(): void {
    const nama = this.manualPegawaiNama.trim();
    if (!nama) return;
    this.pegawaiDitugaskan.push({
      nama,
      jabatan: this.manualPegawaiJabatan.trim() || 'Staf Bawaslu Kota Cimahi',
      nip: this.manualPegawaiNip.trim() || '-'
    });
    this.manualPegawaiNama = '';
    this.manualPegawaiJabatan = '';
    this.manualPegawaiNip = '';
  }

  removePegawai(index: number): void {
    this.pegawaiDitugaskan.splice(index, 1);
  }

  private buildMetaSurat(): MetaSuratKeluar | null {
    if (this.jenisNaskah === 'SURAT_BALASAN') {
      const m: MetaSuratKeluar = {};
      if (this.nomorSuratRujukan.trim()) m.nomor_surat_rujukan = this.nomorSuratRujukan.trim();
      if (this.tanggalSuratRujukan.trim()) m.tanggal_surat_rujukan = this.tanggalSuratRujukan.trim();
      return Object.keys(m).length > 0 ? m : null;
    }

    if (this.jenisNaskah === 'SURAT_UNDANGAN') {
      const m: MetaSuratKeluar = {};
      if (this.hariTanggalAcara.trim()) m.hari_tanggal = this.hariTanggalAcara.trim();
      if (this.waktuMulaiAcara.trim()) m.waktu_mulai = this.waktuMulaiAcara.trim();
      if (this.waktuSelesaiAcara.trim()) m.waktu_selesai = this.waktuSelesaiAcara.trim();
      if (this.tempatAcara.trim()) m.tempat = this.tempatAcara.trim();
      if (this.agendaAcara.trim()) m.acara = this.agendaAcara.trim();
      return Object.keys(m).length > 0 ? m : null;
    }

    if (this.jenisNaskah === 'SURAT_TUGAS') {
      const m: MetaSuratKeluar = {};
      if (this.dasarTugas.trim()) m.dasar_tugas = this.dasarTugas.trim();
      if (this.pegawaiDitugaskan.length > 0) m.daftar_pegawai_ditugaskan = this.pegawaiDitugaskan;
      if (this.tanggalMulaiTugas.trim()) m.tanggal_mulai = this.tanggalMulaiTugas.trim();
      if (this.tanggalSelesaiTugas.trim()) m.tanggal_selesai = this.tanggalSelesaiTugas.trim();
      if (this.lokasiTugas.trim()) m.lokasi_tugas = this.lokasiTugas.trim();
      return Object.keys(m).length > 0 ? m : null;
    }

    return null;
  }

  submit(andAjukan: boolean): void {
    if (this.isSubmitting) return;
    this.errorMessage = '';

    if (!this.klasifikasiId) {
      this.errorMessage = 'Kode klasifikasi surat (Perbawaslu 11/2020) wajib dipilih.';
      return;
    }
    if (this.tujuanPenerima.trim().length < 3) {
      this.errorMessage = 'Tujuan penerima surat wajib diisi minimal 3 karakter.';
      return;
    }
    if (this.perihal.trim().length < 5) {
      this.errorMessage = 'Perihal surat wajib diisi minimal 5 karakter.';
      return;
    }
    if (this.isiSurat.trim().length < 15) {
      this.errorMessage = 'Isi naskah surat wajib diisi minimal 15 karakter.';
      return;
    }

    const payload: CreateSuratKeluarPayload = {
      disposisi_id: this.disposisiId,
      klasifikasi_id: this.klasifikasiId,
      jenis_naskah: this.jenisNaskah,
      sifat: this.isDisposisiRahasia ? 'RAHASIA' : this.sifat,
      tujuan_penerima: this.tujuanPenerima.trim(),
      alamat_tujuan: this.alamatTujuan.trim() || null,
      perihal: this.perihal.trim(),
      lampiran: this.lampiran.trim() || null,
      tanggal_surat: this.tanggalSurat,
      isi_surat: this.isiSurat.trim(),
      tembusan: this.tembusan.trim() || null,
      meta_surat: this.buildMetaSurat()
    };

    this.isSubmitting = true;
    this.submitMode = andAjukan ? 'ajukan' : 'draft';

    const saveObs = this.editDraft
      ? this.suratKeluarService.updateDraft(this.editDraft.draft_id, payload)
      : this.suratKeluarService.createDraft(payload);

    saveObs.subscribe({
      next: res => {
        const savedDraft = res.data;
        if (!andAjukan) {
          this.isSubmitting = false;
          this.snackBar.open(res.message || 'Draft surat keluar berhasil disimpan.', 'Tutup', { duration: 4000 });
          this.saved.emit(savedDraft);
          return;
        }

        // Lanjutkan otomatis mengajukan paraf berjenjang
        this.suratKeluarService.ajukanParaf(savedDraft.draft_id, {
          reviewer_id: this.showKadivPicker && this.selectedReviewerId ? this.selectedReviewerId : null,
          catatan: this.catatanPengajuan.trim() || null
        }).subscribe({
          next: ajukanRes => {
            this.isSubmitting = false;
            this.snackBar.open(ajukanRes.message || 'Draft disimpan dan berhasil diajukan untuk paraf!', 'Tutup', { duration: 4500 });
            this.saved.emit(ajukanRes.data);
          },
          error: err => {
            this.isSubmitting = false;
            this.errorMessage = err.error?.message || 'Draft tersimpan, namun gagal mengajukan paraf otomatis.';
            this.saved.emit(savedDraft);
          }
        });
      },
      error: err => {
        this.isSubmitting = false;
        if (err.error?.errors) {
          this.errorMessage = Object.values(err.error.errors).flat().join(' ');
        } else {
          this.errorMessage = err.error?.message || 'Gagal menyimpan draft surat keluar.';
        }
      }
    });
  }

  onClose(): void {
    if (this.isSubmitting) return;
    this.closed.emit();
  }
}
