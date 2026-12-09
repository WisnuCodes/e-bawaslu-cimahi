<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>{{ $draft->getJenisNaskahLabel() }} — {{ $nomorSuratDisplay }}</title>
    <style>
        /* Margin bawah 3.6cm dicadangkan khusus agar segel QR-Code SHA-256 FPDI (34mm) tidak menimpa isi/tanda tangan */
        @page {
            margin: 1.25cm 1.7cm 3.6cm 1.8cm;
        }
        body {
            font-family: 'DejaVu Sans', Helvetica, Arial, sans-serif;
            font-size: 9.2pt;
            color: #0f172a;
            line-height: 1.42;
        }

        /* Watermark diagonal transparan khusus saat status masih DRAFT / belum terbit */
        .draft-watermark {
            position: fixed;
            top: 40%;
            left: 8%;
            width: 84%;
            text-align: center;
            font-size: 26pt;
            font-weight: bold;
            color: rgba(185, 28, 28, 0.14);
            transform: rotate(-30deg);
            z-index: -10;
            letter-spacing: 2px;
        }
        .draft-banner {
            background: #fef2f2;
            border: 1px dashed #dc2626;
            color: #991b1b;
            text-align: center;
            font-size: 8pt;
            font-weight: bold;
            padding: 5px 8px;
            margin-bottom: 10px;
            letter-spacing: 0.4px;
        }

        /* Kop Dinas Resmi Bawaslu Kota Cimahi (Perbawaslu No. 11/2020) */
        .kop-table {
            width: 100%;
            border-collapse: collapse;
        }
        .kop-table td {
            vertical-align: middle;
            padding: 0;
        }
        .kop-logo {
            width: 72px;
            text-align: left;
        }
        .kop-text {
            text-align: center;
            padding-right: 14px;
        }
        .kop-instansi {
            font-size: 13pt;
            font-weight: bold;
            letter-spacing: 0.4px;
            color: #0f172a;
        }
        .kop-sub {
            font-size: 10.5pt;
            font-weight: bold;
            color: #1e293b;
            margin-top: 1px;
        }
        .kop-alamat {
            font-size: 8pt;
            color: #334155;
            margin-top: 2px;
        }
        .kop-kontak {
            font-size: 7.5pt;
            color: #475569;
        }
        .kop-line {
            border-top: 2.4px solid #0f172a;
            border-bottom: 0.8px solid #0f172a;
            height: 2px;
            margin: 6px 0 14px;
        }

        /* Header Surat Standar (Balasan / Undangan) */
        table.surat-header {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 12px;
            font-size: 9.5pt;
        }
        table.surat-header td {
            vertical-align: top;
            padding: 1.5px 2px;
        }
        .label-col { width: 15%; }
        .colon-col { width: 3%; text-align: center; }
        .val-col { width: 52%; }
        .date-col { width: 30%; text-align: right; }

        /* Judul Terpusat (Surat Tugas / Nota Dinas) */
        .center-heading {
            text-align: center;
            margin: 6px 0 14px;
        }
        .center-title {
            font-size: 12.5pt;
            font-weight: bold;
            letter-spacing: 1px;
            text-transform: uppercase;
            text-decoration: underline;
            color: #0f172a;
        }
        .center-nomor {
            font-size: 9.5pt;
            margin-top: 3px;
            color: #1e293b;
        }

        /* Blok Tujuan Surat */
        .tujuan-block {
            margin: 8px 0 14px;
            font-size: 9.6pt;
        }
        .tujuan-block .yth {
            font-weight: bold;
        }

        /* Nota Dinas Header Grid */
        table.nota-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 10px;
            font-size: 9.5pt;
        }
        table.nota-table td {
            padding: 2px 3px;
            vertical-align: top;
        }
        .nota-divider {
            border-top: 1.4px solid #0f172a;
            margin: 6px 0 14px;
        }

        /* Paragraf Isi Naskah */
        .isi-surat p {
            margin: 0 0 9px;
            text-align: justify;
            text-indent: 24px;
        }
        .isi-surat.no-indent p {
            text-indent: 0;
        }

        /* Kotak Rujukan Surat Masuk */
        .rujukan-box {
            background: #f8fafc;
            border-left: 3px solid #1e3a5f;
            padding: 6px 10px;
            margin: 0 0 12px;
            font-size: 8.8pt;
            color: #334155;
        }

        /* Kotak Jadwal Acara Undangan */
        table.agenda-table {
            width: 92%;
            margin: 10px auto 14px;
            border-collapse: collapse;
            background: #f8fafc;
            border: 1px solid #cbd5e1;
            font-size: 9.3pt;
        }
        table.agenda-table td {
            padding: 5px 8px;
            vertical-align: top;
            border-bottom: 0.5px solid #e2e8f0;
        }
        table.agenda-table td.ag-label {
            width: 28%;
            font-weight: bold;
            color: #1e293b;
        }
        table.agenda-table td.ag-colon {
            width: 4%;
            text-align: center;
        }

        /* Tabel Surat Tugas */
        table.st-section {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 10px;
            font-size: 9.4pt;
        }
        table.st-section td {
            vertical-align: top;
            padding: 3px 4px;
        }
        table.st-section td.st-key {
            width: 18%;
            font-weight: bold;
        }
        table.st-section td.st-colon {
            width: 3%;
            text-align: center;
        }
        .st-memberi-tugas {
            text-align: center;
            font-weight: bold;
            letter-spacing: 0.8px;
            margin: 10px 0 8px;
            font-size: 10pt;
        }
        table.pegawai-table {
            width: 100%;
            border-collapse: collapse;
            margin: 4px 0 10px;
            font-size: 8.8pt;
        }
        table.pegawai-table th {
            background: #f1f5f9;
            border: 1px solid #475569;
            padding: 4px 6px;
            text-align: left;
            font-weight: bold;
        }
        table.pegawai-table td {
            border: 1px solid #64748b;
            padding: 4px 6px;
            vertical-align: top;
        }

        /* Blok Tanda Tangan & Paraf Hierarki */
        .signature-wrapper {
            page-break-inside: avoid;
            margin-top: 12px;
        }
        table.sig-layout {
            width: 100%;
            border-collapse: collapse;
        }
        table.sig-layout td {
            vertical-align: top;
        }
        .paraf-box {
            width: 48%;
            padding-right: 12px;
        }
        .ttd-box {
            width: 52%;
            text-align: center;
        }
        .ttd-kota {
            font-size: 9pt;
            margin-bottom: 2px;
        }
        .ttd-jabatan {
            font-size: 9.2pt;
            font-weight: bold;
            margin-bottom: 30px;
        }
        .ttd-electronic-note {
            font-size: 7.3pt;
            font-style: italic;
            color: #475569;
            margin: -24px 0 10px;
        }
        .ttd-nama {
            font-size: 9.8pt;
            font-weight: bold;
            text-decoration: underline;
        }
        .ttd-role-sub {
            font-size: 8.2pt;
            color: #334155;
        }

        /* Mini tabel jejak paraf hierarki */
        table.paraf-mini {
            width: 100%;
            border-collapse: collapse;
            font-size: 7.3pt;
            margin-top: 6px;
        }
        table.paraf-mini th {
            background: #f1f5f9;
            border: 1px solid #94a3b8;
            padding: 3px 5px;
            text-align: left;
            color: #1e293b;
        }
        table.paraf-mini td {
            border: 1px solid #cbd5e1;
            padding: 3px 5px;
            color: #334155;
        }

        /* Tembusan */
        .tembusan-block {
            margin-top: 14px;
            font-size: 8.5pt;
            color: #1e293b;
            page-break-inside: avoid;
        }
        .tembusan-title {
            font-weight: bold;
            text-decoration: underline;
            margin-bottom: 3px;
        }
        .tembusan-block p {
            margin: 1px 0;
        }
    </style>
