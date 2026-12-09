<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Notulensi &amp; Daftar Hadir Rapat — {{ $rapat->judul_rapat }}</title>
    <style>
        /* Margin bawah 3.6cm dicadangkan agar segel QR-Code SHA-256 FPDI tidak menimpa isi/tanda tangan */
        @page {
            margin: 1.2cm 1.6cm 3.6cm 1.6cm;
        }
        body {
            font-family: 'DejaVu Sans', Helvetica, Arial, sans-serif;
            font-size: 8.8pt;
            color: #0f172a;
            line-height: 1.42;
        }
        .draft-watermark {
            position: fixed;
            top: 40%;
            left: 8%;
            width: 84%;
            text-align: center;
            font-size: 24pt;
            font-weight: bold;
            color: rgba(185, 28, 28, 0.14);
            transform: rotate(-28deg);
            z-index: -10;
            letter-spacing: 2px;
        }
        .draft-banner {
            background: #fef2f2;
            border: 1px dashed #dc2626;
            color: #991b1b;
            text-align: center;
            font-size: 7.8pt;
            font-weight: bold;
            padding: 4px 8px;
            margin-bottom: 10px;
        }
        .kop-table { width: 100%; border-collapse: collapse; }
        .kop-table td { vertical-align: middle; padding: 0; }
        .kop-logo { width: 70px; text-align: left; }
        .kop-text { text-align: center; padding-right: 12px; }
        .kop-instansi { font-size: 12.5pt; font-weight: bold; color: #0f172a; letter-spacing: 0.4px; }
        .kop-sub { font-size: 10.2pt; font-weight: bold; color: #1e293b; margin-top: 1px; }
        .kop-alamat { font-size: 7.8pt; color: #334155; margin-top: 2px; }
        .kop-kontak { font-size: 7.3pt; color: #475569; }
        .kop-line {
            border-top: 2.3px solid #0f172a;
            border-bottom: 0.8px solid #0f172a;
            height: 2px;
            margin: 6px 0 12px;
        }
        .doc-heading { text-align: center; margin-bottom: 12px; }
        .doc-title {
            font-size: 11.5pt;
            font-weight: bold;
            letter-spacing: 0.8px;
            text-transform: uppercase;
            text-decoration: underline;
            color: #0f172a;
        }
        .doc-sub { font-size: 8.6pt; color: #334155; margin-top: 3px; }
        .section-title {
            font-size: 9.2pt;
            font-weight: bold;
            color: #1e3a5f;
            background: #f1f5f9;
            border-left: 3.5px solid #e71925;
            padding: 4px 8px;
            margin: 12px 0 6px;
            text-transform: uppercase;
            letter-spacing: 0.3px;
        }
        table.meta-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 8px;
            font-size: 8.5pt;
        }
        table.meta-table td {
            padding: 3px 5px;
            vertical-align: top;
            border-bottom: 0.5px solid #e2e8f0;
        }
        table.meta-table td.m-key { width: 23%; font-weight: bold; color: #1e293b; }
        table.meta-table td.m-colon { width: 3%; text-align: center; }
        table.data-table {
            width: 100%;
            border-collapse: collapse;
            margin: 4px 0 10px;
            font-size: 8pt;
        }
        table.data-table th {
            background: #1e3a5f;
            color: #ffffff;
            border: 1px solid #1e3a5f;
            padding: 4px 5px;
            text-align: left;
            font-weight: bold;
        }
        table.data-table td {
            border: 1px solid #cbd5e1;
            padding: 4px 5px;
            vertical-align: top;
        }
        table.data-table tr:nth-child(even) td { background: #f8fafc; }
        .badge-hadir { color: #15803d; font-weight: bold; }
        .badge-izin { color: #b45309; font-weight: bold; }
        .badge-absen { color: #b91c1c; font-weight: bold; }
        .prose-box {
            border: 1px solid #e2e8f0;
            background: #ffffff;
            padding: 7px 10px;
            margin-bottom: 8px;
        }
        .prose-box p {
            margin: 0 0 6px;
            text-align: justify;
        }
        .prose-box p:last-child { margin-bottom: 0; }
        .sig-wrapper { page-break-inside: avoid; margin-top: 14px; }
        table.sig-table { width: 100%; border-collapse: collapse; }
        table.sig-table td { width: 50%; text-align: center; vertical-align: top; padding: 4px 10px; }
        .sig-role-top { font-size: 8.5pt; font-weight: bold; margin-bottom: 2px; }
        .sig-sub { font-size: 7.8pt; color: #475569; margin-bottom: 28px; }
        .sig-electronic { font-size: 7.2pt; font-style: italic; color: #334155; margin: -22px 0 8px; }
        .sig-name { font-size: 9pt; font-weight: bold; text-decoration: underline; }
        .sig-jabatan { font-size: 7.8pt; color: #334155; }
        .ref-pill {
            background: #eff6ff;
            border: 1px solid #bfdbfe;
            color: #1e40af;
            padding: 4px 8px;
            font-size: 8pt;
            margin-bottom: 8px;
        }
    </style>
</head>
<body>
    @if($isDraft)
        <div class="draft-watermark">DRAFT &mdash; NOTULENSI RAPAT</div>
        <div class="draft-banner">
            [DRAFT NOTULENSI &mdash; BELUM DIFINALISASI &amp; BELUM BERSEGEL QR SHA-256] &bull; Status Rapat: {{ $rapat->status }}
        </div>
    @endif

    <!-- KOP DINAS RESMI BAWASLU KOTA CIMAHI -->
    <table class="kop-table">
        <tr>
            <td class="kop-logo">
                @if(!empty($logoSrc))
                    <img src="{{ $logoSrc }}" alt="Logo Bawaslu Kota Cimahi" height="62">
                @endif
            </td>
            <td class="kop-text">
                <div class="kop-instansi">BADAN PENGAWAS PEMILIHAN UMUM</div>
                <div class="kop-sub">KOTA CIMAHI</div>
                <div class="kop-alamat">Jl. Babakan No. 37 RT 03 RW 04, Kel. Cimahi, Kec. Cimahi Tengah, Kota Cimahi, Jawa Barat 40525</div>
                <div class="kop-kontak">Laman: cimahi.bawaslu.go.id | Pos-el: set.cimahi@bawaslu.go.id | Telp. (022) 20665752</div>
            </td>
        </tr>
    </table>
    <div class="kop-line"></div>

    <div class="doc-heading">
        <div class="doc-title">NOTULENSI &amp; DAFTAR HADIR RAPAT DINAS</div>
        <div class="doc-sub">Nomor Dokumen: <strong>{{ $nomorNotulensiDisplay }}</strong></div>
    </div>

    @if($rapat->disposisi || $rapat->suratUndangan)
        <div class="ref-pill">
            @if($rapat->disposisi)
                <strong>Rujukan Disposisi Surat Masuk:</strong>
                {{ $rapat->disposisi->arsip?->no_surat ?? '-' }} &mdash; {{ $rapat->disposisi->arsip?->perihal ?? '' }}
                @if($rapat->suratUndangan)<br>@endif
            @endif
            @if($rapat->suratUndangan)
                <strong>Rujukan Surat Undangan Resmi:</strong>
                {{ $rapat->suratUndangan->nomor_surat_resmi ?? '[Draft Undangan]' }} &mdash; {{ $rapat->suratUndangan->perihal }}
            @endif
        </div>
    @endif

    <!-- I. METADATA RAPAT -->
    <div class="section-title">I. Informasi Penyelenggaraan Rapat</div>
    <table class="meta-table">
        <tr>
            <td class="m-key">Judul / Agenda Rapat</td>
            <td class="m-colon">:</td>
            <td><strong>{{ $rapat->judul_rapat }}</strong></td>
        </tr>
        <tr>
            <td class="m-key">Kategori / Sifat</td>
            <td class="m-colon">:</td>
            <td>{{ $rapat->getKategoriLabel() }} &bull; Sifat: <strong>{{ $rapat->sifat }}</strong></td>
        </tr>
        <tr>
            <td class="m-key">Hari / Tanggal</td>
            <td class="m-colon">:</td>
            <td>{{ $hariTanggalIndo }}</td>
        </tr>
        <tr>
            <td class="m-key">Waktu Pelaksanaan</td>
            <td class="m-colon">:</td>
            <td>{{ $waktuLabel }}</td>
        </tr>
        <tr>
            <td class="m-key">Lokasi / Tempat</td>
            <td class="m-colon">:</td>
            <td>
                {{ $rapat->lokasi }}
                @if(!empty($rapat->tautan_daring))
                    <br><small style="color: #475569;">Tautan Daring: {{ $rapat->tautan_daring }}</small>
                @endif
            </td>
        </tr>
        <tr>
            <td class="m-key">Divisi Penyelenggara</td>
            <td class="m-colon">:</td>
            <td>{{ $rapat->divisi?->nama_divisi ?? 'Sekretariat Bawaslu Kota Cimahi' }}</td>
        </tr>
        <tr>
            <td class="m-key">Pimpinan / Notulis</td>
            <td class="m-colon">:</td>
            <td>Pimpinan: <strong>{{ $pimpinanNama }}</strong> &bull; Notulis: <strong>{{ $notulisNama }}</strong></td>
        </tr>
    </table>

    <!-- II. DAFTAR HADIR PESERTA -->
    <div class="section-title">II. Daftar Hadir Peserta ({{ $hadirCount }} Hadir dari {{ $totalPeserta }} Terdaftar)</div>
    <table class="data-table">
        <thead>
            <tr>
                <th style="width: 6%; text-align: center;">No</th>
                <th style="width: 28%;">Nama Peserta</th>
                <th style="width: 24%;">Jabatan / Instansi</th>
                <th style="width: 14%;">Peran</th>
                <th style="width: 13%;">Kehadiran</th>
                <th style="width: 15%;">Waktu Hadir</th>
            </tr>
        </thead>
        <tbody>
            @forelse($pesertaRows as $idx => $p)
                <tr>
                    <td style="text-align: center;">{{ $idx + 1 }}</td>
                    <td><strong>{{ $p['nama'] }}</strong></td>
                    <td>{{ $p['jabatan'] }}<br><span style="color:#64748b;font-size:7.2pt;">{{ $p['instansi'] }}</span></td>
                    <td>{{ $p['peran'] }}</td>
                    <td>
                        <span class="{{ $p['status_code'] === 'HADIR' ? 'badge-hadir' : ($p['status_code'] === 'IZIN' ? 'badge-izin' : 'badge-absen') }}">
                            {{ $p['status'] }}
                        </span>
                    </td>
                    <td>{{ $p['waktu_hadir'] }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="6" style="text-align: center; color: #64748b;">Belum ada peserta tercatat.</td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <!-- III. RINGKASAN PEMBAHASAN -->
    <div class="section-title">III. Ringkasan Jalannya Pembahasan</div>
    <div class="prose-box">
        @foreach($ringkasanParagraf as $p)
            <p>{{ $p }}</p>
        @endforeach
    </div>

    <!-- IV. KEPUTUSAN RAPAT -->
    <div class="section-title">IV. Keputusan &amp; Kesimpulan Rapat</div>
    <div class="prose-box">
        @foreach($keputusanParagraf as $p)
            <p>{{ $p }}</p>
        @endforeach
        @if(!empty($notulensi?->catatan_tambahan))
            <p style="margin-top: 6px; padding-top: 5px; border-top: 0.5px dashed #cbd5e1; color: #334155;">
                <strong>Catatan Tambahan:</strong> {{ $notulensi->catatan_tambahan }}
            </p>
        @endif
    </div>

    <!-- V. MATRIKS TINDAK LANJUT (ACTION ITEMS) -->
    <div class="section-title">V. Matriks Tindak Lanjut (Action Item Tracker)</div>
    <table class="data-table">
        <thead>
            <tr>
                <th style="width: 6%; text-align: center;">No</th>
                <th style="width: 38%;">Uraian Tugas / Tindak Lanjut</th>
                <th style="width: 22%;">Penanggung Jawab (PIC)</th>
                <th style="width: 14%;">Batas Waktu</th>
                <th style="width: 20%;">Status &amp; Hasil</th>
            </tr>
        </thead>
        <tbody>
            @forelse($actionRows as $idx => $a)
                <tr>
                    <td style="text-align: center;">{{ $idx + 1 }}</td>
                    <td>{{ $a['uraian'] }}</td>
                    <td><strong>{{ $a['pic'] }}</strong><br><span style="color:#64748b;font-size:7.2pt;">{{ $a['pic_role'] }}</span></td>
                    <td>{{ $a['batas_waktu'] }}</td>
                    <td>
                        <strong>{{ $a['status'] }}</strong>
                        @if($a['catatan'] !== '-')
                            <br><span style="color:#475569;font-size:7.2pt;">{{ $a['catatan'] }}</span>
                        @endif
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="5" style="text-align: center; color: #64748b;">Tidak ada action item tindak lanjut yang ditetapkan.</td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <!-- BLOK TANDA TANGAN PIMPINAN RAPAT & NOTULIS -->
    <div class="sig-wrapper">
        <div style="text-align: right; font-size: 8.4pt; margin-bottom: 6px;">
            Cimahi, {{ $tanggalCetakIndo }}
        </div>
        <table class="sig-table">
            <tr>
                <td>
                    <div class="sig-role-top">Mengetahui / Mengesahkan,</div>
                    <div class="sig-sub">Pimpinan Rapat</div>
                    @if(!$isDraft && !empty($finalizedAtIndo))
                        <div class="sig-electronic">
                            Disahkan secara elektronik oleh {{ $finalizerName }}<br>
                            {{ $finalizedAtIndo }}
                        </div>
                    @endif
                    <div class="sig-name">{{ $pimpinanNama }}</div>
                    <div class="sig-jabatan">{{ $pimpinanJabatan }}</div>
                </td>
                <td>
                    <div class="sig-role-top">Disusun Oleh,</div>
                    <div class="sig-sub">Notulis Rapat</div>
                    @if(!$isDraft && !empty($finalizedAtIndo))
                        <div class="sig-electronic">
                            Tercatat &amp; terkunci di E-Arsip Bawaslu<br>
                            {{ $finalizedAtIndo }}
                        </div>
                    @endif
                    <div class="sig-name">{{ $notulisNama }}</div>
                    <div class="sig-jabatan">{{ $notulisJabatan }}</div>
                </td>
            </tr>
        </table>
    </div>
</body>
</html>
