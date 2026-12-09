<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Models\DisposisiSurat;
use App\Services\FonnteService;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class RemindDisposisiDeadlineCommand extends Command
{
    /**
     * Signature Artisan command untuk pemeriksaan dan pengiriman pengingat tenggat disposisi.
     */
    protected $signature = 'disposisi:remind-deadline
        {--hours=24 : Batas jendela waktu (jam) sebelum tenggat untuk pengingat H-1}
        {--dry-run : Simulasikan pemindaian tanpa mengirim WhatsApp atau memperbarui database}';

    /**
     * Deskripsi perintah pada daftar Artisan dan scheduler Laravel.
     */
    protected $description = 'Memindai disposisi aktif yang mendekati tenggat (H-1) atau terlambat (overdue) dan mengirim pengingat WhatsApp non-blocking secara idempotent.';

    public function __construct(protected FonnteService $fonnteService)
    {
        parent::__construct();
    }

    /**
     * Menjalankan pemeriksaan tenggat disposisi dan mengirimkan notifikasi anti-duplikat.
     */
    public function handle(): int
    {
        $hours = max(1, (int) $this->option('hours'));
        $dryRun = (bool) $this->option('dry-run');
        $now = Carbon::now();
        $threshold = $now->copy()->addHours($hours);
        $frontendBase = rtrim((string) config('app.frontend_url', 'http://localhost:4200'), '/');

        // Ambil seluruh disposisi aktif (belum COMPLETED & belum CANCELLED) yang memiliki batas_waktu <= sekarang + N jam
        $candidates = DisposisiSurat::with(['arsip', 'pengirim', 'penerima'])
            ->whereIn('status', [
                DisposisiSurat::STATUS_PENDING,
                DisposisiSurat::STATUS_READ,
                DisposisiSurat::STATUS_IN_PROGRESS,
            ])
            ->whereNotNull('batas_waktu')
            ->where('batas_waktu', '<=', $threshold)
            ->orderBy('batas_waktu', 'asc')
            ->get();

        $dueSoonProcessed = 0;
        $overdueProcessed = 0;
        $waSentCount = 0;
        $skippedAlreadyReminded = 0;

        foreach ($candidates as $disposisi) {
            $isOverdue = $disposisi->batas_waktu->isPast();
            $reminderType = null;
            $columnToMark = null;

            if ($isOverdue) {
                if ($disposisi->reminder_overdue_sent_at !== null) {
                    $skippedAlreadyReminded++;
                    continue;
                }
                $reminderType = 'OVERDUE';
                $columnToMark = 'reminder_overdue_sent_at';
            } else {
                if ($disposisi->reminder_h1_sent_at !== null) {
                    $skippedAlreadyReminded++;
                    continue;
                }
                $reminderType = 'DUE_SOON';
                $columnToMark = 'reminder_h1_sent_at';
            }

            $noSurat = $disposisi->arsip?->no_surat ?? '-';
            $penerimaNama = $disposisi->penerima?->getDisplayName() ?? '-';
            $targetPhone = trim((string) ($disposisi->penerima?->whatsapp_number ?? ''));
            $batasWib = $disposisi->batas_waktu->copy()->timezone('Asia/Jakarta')->format('d/m/Y H:i') . ' WIB';
            $diffMinutes = (int) abs($now->diffInMinutes($disposisi->batas_waktu, false));
            $diffHours = (int) floor($diffMinutes / 60);
            $remMinutes = $diffMinutes % 60;
            $selisihText = $reminderType === 'OVERDUE'
                ? "Terlambat {$diffHours} jam {$remMinutes} menit dari tenggat"
                : "Tersisa {$diffHours} jam {$remMinutes} menit menjelang tenggat";

            if ($dryRun) {
                $this->line(sprintf(
                    '[DRY-RUN][%s] Surat %s -> %s (WA: %s) | Tenggat: %s (%s)',
                    $reminderType,
                    $noSurat,
                    $penerimaNama,
                    $targetPhone !== '' ? $targetPhone : 'belum terdaftar',
                    $batasWib,
                    $selisihText
                ));
                if ($reminderType === 'OVERDUE') {
                    $overdueProcessed++;
                } else {
                    $dueSoonProcessed++;
                }
                continue;
            }

            // Kirim notifikasi WhatsApp secara non-blocking (kegagalan Fonnte tidak menggagalkan pemrosesan)
            $waSent = false;
            $waNote = 'nomor WA penerima belum terdaftar';

            if ($targetPhone !== '') {
                try {
                    $res = $this->fonnteService->sendDeadlineReminder($targetPhone, [
                        'reminder_type' => $reminderType,
                        'no_surat' => $noSurat,
                        'perihal' => $disposisi->arsip?->perihal ?? '-',
                        'pengirim_nama' => $disposisi->pengirim?->getDisplayName() ?? '-',
                        'sifat' => $disposisi->sifat,
                        'status' => $disposisi->status,
                        'instruksi' => $disposisi->instruksi,
                        'batas_waktu' => $batasWib,
                        'selisih_waktu' => $selisihText,
                        'app_url' => $frontendBase . '/dashboard/disposisi',
                    ]);
                    $waSent = (bool) ($res['success'] ?? false);
                    $waNote = $waSent
                        ? 'WA terkirim ke ' . $targetPhone
                        : 'WA dilewati/gagal: ' . ($res['message'] ?? 'status HTTP tidak sukses');
                } catch (\Throwable $e) {
                    Log::warning('Pengingat tenggat disposisi WA gagal (non-blocking): ' . $e->getMessage());
                    $waSent = false;
                    $waNote = 'WA gagal (non-blocking): ' . $e->getMessage();
                }
            }

            if ($waSent) {
                $waSentCount++;
            }

            // Tandai waktu pengiriman pengingat agar tidak terjadi duplikasi/spam pada eksekusi terjadwal berikutnya
            $disposisi->forceFill([$columnToMark => $now])->save();

            // Catat eksekusi pengingat ke tabel audit_log_trail secara aman
            try {
                AuditLog::create([
                    'log_id' => (string) Str::uuid(),
                    'actor_id' => $disposisi->pengirim_id,
                    'action' => 'REMIND_DISPOSISI_DEADLINE',
                    'target_entity' => 'disposisi:' . $disposisi->id,
                    'ip_address' => '127.0.0.1',
                    'reason' => sprintf(
                        'Pengingat otomatis [%s] surat %s kepada %s (%s; %s)',
                        $reminderType,
                        $noSurat,
                        $penerimaNama,
                        $selisihText,
                        $waNote
                    ),
                    'timestamp' => $now,
                ]);
            } catch (\Throwable $e) {
                Log::warning('Gagal mencatat audit log pengingat tenggat disposisi: ' . $e->getMessage());
            }

            if ($reminderType === 'OVERDUE') {
                $overdueProcessed++;
            } else {
                $dueSoonProcessed++;
            }
        }

        $modeLabel = $dryRun ? '[DRY-RUN] ' : '';
        $this->info(sprintf(
            '%sPemindaian pengingat tenggat selesai: %d H-1 (Due Soon), %d Terlambat (Overdue), %d WA terkirim, %d dilewati (sudah diingatkan).',
            $modeLabel,
            $dueSoonProcessed,
            $overdueProcessed,
            $waSentCount,
            $skippedAlreadyReminded
        ));

        return self::SUCCESS;
    }
}
