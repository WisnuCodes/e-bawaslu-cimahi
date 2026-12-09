# E-Bawaslu Cimahi
Sistem Informasi Manajemen Arsip, Presensi WFH, dan Rekapitulasi C1 - Pilot Project Bawaslu Kota Cimahi.

## Kebutuhan Fungsional (Sesuai SRS Bab III)

Aplikasi ini mencakup 6 modul utama dan 1 modul khusus sesuai Spesifikasi Kebutuhan Perangkat Lunak (SRS):

- **Modul 1: Manajemen Arsip & Dokumen Digital Internal Divisi**
  - `FR-ARC-01`: Klasifikasi & Pengindeksan Berkas / Metadata Engine
  - `FR-ARC-02`: OCR & Full-Text Search
  - `FR-ARC-03`: Controls File Versioning & Locking
  - `FR-ARC-04`: Dynamic Watermarking
  - `FR-ARC-05`: Upload & Pengelolaan Berkas C1
- **Modul 2: Absensi WFH & Monitoring Aktivitas Pegawai**
  - `FR-ABS-01`: Presensi WFH Check-In & Check-Out
  - `FR-ABS-02`: Daily Worklog / Laporan Aktivitas Harian
  - `FR-ABS-03`: Dashboard Rekapitulasi & Kalkulasi Jam Kerja
- **Modul 3: Engine Persetujuan / Approval Workflow**
  - `FR-APP-01`: Multi-Tier Approval
  - `FR-APP-02`: Notifikasi Real-Time & Cross-Channel
- **Modul 4: Audit Trail & Observabilitas Keamanan**
  - `FR-AUD-01`: Immutable Log Trail
  - `FR-AUD-02`: Logging Aktivitas Berkas Sensitif
  - `FR-AUD-03`: Dashboard Pemantauan Anomali
- **Modul 5: Keamanan & Akses Terpusat**
  - `FR-SEC-01`: Access Control - RBAC & ABAC
  - `FR-SEC-02`: Keycloak SSO & MFA
- **Modul 6: Laporan & Dashboard Eksekutif**
  - `FR-REP-01`: Real-Time Executive Dashboard
  - `FR-REP-02`: Automated Export
- **Modul Khusus: Rekapitulasi Keseluruhan Hasil Suara C1**
  - `FR-REC-01`: Agregasi Berjenjang Otomatis
  - `FR-REC-02`: Auto Cross-Check Validation & Red Flag
  - `FR-REC-03`: Live Progress Bar

## Arsitektur
- **Backend**: Laravel 11 (Modular Monolith)
- **Frontend**: Angular 17 (Standalone Components)
- **Database**: PostgreSQL
- **Keamanan**: Keycloak (SSO) & Sanctum

## Panduan Instalasi (Development)
1. Clone repositori ini.
2. Setup Backend:
   ```bash
   cd e-bawaslu-api
   composer install
   cp .env.example .env
   php artisan key:generate
   php artisan migrate:fresh --seed
   php artisan storage:link
   php artisan serve
   ```
3. Setup Frontend:
   ```bash
   cd e-bawaslu-web
   npm install
   npm run start
   ```

Lihat [spec.md](./spec.md) untuk rincian Spesifikasi Kebutuhan Perangkat Lunak.

## Kamar Pemilu, Pilkada, dan LHP

- Ketua dan Superadmin dapat membuka Form C1 dan LHP pada kedua kamar melalui sidebar.
- LHP tersedia untuk seluruh divisi. Ketua/Superadmin menambahkan tahapan beserta divisi pembimbing di halaman LHP; divisi laporan mengikuti tahapan yang dipilih.
- Verifikasi Calon dan Verifikasi Administrasi dapat ditambahkan sesuai pembagian tugas. Penetapan Caleg wajib menggunakan divisi Penyelesaian Sengketa.
- Kamar Pilkada mendukung Form C1 Wali Kota. Daftar dan rekap C1 dipisahkan menurut kamar.
- Dokumen LHPP lama tetap terlihat sebagai LHP. Data lama tanpa jenis pemilihan ditampilkan di Kamar Pemilu; tahapan lama yang kosong ditandai “Belum ditentukan”.
- Setelah memperbarui kode, jalankan `php artisan migrate` dari direktori `e-bawaslu-api` untuk menambahkan metadata kamar dan tahapan pada arsip.

## Akses Pengawas Lapangan

- Admin dapat memilih peran Panwascam, PKD, PTPS, Kepala Divisi, dan Ketua pada Konfigurasi User.
- Panwascam, PKD, dan PTPS dapat mengunggah/mengunduh E-Arsip dan C1. Akun bertanda Tamu hanya dapat membaca/mengunduh.
- Untuk MHP, pilih kategori **MHP** dan **Jenjang Pengawas** (Panwascam/PKD/PTPS). Jenjang juga tersedia sebagai filter E-Arsip, terpisah dari klasifikasi keamanan dokumen.
- Isi URL PPID (HTTP/HTTPS) pada pengguna untuk menampilkan tautan **PPID** di sidebar.
- Admin wajib mengisi titik acuan rumah atau kantor berupa `latitude, longitude` pada pengguna. Check-in/out dibatasi radius **1 km**; akun lama tanpa titik acuan perlu dilengkapi sebelum presensi.
- Filter Kecamatan → Kelurahan → TPS tersedia di kedua kamar C1. Tombol unduh mengambil dokumen asli melalui API terautentikasi dan mencatat audit.
- Admin memilih **Divisi Approval** pada masing-masing baris C1. Kepala divisi yang ditunjuk dapat menyetujui/menolak C1 berstatus Draft; staf tidak dapat melakukan approval. Pimpinan tetap dapat melakukan approval. C1 yang sudah disetujui tidak dapat diedit.

