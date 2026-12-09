<?php

namespace App\Console\Commands;

use App\Models\AgendaRapat;
use App\Models\AuditLog;
use App\Services\FonnteService;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class RemindRapatScheduleCommand extends Command
{
    /**
     * Signature Artisan command pengingat jadwal rapat H-1 otomatis via WhatsApp Fonnte.
     */
    protected $signature = 'rapat:remind-schedule
        {--hours=24 : Jendela waktu (jam) ke depan untuk pengiriman pengingat rapat H-1}
        {--dry-run : Simulasikan pemindaian tanpa mengirim WhatsApp atau memperbarui database}';

    /**
     * Deskripsi perintah pada daftar Artisan dan scheduler Laravel.
     */
    protected $description = 'Memindai agenda rapat TERJADWAL dalam H-1 (24 jam ke depan) dan mengirim pengingat WhatsApp non-blocking secara idempotent.';

    public function __construct(protected FonnteService $fonnteService)
    {
        parent::__construct();
    }

    /**
     * Menjalankan pemeriksaan jadwal rapat H-1 dan menandai reminder_h1_sent_at agar anti-duplikat.
     */
    public function handle(): int
    {
        $hours = max(1, (int) $this->option('hours'));
        $dryRun = (bool) $this->option('dry-run');
        $tz = (string) config('app.timezone', 'Asia/Jakarta');
        $now = Carbon::now($tz);
        $threshold = $now->copy()->addHours($hours);
        $frontendBase = rtrim((string) config('app.frontend_url', 'http://localhost:4200'), '/');

        // Ambil agenda rapat TERJADWAL pada rentang tanggal hari ini sampai tanggal batas jendela jam
        $candidates = AgendaRapat::with(['peserta.user'])
            ->where('status', AgendaRapat::STATUS_TERJADWAL)
            ->whereDate('tanggal_rapat', '>=', $now->toDateString())
            ->whereDate('tanggal_rapat', '<=', $threshold->toDateString())
            ->orderBy('tanggal_rapat', 'asc')
            ->orderBy('waktu_mulai', 'asc')
            ->get();

        $processedCount = 0;
        $waSentCount = 0;
        $skippedAlreadySent = 0;
        $skippedOutsideWindow = 0;

        foreach ($candidates as $rapat) {
            if ($rapat->reminder_h1_sent_at !== null) {
                $skippedAlreadySent++;
                continue;
            }

            $waktuMulai = preg_match('/^\d{2}:\d{2}/', (string) $rapat->waktu_mulai)
                ? substr((string) $rapat->waktu_mulai, 0, 5)
                : '09:00';

            $scheduledAt = Carbon::parse($rapat->tanggal_rapat->toDateString() . ' ' . $waktuMulai, $tz);

            // Hanya proses rapat yang akan dimulai dalam rentang [sekarang .. sekarang + N jam]
            if ($scheduledAt->isPast() || $scheduledAt->gt($threshold)) {
                $skippedOutsideWindow++;
                continue;
            }

            $tanggalLabel = $scheduledAt->format('d/m/Y');
            $waktuLabel = $rapat->waktu_mulai . ($rapat->waktu_selesai ? (' - ' . $rapat->waktu_selesai) : '') . ' WIB';

            $internalParticipants = $rapat->peserta
                ->filter(fn ($p) => $p->user && trim((string) ($p->user->whatsapp_number ?? '')) !== '')
                ->values();

            if ($dryRun) {
                $this->line(sprintf(
                    '[DRY-RUN] Rapat "%s" | Jadwal: %s %s | Target WA: %d peserta',
                    $rapat->judul_rapat,
                    $tanggalLabel,
                    $waktuLabel,
                    $internalParticipants->count()
                ));
                $processedCount++;
                continue;
            }

            $sentForRapat = 0;
            foreach ($internalParticipants as $peserta) {
                $phone = trim((string) $peserta->user->whatsapp_number);
                try {
                    $res = $this->fonnteService->sendRapatAlert($phone, [
                        'event_type' => 'REMINDER_H1',
                        'sifat' => $rapat->sifat,
                        'judul_rapat' => $rapat->judul_rapat,
                        'kategori_label' => $rapat->getKategoriLabel(),
                        'tanggal_label' => $tanggalLabel,
                        'waktu_label' => $waktuLabel,
                        'lokasi' => $rapat->lokasi,
                        'app_url' => $frontendBase . '/dashboard/rapat',
                    ]);
                    if (!empty($res['success'])) {
                        $sentForRapat++;
                        $waSentCount++;
                    }
                } catch (\Throwable $e) {
                    Log::warning("Pengingat H-1 jadwal rapat WA gagal untuk {$phone} (non-blocking): " . $e->getMessage());
                }
            }

            // Tandai reminder_h1_sent_at agar tidak pernah mengirim duplikat pada eksekusi scheduler berikutnya
            $rapat->forceFill(['reminder_h1_sent_at' => Carbon::now()])->save();

            // Catat jejak eksekusi pengingat ke tabel audit_log_trail secara aman
            try {
                AuditLog::create([
                    'log_id' => (string) Str::uuid(),
                    'actor_id' => $rapat->pembuat_id,
                    'action' => 'REMIND_RAPAT_SCHEDULE',
                    'target_entity' => 'rapat:' . $rapat->rapat_id,
                    'ip_address' => '127.0.0.1',
                    'reason' => sprintf(
                        'Pengingat otomatis H-1 jadwal rapat "%s" (%s %s) dikirim kepada %d/%d peserta ber-WA.',
                        Str::limit($rapat->judul_rapat, 90),
                        $tanggalLabel,
                        $waktuLabel,
                        $sentForRapat,
                        $internalParticipants->count()
                    ),
                    'timestamp' => Carbon::now(),
                ]);
            } catch (\Throwable $e) {
                Log::warning('Gagal mencatat audit log pengingat jadwal rapat: ' . $e->getMessage());
            }

            $processedCount++;
        }

        $modeLabel = $dryRun ? '[DRY-RUN] ' : '';
        $this->info(sprintf(
            '%sPemindaian pengingat jadwal rapat H-1 selesai: %d rapat diproses, %d WA terkirim, %d dilewati (sudah diingatkan), %d di luar jendela waktu.',
            $modeLabel,
            $processedCount,
            $waSentCount,
            $skippedAlreadySent,
            $skippedOutsideWindow
        ));

        return self::SUCCESS;
    }
}
