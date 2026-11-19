<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Barryvdh\DomPDF\Facade\Pdf;
use App\Models\Presensi;
use App\Models\Worklog;
use App\Models\User;
use Carbon\Carbon;

class ReportController extends Controller
{
    // Mengekspor laporan rekapitulasi (Presensi atau Worklog) ke format PDF resmi
    public function exportPdf(Request $request)
    {
        // Validasi jenis laporan dan rentang tanggal filter
        $request->validate([
            'tipe_laporan' => 'required|in:presensi,worklog',
            'start_date' => 'required|date',
            'end_date' => 'required|date|after_or_equal:start_date'
        ]);

        $data = [];
        $title = '';

        // Ambil data presensi jika laporan yang diminta adalah rekap presensi
        if ($request->tipe_laporan === 'presensi') {
            $data = Presensi::join('users', 'presensi_wfh.user_id', '=', 'users.user_id')
                            ->select('presensi_wfh.*', 'users.username')
                            ->whereDate('timestamp_checkin', '>=', $request->start_date)
                            ->whereDate('timestamp_checkin', '<=', $request->end_date)
                            ->orderBy('timestamp_checkin', 'asc')
                            ->get();
            $title = "Laporan Rekapitulasi Presensi Pegawai";
        // Ambil data worklog jika laporan yang diminta adalah rekap aktivitas harian
        } elseif ($request->tipe_laporan === 'worklog') {
            $data = Worklog::join('users', 'daily_worklog.user_id', '=', 'users.user_id')
                           ->select('daily_worklog.*', 'users.username')
                           ->whereDate('tgl_kerja', '>=', $request->start_date)
                           ->whereDate('tgl_kerja', '<=', $request->end_date)
                           ->orderBy('tgl_kerja', 'asc')
                           ->get();
            $title = "Laporan Rekapitulasi Worklog Harian";
        }

        // Format nama bulan dalam Bahasa Indonesia untuk tanda tangan dan kop dokumen
        $bulanIndo = [
            1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
            'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'
        ];
        
        // Helper konversi tanggal standar ke format tanggal resmi Indonesia (contoh: 17 Agustus 2024)
        $formatTglIndo = function ($tglStr) use ($bulanIndo) {
            if (!$tglStr) return '-';
            $c = Carbon::parse($tglStr);
            return $c->format('d') . ' ' . $bulanIndo[(int)$c->format('m')] . ' ' . $c->format('Y');
        };

        $now = Carbon::now();
        $tanggalCetak = $now->format('d') . ' ' . $bulanIndo[(int)$now->format('m')] . ' ' . $now->format('Y');
        $startDateFormatted = $formatTglIndo($request->start_date);
        $endDateFormatted = $formatTglIndo($request->end_date);

        // Ambil identitas pejabat pimpinan (Ketua & Koordinator Sekretariat) untuk lembar pengesahan
        $ketuaUser = User::where('role', 'like', '%Ketua%')->first();
        $namaKetua = $ketuaUser ? ($ketuaUser->name ?: $ketuaUser->username) : 'FATHIR RIZKA LATIF, S.H.';

        $kasekUser = User::where('role', 'like', '%Sekretariat%')->first();
        $namaKasek = $kasekUser ? ($kasekUser->name ?: $kasekUser->username) : 'SETA DEWANUR NUGROHO, S.STP., M.Si.';

        // Load logo resmi Bawaslu Kota Cimahi ke format Base64 untuk disematkan di header PDF
        $logoPath = resource_path('images/logo-bawaslu-cimahi.png');
        if (!file_exists($logoPath)) {
            $logoPath = resource_path('images/icon_bawaslu.jpg');
        }
        $logoBase64 = file_exists($logoPath) ? base64_encode(file_get_contents($logoPath)) : '';
        $logoMime = (str_ends_with($logoPath, '.png')) ? 'image/png' : 'image/jpeg';
        $logoSrc = $logoBase64 ? "data:{$logoMime};base64,{$logoBase64}" : '';

        $titleUpper = strtoupper($title);
        $userPengunduh = strtoupper($request->user()->name ?: $request->user()->username);
        $totalData = count($data);

        // Render struktur template HTML dokumen PDF resmi
        $html = "
<!DOCTYPE html>
<html>
<head>
    <meta charset='utf-8'>
    <title>{$title}</title>
    <style>
        @page {
            margin: 1.6cm 1.5cm 1.6cm 1.5cm;
        }
        body {
            font-family: 'Helvetica Neue', Helvetica, Arial, sans-serif;
            font-size: 11px;
            color: #1e293b;
            line-height: 1.35;
            position: relative;
        }

        /* WATERMARK HALUS & PROFESIONAL */
        .watermark {
            position: fixed;
            top: 38%;
            left: 5%;
            width: 90%;
            text-align: center;
            font-size: 32px;
            font-weight: bold;
            color: rgba(148, 163, 184, 0.13);
            transform: rotate(-35deg);
            z-index: -1000;
            line-height: 1.4;
            text-transform: uppercase;
        }

        /* KOP SURAT KEDINASAN */
        .kop-table {
            width: 100%;
            border-collapse: collapse;
            border: none;
            margin-bottom: 2px;
        }
        .kop-table td {
            border: none !important;
            padding: 0;
            vertical-align: middle;
        }
        .kop-logo {
            width: 75px;
            text-align: left;
        }
        .kop-text {
            text-align: center;
            padding-left: 5px;
        }
        .kop-instansi {
            font-size: 13pt;
            font-weight: bold;
            color: #0f172a;
            letter-spacing: 0.5px;
            margin-bottom: 2px;
        }
        .kop-sub {
            font-size: 10.5pt;
            font-weight: bold;
            color: #1e293b;
            margin-bottom: 3px;
        }
        .kop-alamat {
            font-size: 8.5pt;
            color: #334155;
            line-height: 1.25;
        }
        .kop-kontak {
            font-size: 8pt;
            color: #475569;
        }
        .kop-line {
            border-top: 2px solid #0f172a;
            border-bottom: 0.8px solid #0f172a;
            height: 2px;
            margin-top: 6px;
            margin-bottom: 14px;
        }

        /* JUDUL DOKUMEN */
        .doc-header {
            text-align: center;
            margin-bottom: 12px;
        }
        .doc-title {
            font-size: 12pt;
            font-weight: bold;
            color: #0f172a;
            letter-spacing: 0.5px;
            margin-bottom: 3px;
        }
        .doc-periode {
            font-size: 9.5pt;
            color: #475569;
            font-weight: 500;
        }

        /* METADATA SUMMARY */
        .meta-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 8px;
            font-size: 9pt;
            color: #475569;
        }
        .meta-table td {
            border: none !important;
            padding: 2px 0;
        }