## LHP Lapangan dan Viewer Persuratan

- Form LHP menerima satu dokumen atau foto (PDF/DOC/DOCX/JPG/PNG, maksimal 5 MB), dengan pratinjau foto sebelum dikirim dan notifikasi setelah unggahan berhasil.
- LHP menyediakan maksimal tiga catatan kejadian khusus dan kondisi kotak suara. Isian ini opsional, tersimpan bersama arsip LHP, dan dapat dibaca melalui rincian pada tabel laporan.
- PTPS, Panwascam, dan PKD dapat mengunggah LHP sesuai tahapan yang disediakan Ketua/Superadmin.
- Pilih **Panwascam (Tamu) — Viewer** pada Konfigurasi User untuk akses melihat/mengunduh persuratan dan LHP tanpa upload, revisi, atau hapus.
- Menu **Persuratan** menampilkan Surat Masuk, Surat Keluar, Surat Keputusan, dan Nota Dinas dari E-Arsip.
- Notifikasi berhasil upload ditampilkan di aplikasi kepada pengunggah; fitur ini tidak mengirim pemberitahuan ke pihak lain.

---

## Modul Capstone Project: Ekosistem Tata Naskah Dinas & Rapat Digital Terpadu (3 Modul Terintegrasi)

Pengembangan lanjutan Capstone Project menambahkan **3 Modul Terpadu** secara *non-destructive* di atas fondasi sistem Kerja Praktik eksisting (*Closed-Loop Correspondence & Meeting Suite*):

### 1. Modul 1 — E-Disposisi Persuratan Berjenjang, Pengingat Tenggat, & Verifikasi QR-Code Kriptografis (`SHA-256`)
- **Disposisi Multi-Tier (*Top-Down*):** Pimpinan (Ketua Bawaslu / Koordinator Sekretariat / Super Admin) membuat instruksi disposisi awal atas dokumen **Surat Masuk** di E-Arsip; Kepala Divisi/Kasubag meneruskan **Sub-Disposisi** berjenjang ke Staf pelaksana.
- **5 Sifat & 5 Status Siklus Hidup:** Sifat (`BIASA`, `PENTING`, `SEGERA`, `SANGAT_SEGERA`, `RAHASIA` dengan proteksi ketat Anti-IDOR), Status (`PENDING` → `READ` [auto-read] → `IN_PROGRESS` → `COMPLETED` [wajib laporan & file bukti PDF/JPG/PNG maks. 5 MB] / `CANCELLED` [wajib alasan, ditolak jika selesai]).
- **Notifikasi WA Non-Blocking & Pengingat Tenggat Otomatis:** Notifikasi via `FonnteService` (tidak pernah menggagalkan transaksi DB), indikator visual **Segera Jatuh Tempo (H-1)** & **Terlambat (Overdue)**, serta Artisan Command terjadwal `disposisi:remind-deadline` (`hourly`, idempotent).
- **Cetak PDF Lembar Disposisi & Stamping QR `SHA-256`:** Generate PDF berkop resmi Bawaslu (`barryvdh/laravel-dompdf`), stamping QR-Code kriptografis (`setasign/fpdi` + `chillerlan/php-qrcode` + `SHA-256` 64-hex, mengunci dokumen `is_locked = true`), serta **Portal Publik Tanpa Login** (`/verify-doc/:token`, `throttle:60,1`) dengan **Uji Keutuhan File PDF Mandiri (*Tamper Check* 1-byte)**.

### 2. Modul 2 — E-Drafting, Penomoran Surat Otomatis (Perbawaslu No. 11/2020), & Paraf Berjenjang Surat Keluar
- **4 Template Naskah Dinas Resmi:** Penyusunan draft *Surat Balasan*, *Surat Tugas*, *Surat Undangan*, dan *Nota Dinas* (baik mandiri maupun 1-klik **"Buat Surat Balasan"** dari tiket Disposisi dengan rujukan surat masuk terisi otomatis), lengkap dengan penyimpanan metadata terstruktur (`meta_surat`) dan pratinjau PDF `DomPDF`.
- **Alur Paraf Berjenjang 4-Tingkat (*Bottom-Up*):** `DRAFT` (Staf) → `MENUNGGU_PARAF_KADIV` (Kordiv) → `MENUNGGU_PARAF_KOORSEK` (Koordinator Sekretariat) → `MENUNGGU_PERSETUJUAN_KETUA` (Ketua Bawaslu) → `TERBIT_TERVERIFIKASI`, lengkap dengan cabang `PERLU_REVISI` berversi, *Immutable Audit Log* (`riwayat_paraf_surat`), proteksi Anti-IDOR draft `RAHASIA`, dan notifikasi WA `FonnteService`.
- **Penomoran Otomatis Anti-Duplikat & Auto-QR:** Saat Ketua menyetujui & menerbitkan, sistem mengunci counter secara atomik (`lockForUpdate()`), menghasilkan nomor resmi Perbawaslu 11/2020 (`{001}/{KODE}/K.JB-24/{BLN}/{THN}`), merender PDF resmi, menyimpannya ke `arsip_dokumen`, langsung membubuhkan segel **QR-Code `SHA-256`**, serta menautkannya ke tiket Disposisi terkait.