</head>
<body>
    @if($isDraft)
        <div class="draft-watermark">DRAFT &mdash; BELUM RESMI</div>
        <div class="draft-banner">
            [DRAFT &mdash; BELUM BERNOMOR RESMI] &bull; Status: {{ str_replace('_', ' ', $draft->status) }} &bull; Versi v{{ $draft->versi_revisi }} &bull; Klasifikasi: {{ $draft->klasifikasi?->kode ?? '-' }}
        </div>
    @endif

    <!-- KOP SURAT RESMI BAWASLU KOTA CIMAHI -->
    <table class="kop-table">
        <tr>
            <td class="kop-logo">
                @if(!empty($logoSrc))
                    <img src="{{ $logoSrc }}" alt="Logo Bawaslu Kota Cimahi" height="66">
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

    @if($draft->jenis_naskah === 'SURAT_TUGAS')
        <!-- TEMPLATE 1: SURAT TUGAS -->
        <div class="center-heading">
            <div class="center-title">SURAT TUGAS</div>
            <div class="center-nomor">Nomor: <strong>{{ $nomorSuratDisplay }}</strong></div>
        </div>

        <table class="st-section">
            <tr>
                <td class="st-key">Dasar</td>
                <td class="st-colon">:</td>
                <td>
                    {{ $meta['dasar_tugas'] ?? 'Undang-Undang Nomor 7 Tahun 2017 tentang Pemilihan Umum dan Program Kerja Pengawasan Bawaslu Kota Cimahi.' }}
                </td>
            </tr>
        </table>

        <div class="st-memberi-tugas">MEMBERI TUGAS</div>

        <table class="st-section">
            <tr>
                <td class="st-key">Kepada</td>
                <td class="st-colon">:</td>
                <td>
                    <strong>{{ $draft->tujuan_penerima }}</strong>
                    @if(!empty($meta['daftar_pegawai_ditugaskan']) && is_array($meta['daftar_pegawai_ditugaskan']))
                        <table class="pegawai-table">
                            <thead>
                                <tr>
                                    <th style="width: 8%; text-align: center;">No.</th>
                                    <th style="width: 44%;">Nama Pegawai / Pejabat</th>
                                    <th style="width: 30%;">Jabatan / Divisi</th>
                                    <th style="width: 18%;">NIP / Keterangan</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($meta['daftar_pegawai_ditugaskan'] as $idx => $peg)
                                    <tr>
                                        <td style="text-align: center;">{{ $idx + 1 }}</td>
                                        <td><strong>{{ $peg['nama'] ?? '-' }}</strong></td>
                                        <td>{{ $peg['jabatan'] ?? '-' }}</td>
                                        <td>{{ $peg['nip'] ?? '-' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    @endif
                </td>
            </tr>
            <tr>
                <td class="st-key">Untuk</td>
                <td class="st-colon">:</td>
                <td>
                    <div class="isi-surat no-indent">
                        @foreach($paragrafList as $p)
                            <p>{{ $p }}</p>
                        @endforeach
                    </div>
                </td>
            </tr>
            @if(!empty($meta['tanggal_mulai_indo']) || !empty($meta['lokasi_tugas']))
                <tr>
                    <td class="st-key">Pelaksanaan</td>
                    <td class="st-colon">:</td>
                    <td>
                        @if(!empty($meta['tanggal_mulai_indo']))
                            Tanggal: <strong>{{ $meta['tanggal_mulai_indo'] }}</strong>
                            @if(!empty($meta['tanggal_selesai_indo']) && $meta['tanggal_selesai_indo'] !== $meta['tanggal_mulai_indo'])
                                s.d. <strong>{{ $meta['tanggal_selesai_indo'] }}</strong>
                            @endif
                            <br>
                        @endif
                        @if(!empty($meta['lokasi_tugas']))
                            Lokasi: <strong>{{ $meta['lokasi_tugas'] }}</strong>
                        @endif
                    </td>
                </tr>
            @endif
        </table>

        <p style="margin-top: 8px; text-align: justify;">
            Demikian surat tugas ini dibuat untuk dilaksanakan dengan penuh tanggung jawab dan melaporkan hasilnya kepada Ketua Bawaslu Kota Cimahi.
        </p>

    @elseif($draft->jenis_naskah === 'NOTA_DINAS')
        <!-- TEMPLATE 2: NOTA DINAS INTERNAL -->
        <div class="center-heading">
            <div class="center-title">NOTA DINAS</div>
            <div class="center-nomor">Nomor: <strong>{{ $nomorSuratDisplay }}</strong></div>
        </div>

        <table class="nota-table">
            <tr>
                <td class="label-col">Kepada Yth.</td>
                <td class="colon-col">:</td>
                <td><strong>{{ $draft->tujuan_penerima }}</strong></td>
            </tr>
            <tr>
                <td class="label-col">Dari</td>
                <td class="colon-col">:</td>
                <td>{{ $draft->divisi?->nama_divisi ?? 'Sekretariat Bawaslu Kota Cimahi' }}</td>
            </tr>
            <tr>
                <td class="label-col">Tanggal</td>
                <td class="colon-col">:</td>
                <td>{{ $tanggalSuratIndo }}</td>
            </tr>
            <tr>
                <td class="label-col">Sifat</td>
                <td class="colon-col">:</td>
                <td>{{ $sifatLabel }}</td>
            </tr>
            <tr>
                <td class="label-col">Lampiran</td>
                <td class="colon-col">:</td>
                <td>{{ $draft->lampiran ?: '-' }}</td>
            </tr>
            <tr>
                <td class="label-col">Hal</td>
                <td class="colon-col">:</td>
                <td><strong>{{ $draft->perihal }}</strong></td>
            </tr>
        </table>
        <div class="nota-divider"></div>

        <div class="isi-surat">
            @foreach($paragrafList as $p)
                <p>{{ $p }}</p>
            @endforeach
        </div>

    @else
        <!-- TEMPLATE 3 & 4: SURAT BALASAN / SURAT DINAS & SURAT UNDANGAN -->
        <table class="surat-header">
            <tr>
                <td class="label-col">Nomor</td>
                <td class="colon-col">:</td>
                <td class="val-col"><strong>{{ $nomorSuratDisplay }}</strong></td>
                <td class="date-col">Cimahi, {{ $tanggalSuratIndo }}</td>
            </tr>
            <tr>
                <td class="label-col">Sifat</td>
                <td class="colon-col">:</td>
                <td class="val-col">{{ $sifatLabel }}</td>
                <td class="date-col"></td>
            </tr>
            <tr>
                <td class="label-col">Lampiran</td>
                <td class="colon-col">:</td>
                <td class="val-col">{{ $draft->lampiran ?: '-' }}</td>
                <td class="date-col"></td>
            </tr>
            <tr>
                <td class="label-col">Hal</td>
                <td class="colon-col">:</td>
                <td class="val-col" colspan="2"><strong>{{ $draft->perihal }}</strong></td>
            </tr>
        </table>

        <div class="tujuan-block">
            <div class="yth">Kepada Yth.</div>
            <div><strong>{{ $draft->tujuan_penerima }}</strong></div>
            @if(!empty($draft->alamat_tujuan))
                <div>{{ $draft->alamat_tujuan }}</div>
            @else
                <div>di Tempat</div>
            @endif
        </div>

        @if($draft->jenis_naskah === 'SURAT_BALASAN' && (!empty($meta['nomor_surat_rujukan']) || !empty($meta['tanggal_surat_rujukan_indo'])))
            <div class="rujukan-box">
                <strong>Rujukan Surat Masuk:</strong>
                Nomor {{ $meta['nomor_surat_rujukan'] ?? '-' }}
                @if(!empty($meta['tanggal_surat_rujukan_indo']))
                    tanggal {{ $meta['tanggal_surat_rujukan_indo'] }}
                @endif
            </div>
        @endif

        <div class="isi-surat">
            @foreach($paragrafList as $idx => $p)
                <p>{{ $p }}</p>
                @if($draft->jenis_naskah === 'SURAT_UNDANGAN' && $idx === 0 && (!empty($meta['hari_tanggal_indo']) || !empty($meta['tempat']) || !empty($meta['acara'])))
                    <table class="agenda-table">
                        @if(!empty($meta['hari_tanggal_indo']))
                            <tr>
                                <td class="ag-label">Hari / Tanggal</td>
                                <td class="ag-colon">:</td>
                                <td><strong>{{ $meta['hari_tanggal_indo'] }}</strong></td>
                            </tr>
                        @endif
                        @if(!empty($meta['waktu_mulai']))
                            <tr>
                                <td class="ag-label">Waktu</td>
                                <td class="ag-colon">:</td>
                                <td>
                                    {{ $meta['waktu_mulai'] }}
                                    @if(!empty($meta['waktu_selesai']))
                                        s.d. {{ $meta['waktu_selesai'] }}
                                    @endif
                                    WIB
                                </td>
                            </tr>
                        @endif
                        @if(!empty($meta['tempat']))
                            <tr>
                                <td class="ag-label">Tempat</td>
                                <td class="ag-colon">:</td>
                                <td>{{ $meta['tempat'] }}</td>
                            </tr>
                        @endif
                        @if(!empty($meta['acara']))
                            <tr>
                                <td class="ag-label">Acara / Agenda</td>
                                <td class="ag-colon">:</td>
                                <td><strong>{{ $meta['acara'] }}</strong></td>
                            </tr>
                        @endif
                    </table>
                @endif
            @endforeach
        </div>
    @endif

    <!-- BLOK TANDA TANGAN & RINGKASAN PARAF HIERARKI -->
    <div class="signature-wrapper">
        <table class="sig-layout">
            <tr>
                <td class="paraf-box">
                    @if(!empty($parafSummary))
                        <table class="paraf-mini">
                            <thead>
                                <tr>
                                    <th colspan="2">Verifikasi Paraf Hierarki Digital</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($parafSummary as $pf)
                                    <tr>
                                        <td style="width: 44%;"><strong>{{ $pf['tahap'] }}</strong></td>
                                        <td>
                                            {{ $pf['nama'] }}<br>
                                            <span style="color: #64748b;">{{ $pf['waktu'] }}</span>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    @endif
                </td>
                <td class="ttd-box">
                    @if($draft->jenis_naskah === 'SURAT_TUGAS')
                        <div class="ttd-kota">Ditetapkan di Cimahi, {{ $tanggalSuratIndo }}</div>
                    @endif
                    <div class="ttd-jabatan">{{ $penandatanganJabatan }}</div>
                    @if(!$isDraft)
                        <div class="ttd-electronic-note">
                            Ditandatangani &amp; disahkan secara elektronik<br>
                            {{ $publishedAtIndo }}
                        </div>
                    @endif
                    <div class="ttd-nama">{{ $penandatanganNama }}</div>
                    <div class="ttd-role-sub">Badan Pengawas Pemilihan Umum Kota Cimahi</div>
                </td>
            </tr>
        </table>
    </div>

    @if(!empty($tembusanList))
        <div class="tembusan-block">
            <div class="tembusan-title">Tembusan:</div>
            @foreach($tembusanList as $line)
                <p>{{ $line }}</p>
            @endforeach
        </div>
    @endif
</body>
</html>