        /* DATA TABLE MONOCHROME ELEGAN */
        table.report-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 4px;
            font-size: 9pt;
        }
        table.report-table th {
            background-color: #f1f5f9;
            color: #0f172a;
            font-weight: bold;
            text-transform: uppercase;
            font-size: 8.5pt;
            letter-spacing: 0.4px;
            border: 1px solid #475569;
            padding: 6px 6px;
            text-align: center;
        }
        table.report-table td {
            border: 1px solid #cbd5e1;
            padding: 5px 6px;
            color: #1e293b;
            vertical-align: middle;
        }
        table.report-table tr:nth-child(even) {
            background-color: #f8fafc;
        }
        .text-center { text-align: center; }
        .text-left { text-align: left; }
        .badge-status {
            display: inline-block;
            padding: 2px 5px;
            font-size: 8pt;
            border-radius: 3px;
            border: 1px solid #94a3b8;
            background-color: #f8fafc;
            color: #334155;
        }

        /* BLOK TANDA TANGAN */
        .ttd-wrapper {
            margin-top: 26px;
            width: 100%;
            page-break-inside: avoid;
        }
        table.ttd-table {
            width: 100%;
            border-collapse: collapse;
            border: none;
        }
        table.ttd-table td {
            border: none !important;
            padding: 0 15px;
            text-align: center;
            vertical-align: top;
            font-size: 9.5pt;
            color: #0f172a;
        }
        .ttd-space {
            height: 60px;
        }
        .ttd-name {
            font-weight: bold;
            text-decoration: underline;
            font-size: 10pt;
        }
        .ttd-sub {
            font-size: 8.5pt;
            color: #475569;
            margin-top: 2px;
        }

        /* FOOTER RESMI */
        .page-footer {
            position: fixed;
            bottom: -0.9cm;
            left: 0;
            right: 0;
            font-size: 7.5pt;
            color: #94a3b8;
            border-top: 0.5px solid #e2e8f0;
            padding-top: 4px;
            text-align: right;
        }
    </style>
