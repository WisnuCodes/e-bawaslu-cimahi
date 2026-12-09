<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Jadwalkan pemeriksaan dan pengiriman pengingat tenggat disposisi (H-1 & Overdue) setiap jam secara idempotent
Schedule::command('disposisi:remind-deadline')
    ->hourly()
    ->withoutOverlapping()
    ->description('Pengingat otomatis tenggat waktu disposisi (H-1 & Overdue) via WhatsApp Fonnte');

// Jadwalkan pengingat jadwal rapat H-1 otomatis setiap jam secara idempotent (Opsi 4)
Schedule::command('rapat:remind-schedule')
    ->hourly()
    ->withoutOverlapping()
    ->description('Pengingat otomatis jadwal agenda rapat H-1 via WhatsApp Fonnte');
