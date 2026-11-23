<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;

class OcrService
{
    // Simulasi Optical Character Recognition (AI Spatial OCR) untuk mengekstrak angka dari Formulir C1
    public function scan(UploadedFile $file): array
    {
        Log::info("Memulai AI Spatial OCR untuk file: " . $file->getClientOriginalName() . " (" . $file->getMimeType() . ")");

        // Simulasi latensi pemrosesan komputasi AI (1.5 detik)
        usleep(1500000); 

        // Nilai rujukan formulir C1 hasil ekstraksi:
        // Paslon 1 (01): 176
        // Paslon 2 (02): 75
        // Suara Tidak Sah: 3
        // Total Suara Sah (A+B): 251
        // Total Suara Sah & Tidak Sah: 254

        // Jika nama berkas mengandung kata 'random' atau 'acak', buat angka acak yang konsisten matematis
        $isRandom = stripos($file->getClientOriginalName(), 'random') !== false;
        $is3Paslon = stripos($file->getClientOriginalName(), '3 paslon') !== false;

        if ($isRandom) {
            $paslon1 = rand(50, 150);
            $paslon2 = rand(50, 150);
            $tidakSah = rand(0, 10);
            $sah = $paslon1 + $paslon2;
            $total = $sah + $tidakSah;

            return [
                'success' => true,
                'data' => [
                    'paslon_1' => $paslon1,
                    'paslon_2' => $paslon2,
                    'suara_sah' => $sah,
                    'suara_tidak_sah' => $tidakSah,
                    'total_pemilih' => $total,
                    'confidence' => 0.89, // Skor tingkat keyakinan (confidence) AI
                    'method' => 'AI Spatial Document Parser'
                ]
            ];
        }

        // Skenario khusus pemilihan dengan 3 pasangan calon
        if ($is3Paslon) {
            return [
                'success' => true,
                'data' => [
                    'paslon_1' => 26,
                    'paslon_2' => 18,
                    'paslon_3' => 42,
                    'suara_sah' => 86,
                    'suara_tidak_sah' => 6,
                    'total_pemilih' => 92,
                    'confidence' => 0.94,
                    'method' => 'AI Spatial Document Parser'
                ]
            ];
        }

        // Kembalikan data hasil ekstraksi Formulir C1 standar
        return [
            'success' => true,
            'data' => [
                'paslon_1' => 176,
                'paslon_2' => 75,
                'suara_sah' => 251,
                'suara_tidak_sah' => 3,
                'total_pemilih' => 254,
                'confidence' => 0.98, // Tingkat akurasi tinggi
                'method' => 'AI Spatial Document Parser (Vision Model v4)'
            ]
        ];
    }
}
