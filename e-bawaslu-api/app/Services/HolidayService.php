<?php

namespace App\Services;

use App\Models\HariLibur;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class HolidayService
{
    // Menentukan jenis jadwal kerja pada tanggal tertentu: 'WFH', 'WFO', atau 'Libur'
    public function getJadwalType(Carbon $date): string
    {
        if ($this->isHoliday($date)) {
            return 'Libur';
        }

        // Urutan hari: 0 = Minggu, 1 = Senin, ..., 5 = Jumat, 6 = Sabtu
        $dayOfWeek = $date->dayOfWeek;

        // Jadwal kerja kedinasan Bawaslu Kota Cimahi:
        // Senin, Rabu, Kamis -> Bekerja dari Kantor (WFO)
        if (in_array($dayOfWeek, [Carbon::MONDAY, Carbon::WEDNESDAY, Carbon::THURSDAY])) {
            return 'WFO';
        // Selasa dan Jumat -> Bekerja dari Rumah (WFH)
        } elseif (in_array($dayOfWeek, [Carbon::TUESDAY, Carbon::FRIDAY])) {
            return 'WFH';
        }

        return 'Libur'; // Cadangan untuk akhir pekan (Sabtu/Minggu)
    }

    // Memeriksa apakah tanggal yang diberikan merupakan hari libur (akhir pekan, libur manual, atau libur nasional)
    public function isHoliday(Carbon $date): bool
    {
        // 1. Cek apakah akhir pekan (Sabtu/Minggu)
        if ($date->isWeekend()) {
            return true;
        }

        $dateString = $date->format('Y-m-d');

        // 2. Cek database lokal (mencakup hari libur manual dan sinkronisasi libur nasional)
        $localHoliday = HariLibur::where('tanggal', $dateString)->first();
        if ($localHoliday) {
            return true;
        }

        // 3. Fallback: cek ke API publik secara dinamis dengan caching
        return $this->isNationalHolidayFromApi($dateString);
    }

    // Memeriksa API publik hari libur nasional Indonesia dan menyimpan hasilnya ke cache selama 30 hari
    private function isNationalHolidayFromApi(string $dateString): bool
    {
        $date = Carbon::parse($dateString);
        $month = $date->month;
        $year = $date->year;

        $cacheKey = "holidays_{$year}_{$month}";

        $holidays = Cache::remember($cacheKey, now()->addDays(30), function () use ($year, $month) {
            try {
                // Mengambil data kalender libur nasional via API Dayoff Indonesia
                $response = Http::timeout(5)->get("https://dayoffapi.vercel.app/api", [
                    'month' => $month,
                    'year' => $year
                ]);

                if ($response->successful()) {
                    $data = $response->json();
                    $holidayDates = [];
                    foreach ($data as $item) {
                        if (isset($item['is_cuti']) && $item['is_cuti'] === false && isset($item['tanggal'])) {
                            // Ambil hanya bagian tanggal YYYY-MM-DD
                            $holidayDates[] = $item['tanggal'];
                            
                            // Sinkronkan ke database lokal agar tidak selalu bergantung pada API eksternal
                            HariLibur::firstOrCreate(
                                ['tanggal' => $item['tanggal']],
                                [
                                    'keterangan' => $item['keterangan'],
                                    'is_nasional' => true
                                ]
                            );
                        }
                    }
                    return $holidayDates;
                }
            } catch (\Exception $e) {
                Log::error("Gagal mengambil data hari libur dari API eksternal: " . $e->getMessage());
            }
            return [];
        });

        return in_array($dateString, $holidays);
    }

    // Mengambil nama atau keterangan hari libur pada tanggal bersangkutan
    public function getHolidayInfo(Carbon $date): ?string
    {
        if ($date->isWeekend()) {
            return 'Akhir Pekan';
        }
        $localHoliday = HariLibur::where('tanggal', $date->format('Y-m-d'))->first();
        if ($localHoliday) {
            return $localHoliday->keterangan;
        }
        
        return null;
    }
}
