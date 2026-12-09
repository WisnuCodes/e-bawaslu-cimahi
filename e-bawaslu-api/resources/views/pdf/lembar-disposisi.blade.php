<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Lembar Disposisi Resmi — {{ $dokumen->no_surat }}</title>
    <style>
        @page {
            margin: 1.4cm 1.4cm 1.5cm 1.4cm;
        }
        body {
            font-family: 'DejaVu Sans', Helvetica, Arial, sans-serif;
            font-size: 9pt;
            color: #0f172a;
            line-height: 1.38;
        }

        /* Kop Dinas Resmi Bawaslu Kota Cimahi */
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
            padding-right: 12px;
        }
        .kop-instansi {
            font-size: 12.5pt;
            font-weight: bold;
            letter-spacing: 0.4px;
            color: #0f172a;
        }
        .kop-sub {
            font-size: 10pt;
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
            border-top: 2.2px solid #0f172a;
            border-bottom: 0.8px solid #0f172a;
            height: 2px;
            margin: 6px 0 12px;
        }

        /* Judul Lembar Disposisi */
        .doc-title-box {
            text-align: center;
            margin-bottom: 10px;
        }
        .doc-title {
            font-size: 12.5pt;
            font-weight: bold;
            letter-spacing: 1px;
            text-transform: uppercase;
            color: #0f172a;
        }
        .doc-subtitle {
            font-size: 8pt;
            color: #475569;
            margin-top: 2px;
        }

        /* Kotak Metadata Surat Masuk */
        table.meta-grid {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 12px;
            font-size: 8.8pt;
        }
        table.meta-grid td {
            border: 1px solid #334155;
            padding: 5px 7px;
            vertical-align: top;
        }
        .meta-label {
            font-size: 7.5pt;
            text-transform: uppercase;
            color: #475569;
            font-weight: bold;
            display: block;
            margin-bottom: 2px;
        }
        .meta-value {
            font-size: 9pt;
            font-weight: 600;
            color: #0f172a;
        }

        /* Penanda Sifat Urgensi */
        .sifat-row {
            margin-top: 3px;
        }
        .sifat-box {
            display: inline-block;
            padding: 2px 6px;
            margin-right: 4px;
            border: 1px solid #64748b;
            font-size: 7.5pt;
            font-weight: bold;
            border-radius: 2px;
            color: #475569;
            background: #f8fafc;
        }
        .sifat-box.active {
            background: #0f172a;
            color: #ffffff;
            border-color: #0f172a;
        }
        .sifat-box.active-urgent {
            background: #b91c1c;
            color: #ffffff;
            border-color: #b91c1c;
        }
        .sifat-box.active-rahasia {
            background: #6b21a8;
            color: #ffffff;
            border-color: #6b21a8;
        }

        /* Heading Bagian */
        .section-title {
            font-size: 9.5pt;
            font-weight: bold;
            text-transform: uppercase;
            color: #0f172a;
            background: #f1f5f9;
            border: 1px solid #334155;
            border-bottom: none;
            padding: 5px 8px;
            letter-spacing: 0.4px;
        }

        /* Tabel Rantai Disposisi */
        table.chain-table {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
            word-wrap: break-word;
            margin-bottom: 12px;
            font-size: 8pt;
        }
        table.chain-table th {
            background: #e2e8f0;
            color: #0f172a;
            font-weight: bold;
            border: 1px solid #334155;
            padding: 5px 5px;
            text-align: center;
            font-size: 8pt;
        }
        table.chain-table td {
            border: 1px solid #475569;
            padding: 5px 6px;
            vertical-align: top;
        }
        .badge {
            display: inline-block;
            padding: 1.5px 5px;
            font-size: 7pt;
            font-weight: bold;
            border-radius: 2px;
            text-transform: uppercase;
        }
        .badge-pending { background: #fef3c7; color: #92400e; border: 0.5px solid #d97706; }
        .badge-read { background: #e0f2fe; color: #0369a1; border: 0.5px solid #0284c7; }
        .badge-in_progress { background: #ede9fe; color: #5b21b6; border: 0.5px solid #7c3aed; }
        .badge-completed { background: #dcfce7; color: #166534; border: 0.5px solid #16a34a; }
        .badge-cancelled { background: #fee2e2; color: #991b1b; border: 0.5px solid #dc2626; }

        .small-muted {
            font-size: 7.5pt;
            color: #475569;
        }

        /* Tabel Audit Trail Ringkas */
        table.log-table {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
            word-wrap: break-word;
            margin-bottom: 14px;
            font-size: 7.6pt;
        }
        table.log-table th {
            background: #f1f5f9;
            border: 1px solid #475569;
            padding: 4px 5px;
            text-align: left;
            font-size: 7.5pt;
        }
        table.log-table td {
            border: 1px solid #94a3b8;
            padding: 4px 5px;
            vertical-align: top;
        }

        /* Panel Pengesahan & QR Verifikasi */
        .seal-wrapper {
            page-break-inside: avoid;
            margin-top: 8px;
        }
        table.seal-table {
            width: 100%;
            border-collapse: collapse;
            border: 1px solid #334155;
            background: #f8fafc;
        }
        table.seal-table td {
            padding: 8px 10px;
            vertical-align: middle;
        }
        .qr-cell {
            width: 96px;
            text-align: center;
            border-right: 1px dashed #94a3b8;
            background: #ffffff;
        }
        .seal-heading {
            font-size: 8.5pt;
            font-weight: bold;
            color: #0f172a;
            text-transform: uppercase;
            margin-bottom: 3px;
        }
        .seal-meta {
            font-size: 7.6pt;
            color: #334155;
            line-height: 1.45;
        }
        .mono {
            font-family: 'DejaVu Sans Mono', 'Courier New', Courier, monospace;
            font-size: 7pt;
            color: #0f172a;
            word-break: break-all;
        }

        .page-footer {
            position: fixed;
            bottom: -0.9cm;
            left: 0;
            right: 0;
            font-size: 7pt;
            color: #64748b;
            border-top: 0.5px solid #cbd5e1;
            padding-top: 3px;
            text-align: right;
        }
    </style>
</head>
<body>
    <!-- KOP SURAT RESMI BAWASLU KOTA CIMAHI -->
    <table class="kop-table">
        <tr>
            <td class="kop-logo">
                @if(!empty($logoSrc))
                    <img src="{{ $logoSrc }}" alt="Logo Bawaslu" height="68">
                @endif
            </td>
            <td class="kop-text">
                <div class="kop-instansi">BADAN PENGAWAS PEMILIHAN UMUM KOTA CIMAHI</div>
                <div class="kop-sub">SEKRETARIAT BAWASLU KOTA CIMAHI</div>
                <div class="kop-alamat">Jl. Babakan No. 37 RT 03 RW 04, Kel. Cimahi, Kec. Cimahi Tengah, Kota Cimahi, Jawa Barat 40525</div>
                <div class="kop-kontak">Laman: cimahi.bawaslu.go.id | Pos-el: set.cimahi@bawaslu.go.id | Telp. (022) 20665752</div>
            </td>
        </tr>
    </table>
    <div class="kop-line"></div>

    <!-- JUDUL DOKUMEN -->
    <div class="doc-title-box">
        <div class="doc-title">LEMBAR DISPOSISI RESMI</div>
        <div class="doc-subtitle">Sistem Bawaslu e-Office Kota Cimahi &bull; Dicetak pada {{ $printedAt }}</div>
    </div>

    <!-- METADATA SURAT MASUK -->
    <table class="meta-grid">
        <tr>
            <td style="width: 50%;">
                <span class="meta-label">Nomor Surat Masuk</span>
                <span class="meta-value">{{ $dokumen->no_surat ?: '-' }}</span>
            </td>
            <td style="width: 50%;">
                <span class="meta-label">Tanggal Surat / Tanggal Diterima</span>
                <span class="meta-value">{{ $tglSuratIndo }} / {{ $tglArsipIndo }}</span>
            </td>
        </tr>
        <tr>
            <td>
                <span class="meta-label">Asal / Pengirim Surat</span>
                <span class="meta-value">{{ $dokumen->pengirim ?: 'Sekretariat / Internal Bawaslu' }}</span>
            </td>
            <td>
                <span class="meta-label">Divisi Pengelola &amp; Klasifikasi</span>
                <span class="meta-value">{{ $dokumen->divisi?->nama_divisi ?: '-' }} ({{ $dokumen->klasifikasi ?: 'Biasa' }})</span>
            </td>
        </tr>
        <tr>
            <td colspan="2">
                <span class="meta-label">Perihal / Ringkasan Isi Surat</span>
                <span class="meta-value">{{ $dokumen->perihal ?: '-' }}</span>
            </td>
        </tr>
        <tr>
            <td colspan="2">
                <span class="meta-label">Sifat Urgensi Disposisi</span>
                <div class="sifat-row">
                    @foreach(['BIASA', 'PENTING', 'SEGERA', 'SANGAT_SEGERA', 'RAHASIA'] as $sifatOpt)
                        @php
                            $isActive = in_array($sifatOpt, $activeSifatList, true);
                            $activeClass = '';
                            if ($isActive) {
                                $activeClass = in_array($sifatOpt, ['SEGERA', 'SANGAT_SEGERA'], true)
                                    ? 'active-urgent'
                                    : ($sifatOpt === 'RAHASIA' ? 'active-rahasia' : 'active');
                            }
                        @endphp
                        <span class="sifat-box {{ $activeClass }}">
                            {{ $isActive ? '[V]' : '[ ]' }} {{ str_replace('_', ' ', $sifatOpt) }}
                        </span>
                    @endforeach
                </div>
            </td>
        </tr>
    </table>

    <!-- TABEL RANTAI INSTRUKSI DISPOSISI BERJENJANG -->
    <div class="section-title">I. Rantai Instruksi Disposisi Berjenjang</div>
    <table class="chain-table">
        <thead>
            <tr>
                <th style="width: 6%;">No.</th>
                <th style="width: 19%;">Dari (Pengirim)</th>
                <th style="width: 19%;">Kepada (Penerima)</th>
                <th style="width: 31%;">Instruksi &amp; Catatan Pimpinan</th>
                <th style="width: 12%;">Sifat &amp; Tenggat</th>
                <th style="width: 13%;">Status Akhir</th>
            </tr>
        </thead>
        <tbody>
            @forelse($disposisiList as $idx => $d)
                <tr>
                    <td style="text-align: center;">
                        <strong>{{ $idx + 1 }}</strong><br>
                        <span class="small-muted">{{ $d->parent_id ? 'Sub' : 'Utama' }}</span>
                    </td>
                    <td>
                        <strong>{{ $d->pengirim?->getDisplayName() ?? '-' }}</strong><br>
                        <span class="small-muted">{{ $d->pengirim?->role ?? '-' }}</span><br>
                        <span class="small-muted">{{ $d->created_at?->copy()->timezone('Asia/Jakarta')->format('d/m/Y H:i') }} WIB</span>
                    </td>
                    <td>
                        <strong>{{ $d->penerima?->getDisplayName() ?? '-' }}</strong><br>
                        <span class="small-muted">{{ $d->penerima?->role ?? '-' }}</span><br>
                        <span class="small-muted">{{ $d->penerima?->divisi?->nama_divisi ?? '' }}</span>
                    </td>
                    <td>
                        <div>{{ $d->instruksi }}</div>
                        @if(!empty($d->catatan_pimpinan))
                            <div class="small-muted" style="margin-top: 3px;"><strong>Catatan:</strong> {{ $d->catatan_pimpinan }}</div>
                        @endif
                        @if(!empty($d->laporan_tindak_lanjut))
                            <div style="margin-top: 4px; padding: 3px 5px; background: #f0fdf4; border-left: 2px solid #16a34a; font-size: 7.6pt;">
                                <strong>Tindak Lanjut:</strong> {{ $d->laporan_tindak_lanjut }}
                            </div>
                        @endif
                        @if(!empty($d->alasan_batal))
                            <div style="margin-top: 4px; padding: 3px 5px; background: #fef2f2; border-left: 2px solid #dc2626; font-size: 7.6pt;">
                                <strong>Alasan Batal:</strong> {{ $d->alasan_batal }}
                            </div>
                        @endif
                    </td>
                    <td style="text-align: center;">
                        <strong>{{ str_replace('_', ' ', $d->sifat) }}</strong><br>
                        <span class="small-muted">
                            {{ $d->batas_waktu ? $d->batas_waktu->copy()->timezone('Asia/Jakarta')->format('d/m/Y H:i') : 'Tanpa tenggat' }}
                        </span>
                    </td>
                    <td style="text-align: center;">
                        <span class="badge badge-{{ strtolower($d->status) }}">{{ $d->status }}</span>
                        @if($d->read_at)
                            <div class="small-muted" style="margin-top: 3px;">Baca: {{ $d->read_at->copy()->timezone('Asia/Jakarta')->format('d/m H:i') }}</div>
                        @endif
                        @if($d->completed_at)
                            <div class="small-muted">Selesai: {{ $d->completed_at->copy()->timezone('Asia/Jakarta')->format('d/m H:i') }}</div>
                        @endif
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="6" style="text-align: center; padding: 14px; color: #64748b;">
                        Belum terdapat instruksi disposisi yang dapat ditampilkan untuk dokumen ini.
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <!-- TABEL JEJAK AUDIT KRONOLOGIS -->
    @if(!empty($timeline))
        <div class="section-title">II. Jejak Audit Kronologis (Immutable Audit Trail)</div>
        <table class="log-table">
            <thead>
                <tr>
                    <th style="width: 19%;">Waktu (WIB)</th>
                    <th style="width: 22%;">Aktor &amp; Jabatan</th>
                    <th style="width: 18%;">Transisi Status</th>
                    <th style="width: 41%;">Keterangan Aktivitas</th>
                </tr>
            </thead>
            <tbody>
                @foreach($timeline as $log)
                    <tr>
                        <td>{{ $log['waktu'] }}</td>
                        <td>
                            <strong>{{ $log['actor_name'] }}</strong><br>
                            <span class="small-muted">{{ $log['actor_role'] }}</span>
                        </td>
                        <td>{{ $log['status_lama'] ? ($log['status_lama'] . ' -> ') : '' }}<strong>{{ $log['status_baru'] }}</strong></td>
                        <td>{{ $log['keterangan'] }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <!-- BLOK PENGESAHAN ELEKTRONIK & QR VERIFIKASI -->
    <div class="seal-wrapper">
        <table class="seal-table">
            <tr>
                <td class="qr-cell">
                    @if(!empty($qrImageSrc))
                        <img src="{{ $qrImageSrc }}" alt="QR Verifikasi Bawaslu" width="84" height="84">
                    @endif
                </td>
                <td>
                    <div class="seal-heading">Lembar Disposisi Elektronik Terverifikasi — Bawaslu Kota Cimahi</div>
                    <div class="seal-meta">
                        Dicetak oleh: <strong>{{ $printedByName }}</strong> ({{ $printedByRole }})<br>
                        Waktu Cetak &amp; Registrasi QR: <strong>{{ $printedAt }}</strong><br>
                        Token Verifikasi: <span class="mono">{{ $qrToken }}</span><br>
                        Tautan Verifikasi Publik: <span class="mono">{{ $verifyUrl }}</span><br>
                        <span class="small-muted">Pindai QR-Code di samping atau unggah berkas PDF ini pada portal verifikasi Bawaslu Kota Cimahi untuk menguji keaslian dokumen (SHA-256).</span>
                    </div>
                </td>
            </tr>
        </table>
    </div>

    <div class="page-footer">
        Lembar Disposisi Resmi Bawaslu Kota Cimahi &bull; Token: {{ $qrToken }} &bull; Dihasilkan otomatis oleh Bawaslu e-Office
    </div>
</body>
</html>
