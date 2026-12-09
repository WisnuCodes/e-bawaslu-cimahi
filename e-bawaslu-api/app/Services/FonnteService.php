<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class FonnteService
{
    protected string $token;
    protected string $baseUrl;
    protected string $defaultDelay;
    protected bool $typing;
    protected string $countryCode;

    public function __construct()
    {
        $this->token = config('fonnte.api_token', '');
        $this->baseUrl = config('fonnte.base_url', 'https://api.fonnte.com');
        $this->defaultDelay = config('fonnte.default_delay', '2');
        $this->typing = config('fonnte.typing', false);
        $this->countryCode = config('fonnte.country_code', '62');
    }

    /**
     * Kirim pesan teks via WhatsApp
     *
     * @param string $target Nomor tujuan (misal: 08123456789)
     * @param string $message Isi pesan
     * @param array $options Opsi tambahan (delay, typing, schedule, dll)
     * @return array
     */
    public function sendMessage(string $target, string $message, array $options = []): array
    {
        $payload = array_merge([
            'target' => $target,
            'message' => $message,
            'delay' => $options['delay'] ?? $this->defaultDelay,
            'typing' => $options['typing'] ?? $this->typing,
            'countryCode' => $this->countryCode,
        ], $options);

        return $this->post('/send', $payload);
    }

    /**
     * Kirim pesan dengan media (gambar, file, audio, video)
     *
     * @param string $target Nomor tujuan
     * @param string $mediaUrl URL media yang akan dikirim
     * @param string $message Caption/pesan (opsional)
     * @param string|null $filename Nama file custom (opsional)
     * @return array
     */
    public function sendMedia(string $target, string $mediaUrl, string $message = '', ?string $filename = null): array
    {
        $payload = [
            'target' => $target,
            'url' => $mediaUrl,
            'message' => $message,
            'delay' => $this->defaultDelay,
            'countryCode' => $this->countryCode,
        ];

        if ($filename) {
            $payload['filename'] = $filename;
        }

        return $this->post('/send', $payload);
    }

    /**
     * Kirim pesan ke banyak nomor sekaligus (bulk)
     *
     * @param array $targets Array nomor tujuan
     * @param string $message Isi pesan
     * @param array $options Opsi tambahan
     * @return array
     */
    public function sendBulk(array $targets, string $message, array $options = []): array
    {
        // Fonnte mendukung multi-target dengan koma sebagai pemisah
        $targetString = implode(',', $targets);

        $payload = array_merge([
            'target' => $targetString,
            'message' => $message,
            'delay' => $options['delay'] ?? $this->defaultDelay,
            'countryCode' => $this->countryCode,
        ], $options);

        return $this->post('/send', $payload);
    }

    /**
     * Cek status device/perangkat WhatsApp yang terhubung
     *
     * @return array
     */
    public function getDeviceStatus(): array
    {
        return $this->post('/device');
    }

    /**
     * Kirim OTP via WhatsApp
     *
     * @param string $target Nomor tujuan
     * @param string $otpCode Kode OTP
     * @param int $expiryMinutes Masa berlaku OTP (menit)
     * @return array
     */
    public function sendOtp(string $target, string $otpCode, int $expiryMinutes = 5): array
    {
        $message = "Bawaslu SSO - Kode OTP Anda adalah: *{$otpCode}*. "
            . "Kode ini berlaku selama {$expiryMinutes} menit. "
            . "Jangan berikan kode ini kepada siapapun.";

        return $this->sendMessage($target, $message);
    }

    /**
     * Kirim notifikasi/reminder via WhatsApp
     *
     * @param string $target Nomor tujuan
     * @param string $title Judul notifikasi
     * @param string $body Isi notifikasi
     * @return array
     */
    public function sendNotification(string $target, string $title, string $body): array
    {
        $message = "📢 *{$title}*\n\n{$body}\n\n_Dikirim otomatis oleh Sistem e-Bawaslu_";

        return $this->sendMessage($target, $message);
    }

    /**
     * Kirim notifikasi penugasan disposisi persuratan berjenjang via WhatsApp secara non-blocking.
     * Kegagalan jaringan pihak ketiga ditangani secara aman dan tidak melempar exception keluar.
     *
     * @param string $target Nomor WhatsApp penerima disposisi
     * @param array<string, mixed> $payload Rincian metadata surat & instruksi disposisi
     * @return array<string, mixed>
     */
    public function sendDisposisiAlert(string $target, array $payload): array
    {
        $isSubDisposisi = (bool) ($payload['is_sub_disposisi'] ?? false);
        $sifat = strtoupper((string) ($payload['sifat'] ?? 'BIASA'));
        $isRahasia = $sifat === 'RAHASIA';

        $header = $isSubDisposisi
            ? 'PENERUSAN SUB-DISPOSISI SURAT MASUK'
            : 'INSTRUKSI DISPOSISI SURAT MASUK BARU';

        $noSurat = (string) ($payload['no_surat'] ?? '-');
        $perihal = (string) ($payload['perihal'] ?? '-');
        $pengirimNama = (string) ($payload['pengirim_nama'] ?? '-');
        $pengirimRole = (string) ($payload['pengirim_role'] ?? '-');
        $batasWaktu = (string) ($payload['batas_waktu'] ?? 'Tidak ditentukan');
        $appUrl = (string) ($payload['app_url'] ?? rtrim((string) config('app.frontend_url', 'http://localhost:4200'), '/') . '/dashboard/disposisi');

        // Lindungi kerahasiaan instruksi apabila klasifikasi sifat disposisi adalah RAHASIA
        $ringkasanInstruksi = $isRahasia
            ? '[RAHASIA — Silakan login ke Bawaslu e-Office untuk membaca isi instruksi secara aman]'
            : (string) ($payload['instruksi'] ?? '-');

        $message = "*{$header}*\n"
            . "BAWASLU KOTA CIMAHI — e-Office\n"
            . "----------------------------------------\n"
            . "• *No. Surat:* {$noSurat}\n"
            . "• *Perihal:* {$perihal}\n"
            . "• *Dari:* {$pengirimNama} ({$pengirimRole})\n"
            . "• *Sifat Urgensi:* *{$sifat}*\n"
            . "• *Batas Waktu:* {$batasWaktu}\n"
            . "• *Instruksi:* {$ringkasanInstruksi}\n"
            . "----------------------------------------\n"
            . "Silakan tindak lanjuti melalui Inbox Disposisi:\n{$appUrl}\n\n"
            . "_Pesan otomatis dari Sistem Bawaslu e-Office Kota Cimahi_";

        try {
            return $this->sendMessage($target, $message);
        } catch (\Throwable $e) {
            Log::warning('Gagal mengirim notifikasi WhatsApp disposisi (non-blocking): ' . $e->getMessage());

            return [
                'success' => false,
                'message' => 'Gagal mengirim notifikasi WhatsApp: ' . $e->getMessage(),
            ];
        }
    }

    /**
     * Kirim notifikasi pengingat tenggat waktu disposisi (H-1 Segera Jatuh Tempo / Overdue)
     * melalui WhatsApp secara non-blocking.
     *
     * @param string $target Nomor WhatsApp penerima disposisi
     * @param array<string, mixed> $payload Rincian tenggat waktu & metadata surat
     * @return array<string, mixed>
     */
    public function sendDeadlineReminder(string $target, array $payload): array
    {
        $type = strtoupper((string) ($payload['reminder_type'] ?? 'DUE_SOON'));
        $sifat = strtoupper((string) ($payload['sifat'] ?? 'BIASA'));
        $isRahasia = $sifat === 'RAHASIA';

        $header = $type === 'OVERDUE'
            ? 'PERINGATAN TENGGAT DISPOSISI TERLAMBAT (OVERDUE)'
            : 'PENGINGAT TENGGAT DISPOSISI (H-1 SEGERA JATUH TEMPO)';

        $noSurat = (string) ($payload['no_surat'] ?? '-');
        $perihal = (string) ($payload['perihal'] ?? '-');
        $pengirimNama = (string) ($payload['pengirim_nama'] ?? '-');
        $status = (string) ($payload['status'] ?? 'PENDING');
        $batasWaktu = (string) ($payload['batas_waktu'] ?? '-');
        $selisihWaktu = (string) ($payload['selisih_waktu'] ?? '-');
        $appUrl = (string) ($payload['app_url'] ?? rtrim((string) config('app.frontend_url', 'http://localhost:4200'), '/') . '/dashboard/disposisi');

        $ringkasanInstruksi = $isRahasia
            ? '[RAHASIA — Silakan login ke Bawaslu e-Office untuk melihat detail instruksi]'
            : (string) ($payload['instruksi'] ?? '-');

        $message = "*{$header}*\n"
            . "BAWASLU KOTA CIMAHI — e-Office\n"
            . "----------------------------------------\n"
            . "• *No. Surat:* {$noSurat}\n"
            . "• *Perihal:* {$perihal}\n"
            . "• *Pemberi Disposisi:* {$pengirimNama}\n"
            . "• *Sifat Urgensi:* *{$sifat}*\n"
            . "• *Status Saat Ini:* {$status}\n"
            . "• *Batas Waktu:* {$batasWaktu}\n"
            . "• *Keterangan Tenggat:* {$selisihWaktu}\n"
            . "• *Instruksi:* {$ringkasanInstruksi}\n"
            . "----------------------------------------\n"
            . "Mohon segera menindaklanjuti dan mengunggah bukti penyelesaian pada Inbox Disposisi:\n{$appUrl}\n\n"
            . "_Pengingat otomatis terjadwal dari Sistem Bawaslu e-Office Kota Cimahi_";

        try {
            return $this->sendMessage($target, $message);
        } catch (\Throwable $e) {
            Log::warning('Gagal mengirim pengingat tenggat disposisi via WhatsApp (non-blocking): ' . $e->getMessage());

            return [
                'success' => false,
                'message' => 'Gagal mengirim pengingat WhatsApp: ' . $e->getMessage(),
            ];
        }
    }

    /**
     * Kirim notifikasi alur E-Drafting & Paraf Berjenjang Surat Keluar via WhatsApp secara non-blocking.
     * Menjaga kerahasiaan konten apabila sifat surat adalah RAHASIA.
     *
     * @param string $target Nomor WhatsApp penerima notifikasi (reviewer atau pembuat)
     * @param array<string, mixed> $payload Metadata draft, status paraf, dan catatan
     * @return array<string, mixed>
     */
    public function sendParafSuratAlert(string $target, array $payload): array
    {
        $eventType = strtoupper((string) ($payload['event_type'] ?? 'PENGAJUAN_PARAF'));
        $sifat = strtoupper((string) ($payload['sifat'] ?? 'BIASA'));
        $isRahasia = $sifat === 'RAHASIA';

        $header = match ($eventType) {
            'PERLU_REVISI' => 'DRAFT SURAT KELUAR DIKEMBALIKAN UNTUK REVISI',
            'TERBIT_TERVERIFIKASI' => 'SURAT KELUAR RESMI TERBIT & TERVERIFIKASI QR',
            'PARAF_DITERUSKAN' => 'ANTREAN PARAF / PERSETUJUAN SURAT KELUAR',
            default => 'PENGAJUAN PARAF DRAFT SURAT KELUAR BARU',
        };

        $jenis = (string) ($payload['jenis_naskah'] ?? 'Surat Keluar');
        $kode = (string) ($payload['kode_klasifikasi'] ?? '-');
        $perihal = $isRahasia
            ? '[RAHASIA — Silakan login ke Bawaslu e-Office untuk melihat detail perihal]'
            : (string) ($payload['perihal'] ?? '-');
        $actorNama = (string) ($payload['actor_nama'] ?? '-');
        $actorRole = (string) ($payload['actor_role'] ?? '-');
        $status = str_replace('_', ' ', (string) ($payload['status'] ?? '-'));
        $versi = (int) ($payload['versi_revisi'] ?? 1);
        $nomorResmi = (string) ($payload['nomor_surat_resmi'] ?? '');
        $catatan = $isRahasia
            ? '[RAHASIA — Catatan dapat dilihat langsung di sistem setelah login]'
            : (string) ($payload['catatan'] ?? '-');
        $appUrl = (string) ($payload['app_url'] ?? rtrim((string) config('app.frontend_url', 'http://localhost:4200'), '/') . '/dashboard/surat-keluar');

        $nomorLine = $nomorResmi !== '' ? "• *Nomor Surat Resmi:* *{$nomorResmi}*\n" : '';

        $message = "*{$header}*\n"
            . "BAWASLU KOTA CIMAHI — e-Office\n"
            . "----------------------------------------\n"
            . $nomorLine
            . "• *Jenis Naskah:* {$jenis} (Kode: {$kode})\n"
            . "• *Perihal:* {$perihal}\n"
            . "• *Sifat:* *{$sifat}* | *Versi:* v{$versi}\n"
            . "• *Diproses Oleh:* {$actorNama} ({$actorRole})\n"
            . "• *Status Saat Ini:* {$status}\n"
            . "• *Catatan:* {$catatan}\n"
            . "----------------------------------------\n"
            . "Buka Modul E-Surat Keluar & Paraf:\n{$appUrl}\n\n"
            . "_Notifikasi otomatis Sistem Bawaslu e-Office Kota Cimahi_";

        try {
            return $this->sendMessage($target, $message);
        } catch (\Throwable $e) {
            Log::warning('Gagal mengirim notifikasi WhatsApp E-Surat Keluar (non-blocking): ' . $e->getMessage());

            return [
                'success' => false,
                'message' => 'Gagal mengirim notifikasi WhatsApp: ' . $e->getMessage(),
            ];
        }
    }

    /**
     * Kirim undangan / pengingat jadwal rapat & notulensi resmi via WhatsApp secara non-blocking.
     * Otomatis menyamarkan detail agenda apabila klasifikasi sifat rapat adalah RAHASIA.
     *
     * @param string $target Nomor WhatsApp peserta rapat internal
     * @param array<string, mixed> $payload Metadata rapat (event_type: UNDANGAN | REMINDER_H1 | NOTULENSI_FINAL)
     * @return array<string, mixed>
     */
    public function sendRapatAlert(string $target, array $payload): array
    {
        $eventType = strtoupper((string) ($payload['event_type'] ?? 'UNDANGAN'));
        $sifat = strtoupper((string) ($payload['sifat'] ?? 'BIASA'));
        $isRahasia = $sifat === 'RAHASIA';

        $header = match ($eventType) {
            'REMINDER_H1' => 'PENGINGAT JADWAL RAPAT BESOK (H-1)',
            'NOTULENSI_FINAL' => 'NOTULENSI RAPAT RESMI TERBIT & TERVERIFIKASI QR',
            default => 'UNDANGAN AGENDA RAPAT DINAS BARU',
        };

        $judul = $isRahasia
            ? '[RAPAT RAHASIA — Silakan login ke Bawaslu e-Office untuk melihat detail agenda]'
            : (string) ($payload['judul_rapat'] ?? '-');
        $kategori = (string) ($payload['kategori_label'] ?? 'Rapat Dinas');
        $tanggal = (string) ($payload['tanggal_label'] ?? '-');
        $waktu = (string) ($payload['waktu_label'] ?? '-');
        $lokasi = $isRahasia ? '[TERBATAS — Lihat di Sistem]' : (string) ($payload['lokasi'] ?? '-');
        $verifyUrl = (string) ($payload['verify_url'] ?? '');
        $appUrl = (string) ($payload['app_url'] ?? rtrim((string) config('app.frontend_url', 'http://localhost:4200'), '/') . '/dashboard/rapat');

        $verifyLine = $verifyUrl !== '' ? "• *Verifikasi QR Notulensi:* {$verifyUrl}\n" : '';

        $message = "*{$header}*\n"
            . "BAWASLU KOTA CIMAHI — e-Office\n"
            . "----------------------------------------\n"
            . "• *Agenda:* {$judul}\n"
            . "• *Kategori:* {$kategori} | *Sifat:* *{$sifat}*\n"
            . "• *Tanggal:* {$tanggal}\n"
            . "• *Waktu:* {$waktu}\n"
            . "• *Lokasi:* {$lokasi}\n"
            . $verifyLine
            . "----------------------------------------\n"
            . "Buka Modul Agenda Rapat & E-Notulensi:\n{$appUrl}\n\n"
            . "_Notifikasi otomatis Sistem Bawaslu e-Office Kota Cimahi_";

        try {
            return $this->sendMessage($target, $message);
        } catch (\Throwable $e) {
            Log::warning("Gagal mengirim notifikasi WhatsApp Rapat [{$eventType}] (non-blocking): " . $e->getMessage());

            return [
                'success' => false,
                'message' => 'Gagal mengirim notifikasi WhatsApp: ' . $e->getMessage(),
            ];
        }
    }

    /**
     * Cek apakah service Fonnte sudah dikonfigurasi dengan benar
     *
     * @return bool
     */
    public function isConfigured(): bool
    {
        return !empty($this->token);
    }

    /**
     * HTTP POST request ke Fonnte API
     *
     * @param string $endpoint
     * @param array $payload
     * @return array
     */
    protected function post(string $endpoint, array $payload = []): array
    {
        if (!$this->isConfigured()) {
            Log::warning('Fonnte API token belum dikonfigurasi.');
            return [
                'success' => false,
                'message' => 'Fonnte API token belum dikonfigurasi. Set FONNTE_API_TOKEN di file .env',
            ];
        }

        try {
            $response = Http::timeout(8)->withHeaders([
                'Authorization' => $this->token,
            ])->post($this->baseUrl . $endpoint, $payload);

            $result = $response->json();

            Log::info("Fonnte API [{$endpoint}]", [
                'status' => $response->status(),
                'response' => $result,
            ]);

            return [
                'success' => $response->successful(),
                'status_code' => $response->status(),
                'data' => $result,
            ];
        } catch (\Exception $e) {
            Log::error("Fonnte API Error [{$endpoint}]: " . $e->getMessage());

            return [
                'success' => false,
                'message' => 'Gagal menghubungi Fonnte API: ' . $e->getMessage(),
            ];
        }
    }
}