### 3. Modul 3 — Agenda Rapat, Daftar Hadir, E-Notulensi QR `SHA-256`, & Action Item Tracker
- **Integrasi 3-Arah (Konversi 1-Klik):** Buat agenda rapat langsung dari tiket Disposisi (**"Jadwalkan Rapat"**) maupun dari Surat Undangan terbit Modul 2 (**"Konversi ke Agenda Rapat"** dengan prefill otomatis jadwal, tempat, dan acara dari `meta_surat`), dilengkapi tampilan **Daftar & Mode Kalender Bulanan** serta proteksi Anti-IDOR rapat `RAHASIA`.
- **Presensi Peserta & Pengingat WA H-1:** Manajemen peserta internal & eksternal, konfirmasi kehadiran (`HADIR` / `IZIN` / `TIDAK_HADIR`) dengan cap waktu hadir, serta Artisan Command terjadwal `rapat:remind-schedule` (`hourly`, idempotent).
- **Finalisasi E-Notulensi Auto-QR & Action Items:** Pelacakan tindak lanjut hasil rapat per PIC (`TODO` → `IN_PROGRESS` → `DONE`) dan finalisasi PDF **Notulensi & Daftar Hadir Resmi** yang otomatis terbit ke `arsip_dokumen`, dibubuhi segel **QR-Code `SHA-256`**, dan **terlampir otomatis sebagai bukti penyelesaian Disposisi** terkait.
- **Dashboard & Sidebar Terintegrasi:** 3 widget eksekutif real-time pada Dashboard Utama, live badge counter pada Sidebar (`E-Disposisi`, `E-Surat Keluar & Paraf`, `Agenda Rapat & Notulensi`), dan pencatatan penuh ke `audit_log_trail` (*immutable*).

### Perintah Operasional, Seeder Demo/UAT, Scheduler, & Pengujian

Jalankan perintah berikut dari direktori `e-bawaslu-api`:

```bash
# 1. Jalankan seluruh migrasi database (termasuk seluruh 11 tabel baru Capstone)
php artisan migrate --force
php artisan storage:link

# 2. Isi data dummy realistis Bawaslu Kota Cimahi siap demo & UAT untuk semua 3 modul (100% idempotent)
php artisan db:seed --class=CapstoneDemoSeeder

# 3. Uji / jalankan command pengingat tenggat disposisi (H-1 & Overdue) & jadwal rapat (H-1)
php artisan disposisi:remind-deadline --dry-run
php artisan disposisi:remind-deadline
php artisan rapat:remind-schedule --dry-run
php artisan rapat:remind-schedule

# 4. Verifikasi jadwal scheduler Laravel (keduanya terdaftar hourly tanpa tumpang tindih)
php artisan schedule:list
# Untuk mengaktifkan cron worker scheduler di lingkungan server/lokal:
php artisan schedule:work

# 5. Jalankan seluruh suite pengujian otomatis backend (PHPUnit — 51 test, 765 assertions)
php artisan test
```

Build produksi frontend Angular (`e-bawaslu-web`):

```bash
cd e-bawaslu-web
npm run build
```

> **4 URL Portal Verifikasi Publik Deterministik (pasca `CapstoneDemoSeeder`):**
> - Surat Keluar (`010/SKL/BAWASLU-CMH/2026`): `/verify-doc/11111111-2222-4333-8444-555555555551`
> - Surat Balasan Hasil E-Paraf (`001/PM.00.02/K.JB-24/12/2026`): `/verify-doc/11111111-2222-4333-8444-555555555552`
> - Surat Undangan Terbit (`002/TI.00.00/K.JB-24/12/2026`): `/verify-doc/11111111-2222-4333-8444-555555555553`
> - Notulensi Rapat Resmi Ber-QR: `/verify-doc/11111111-2222-4333-8444-555555555554`
>
> **Dokumen Panduan & Formulir UAT Lengkap (Semua Modul):** Lihat [Panduan_Implementasi_Capstone_Bawaslu_eOffice.pdf](./Panduan_Implementasi_Capstone_Bawaslu_eOffice.pdf) di folder root repositori (mencakup latar belakang & urgensi setiap modul, fondasi KP + 3 modul Capstone, arsitektur 3-arah, 45+ endpoint API, skenario demo lengkap, manual pengguna per peran, laporan pengujian 51/51 test, formulir UAT 20 skenario, dan riwayat lengkap Git Commit).