</head>
<body>
    <div class='watermark'>
        DOKUMEN RAHASIA BAWASLU<br>
        DIUNDUH OLEH: {$userPengunduh}
    </div>

    <!-- KOP SURAT -->
    <table class='kop-table'>
        <tr>
            <td class='kop-logo'>
                " . ($logoSrc ? "<img src='{$logoSrc}' alt='Logo Bawaslu' height='75'>" : "") . "
            </td>
            <td class='kop-text'>
                <div class='kop-instansi'>BADAN PENGAWAS PEMILIHAN UMUM KOTA CIMAHI</div>
                <div class='kop-sub'>SEKRETARIAT BAWASLU KOTA CIMAHI</div>
                <div class='kop-alamat'>Jl. Babakan No. 37 RT 03 RW 04, Kel. Cimahi, Kec. Cimahi Tengah, Kota Cimahi, Jawa Barat 40525</div>
                <div class='kop-kontak'>Laman: cimahi.bawaslu.go.id | Pos-el: set.cimahi@bawaslu.go.id</div>
            </td>
        </tr>
    </table>
    <div class='kop-line'></div>

    <!-- JUDUL LAPORAN -->
    <div class='doc-header'>
        <div class='doc-title'>{$titleUpper}</div>
        <div class='doc-periode'>Periode: {$startDateFormatted} s.d. {$endDateFormatted}</div>
    </div>

    <!-- METADATA RINGKASAN -->
    <table class='meta-table'>
        <tr>
            <td style='width: 50%;'><strong>Tanggal Unduh:</strong> {$tanggalCetak}</td>
            <td style='width: 50%; text-align: right;'><strong>Total Rekaman:</strong> {$totalData} Data</td>
        </tr>
    </table>

    <!-- TABEL DATA -->
    <table class='report-table'>
        <thead>
            <tr>
                <th style='width: 25px;'>No.</th>
                <th>Nama Pegawai</th>";

        if ($request->tipe_laporan === 'presensi') {
            $html .= "
                <th style='width: 80px;'>Tanggal</th>
                <th style='width: 70px;'>Jam Masuk</th>
                <th style='width: 70px;'>Jam Keluar</th>
                <th style='width: 75px;'>Status CI</th>
                <th style='width: 75px;'>Status CO</th>";
        } else {
            $html .= "
                <th style='width: 90px;'>Tanggal Kerja</th>
                <th>Rincian Aktivitas</th>
                <th style='width: 95px;'>Status Approval</th>";
        }

        $html .= "
            </tr>
        </thead>
        <tbody>";

        if ($data->isEmpty()) {
            $colspan = ($request->tipe_laporan === 'presensi') ? 7 : 5;
            $html .= "<tr><td colspan='{$colspan}' class='text-center' style='padding: 20px; color: #64748b;'>Tidak ada data rekapitulasi pada rentang tanggal yang dipilih.</td></tr>";
        } else {
            $no = 1;
            foreach ($data as $item) {
                $html .= "<tr>";
                $html .= "<td class='text-center'>{$no}</td>";
                $html .= "<td class='text-left'><strong>{$item->username}</strong></td>";

                if ($request->tipe_laporan === 'presensi') {
                    $tanggal = date('d/m/Y', strtotime($item->timestamp_checkin));
                    $jamMasuk = date('H:i:s', strtotime($item->timestamp_checkin));
                    $jamKeluar = $item->timestamp_checkout ? date('H:i:s', strtotime($item->timestamp_checkout)) : '-';
                    $statusCi = $item->status_ci ?: '-';
                    $statusCo = $item->status_co ?: 'Belum CO';

                    $html .= "<td class='text-center'>{$tanggal}</td>";
                    $html .= "<td class='text-center'>{$jamMasuk}</td>";
                    $html .= "<td class='text-center'>{$jamKeluar}</td>";
                    $html .= "<td class='text-center'><span class='badge-status'>{$statusCi}</span></td>";
                    $html .= "<td class='text-center'><span class='badge-status'>{$statusCo}</span></td>";
                } else {
                    $tanggal = date('d/m/Y', strtotime($item->tgl_kerja));
                    $approval = $item->status_approval ?: 'Pending';
                    $html .= "<td class='text-center'>{$tanggal}</td>";
                    $html .= "<td class='text-left'>{$item->rincian_aktivitas}</td>";
                    $html .= "<td class='text-center'><span class='badge-status'>{$approval}</span></td>";
                }

                $html .= "</tr>";
                $no++;
            }
        }

        $html .= "
        </tbody>
    </table>

    <!-- BLOK TANDA TANGAN RESMI -->
    <div class='ttd-wrapper'>
        <table class='ttd-table'>
            <tr>
                <td style='width: 50%;'>
                    <div>Mengetahui,</div>
                    <div style='font-weight: bold; margin-top: 3px;'>Koordinator Sekretariat</div>
                    <div class='ttd-sub'>Bawaslu Kota Cimahi</div>
                    <div class='ttd-space'></div>
                    <div class='ttd-name'>{$namaKasek}</div>
                    <div class='ttd-sub'>Koordinator Sekretariat</div>
                </td>
                <td style='width: 50%;'>
                    <div>Cimahi, {$tanggalCetak}</div>
                    <div style='font-weight: bold; margin-top: 3px;'>Ketua Bawaslu Kota Cimahi</div>
                    <div class='ttd-sub'>&nbsp;</div>
                    <div class='ttd-space'></div>
                    <div class='ttd-name'>{$namaKetua}</div>
                    <div class='ttd-sub'>Ketua Komisioner</div>
                </td>
            </tr>
        </table>
    </div>

    <!-- FOOTER RESMI -->
    <div class='page-footer'>
        Dokumen resmi Sistem Informasi Manajemen Bawaslu Kota Cimahi &bull; Dicetak secara otomatis
    </div>
</body>
</html>";

        $pdf = Pdf::loadHTML($html);

        return $pdf->download("laporan_{$request->tipe_laporan}_{$request->start_date}_{$request->end_date}.pdf");
    }
}
