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
    /**
     * Ekspor Laporan Rekapitulasi ke PDF
     */
    public function exportPdf(Request $request)
    {
        $request->validate([
            'tipe_laporan' => 'required|in:presensi,worklog',
            'start_date' => 'required|date',
            'end_date' => 'required|date|after_or_equal:start_date'
        ]);

        $data = [];
        $title = '';

        if ($request->tipe_laporan === 'presensi') {
            $data = Presensi::join('users', 'presensi_wfh.user_id', '=', 'users.user_id')
                            ->select('presensi_wfh.*', 'users.username')
                            ->whereDate('timestamp_checkin', '>=', $request->start_date)
                            ->whereDate('timestamp_checkin', '<=', $request->end_date)
                            ->get();
            $title = "Laporan Rekapitulasi Presensi Bawaslu";
        } elseif ($request->tipe_laporan === 'worklog') {
            $data = Worklog::join('users', 'daily_worklog.user_id', '=', 'users.user_id')
                           ->select('daily_worklog.*', 'users.username')
                           ->whereDate('tgl_kerja', '>=', $request->start_date)
                           ->whereDate('tgl_kerja', '<=', $request->end_date)
                           ->get();
            $title = "Laporan Rekapitulasi Worklog Harian";
        }

        // Data pimpinan untuk blok tanda tangan resmi
        $bulanIndo = [
            1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
            'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'
        ];
        $now = Carbon::now();
        $tanggalCetak = $now->format('d') . ' ' . $bulanIndo[(int)$now->format('m')] . ' ' . $now->format('Y');

        $ketuaUser = User::where('role', 'like', '%Ketua%')->first();
        $namaKetua = $ketuaUser ? ($ketuaUser->name ?: $ketuaUser->username) : 'FATHIR RIZKA LATIF, S.H.';

        $kasekUser = User::where('role', 'like', '%Sekretariat%')->first();
        $namaKasek = $kasekUser ? ($kasekUser->name ?: $kasekUser->username) : 'SETA DEWANUR NUGROHO, S.STP., M.Si.';

        // Generate HTML untuk PDF
        $html = "
            <html>
                <head>
                    <style>
                        body { font-family: sans-serif; position: relative; font-size: 12px; color: #111; }
                        h2 { text-align: center; margin-bottom: 4px; font-size: 16px; text-transform: uppercase; }
                        .periode { text-align: center; margin-top: 0; margin-bottom: 18px; font-size: 12px; color: #333; }
                        table.report-table { width: 100%; border-collapse: collapse; margin-top: 10px; }
                        table.report-table th, table.report-table td { border: 1px solid #333; padding: 6px 8px; text-align: left; font-size: 11px; }
                        table.report-table th { background-color: #f2f2f2; font-weight: bold; }
                        .watermark {
                            position: absolute;
                            top: 35%;
                            left: 15%;
                            font-size: 45px;
                            color: rgba(200, 200, 200, 0.25);
                            transform: rotate(-45deg);
                            z-index: -1;
                            text-align: center;
                            line-height: 1.3;
                        }
                        .ttd-wrapper {
                            margin-top: 35px;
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
                            padding: 0 10px;
                            text-align: center;
                            vertical-align: top;
                            font-size: 12px;
                        }
                        .ttd-space {
                            height: 65px;
                        }
                        .ttd-name {
                            font-weight: bold;
                            text-decoration: underline;
                        }
                    </style>
                </head>
                <body>
                    <div class='watermark'>DOKUMEN RAHASIA BAWASLU<br>DIUNDUH OLEH: {$request->user()->username}</div>
                    <h2>{$title}</h2>
                    <p class='periode'>Periode: {$request->start_date} s.d. {$request->end_date}</p>
                    <table class='report-table'>
                        <thead>
                            <tr>
                                <th>Username</th>
        ";

        if ($request->tipe_laporan === 'presensi') {
            $html .= "
                                <th>Tanggal</th>
                                <th>Jam Masuk</th>
                                <th>Jam Keluar</th>
                                <th>Status CI</th>
                                <th>Status CO</th>
            ";
        } else {
            $html .= "
                                <th>Tanggal Kerja</th>
                                <th>Rincian Aktivitas</th>
                                <th>Status Approval</th>
            ";
        }

        $html .= "
                            </tr>
                        </thead>
                        <tbody>
        ";

        foreach ($data as $item) {
            $html .= "<tr>";
            $html .= "<td>{$item->username}</td>";
            
            if ($request->tipe_laporan === 'presensi') {
                $tanggal = date('Y-m-d', strtotime($item->timestamp_checkin));
                $jamMasuk = date('H:i:s', strtotime($item->timestamp_checkin));
                $jamKeluar = $item->timestamp_checkout ? date('H:i:s', strtotime($item->timestamp_checkout)) : '-';
                
                $html .= "<td>{$tanggal}</td>";
                $html .= "<td>{$jamMasuk}</td>";
                $html .= "<td>{$jamKeluar}</td>";
                $html .= "<td>{$item->status_ci}</td>";
                $html .= "<td>" . ($item->status_co ?: 'Belum CO') . "</td>";
            } else {
                $tanggal = date('Y-m-d', strtotime($item->tgl_kerja));
                $html .= "<td>{$tanggal}</td>";
                $html .= "<td>{$item->rincian_aktivitas}</td>";
                $html .= "<td>{$item->status_approval}</td>";
            }
            
            $html .= "</tr>";
        }

        $html .= "</tbody></table>";

        // Blok Tanda Tangan Resmi
        $html .= "
            <div class='ttd-wrapper'>
                <table class='ttd-table'>
                    <tr>
                        <td style='width: 50%;'>
                            <p style='margin: 0;'>Mengetahui,</p>
                            <p style='margin: 3px 0 0 0; font-weight: bold;'>Koordinator Sekretariat</p>
                            <p style='margin: 0 0 10px 0;'>Bawaslu Kota Cimahi</p>
                            <div class='ttd-space'></div>
                            <p class='ttd-name' style='margin: 0;'>{$namaKasek}</p>
                            <p style='margin: 2px 0 0 0; font-size: 11px; color: #444;'>Koordinator Sekretariat</p>
                        </td>
                        <td style='width: 50%;'>
                            <p style='margin: 0;'>Cimahi, {$tanggalCetak}</p>
                            <p style='margin: 3px 0 0 0; font-weight: bold;'>Ketua Bawaslu Kota Cimahi</p>
                            <p style='margin: 0 0 10px 0;'>&nbsp;</p>
                            <div class='ttd-space'></div>
                            <p class='ttd-name' style='margin: 0;'>{$namaKetua}</p>
                            <p style='margin: 2px 0 0 0; font-size: 11px; color: #444;'>Ketua Komisioner</p>
                        </td>
                    </tr>
                </table>
            </div>
        </body></html>";

        $pdf = Pdf::loadHTML($html);

        return $pdf->download("laporan_{$request->tipe_laporan}_{$request->start_date}_{$request->end_date}.pdf");
    }
}
