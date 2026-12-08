<?php

namespace App\Services;

use App\Jobs\SendAttendanceTelegramNotificationJob;
use App\Models\Attendance;
use App\Models\TelegramGroup;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class TelegramNotificationService
{
    public function __construct(
        private readonly AttendancePhotoService $photoService,
    ) {}

    public function isBotConfigured(): bool
    {
        if (! (bool) config('services.telegram.enabled', true)) {
            return false;
        }

        return trim((string) config('services.telegram.bot_token', '')) !== '';
    }

    public function isConfigured(?string $division = null): bool
    {
        if (! $this->isBotConfigured()) {
            return false;
        }

        return $this->resolveDestinationForDivision($division) !== null;
    }

    /**
     * Resolve active Telegram group for a division, falling back cleanly to default .env chat ID.
     *
     * @return array{chat_id: string, thread_id: ?string, group_name: ?string, source: string}|null
     */
    public function resolveDestinationForDivision(?string $division): ?array
    {
        if ($division !== null && trim($division) !== '') {
            try {
                $group = TelegramGroup::findActiveForDivision($division);

                if ($group !== null && trim((string) $group->telegram_chat_id) !== '') {
                    $threadId = trim((string) $group->telegram_message_thread_id);

                    return [
                        'chat_id' => trim((string) $group->telegram_chat_id),
                        'thread_id' => $threadId !== '' ? $threadId : null,
                        'group_name' => $group->name,
                        'source' => 'group',
                    ];
                }
            } catch (Throwable $exception) {
                Log::warning('Gagal membaca konfigurasi grup Telegram divisi, menggunakan fallback default.', [
                    'division' => $division,
                    'error' => $exception->getMessage(),
                ]);
            }
        }

        $defaultChatId = trim((string) config('services.telegram.chat_id', ''));
        if ($defaultChatId === '') {
            return null;
        }

        $defaultThreadId = trim((string) config('services.telegram.thread_id', ''));

        return [
            'chat_id' => $defaultChatId,
            'thread_id' => $defaultThreadId !== '' ? $defaultThreadId : null,
            'group_name' => null,
            'source' => 'default',
        ];
    }

    /**
     * Dispatch Telegram notification safely without blocking or rolling back attendance persistence.
     */
    public function dispatchAttendanceNotification(
        Attendance $attendance,
        string $eventType,
        ?int $attemptNumber = null
    ): void {
        if (! $this->isBotConfigured()) {
            return;
        }

        $attendance->loadMissing('user:id,division');

        if ($this->resolveDestinationForDivision($attendance->user?->division) === null) {
            return;
        }

        $resolvedAttempt = $attemptNumber ?? ($eventType === 'clock_in' ? max(1, (int) ($attendance->clock_in_count ?? 1)) : null);

        try {
            if ((bool) config('services.telegram.use_queue', false)) {
                SendAttendanceTelegramNotificationJob::dispatch($attendance->id, $eventType, $resolvedAttempt)->afterCommit();

                return;
            }

            $attendanceId = $attendance->id;
            $dispatched = false;

            app()->terminating(function () use (&$dispatched, $attendanceId, $eventType, $resolvedAttempt): void {
                if ($dispatched) {
                    return;
                }

                $dispatched = true;

                (new SendAttendanceTelegramNotificationJob($attendanceId, $eventType, $resolvedAttempt))->handle(app(self::class));
            });
        } catch (Throwable $exception) {
            Log::error('Gagal menjadwalkan notifikasi Telegram absensi.', [
                'attendance_id' => $attendance->id,
                'event_type' => $eventType,
                'error' => $exception->getMessage(),
            ]);
        }
    }

    /**
     * Send attendance selfie photo + HTML caption via Telegram sendPhoto, falling back to sendMessage safely.
     */
    public function sendAttendanceNotification(
        Attendance $attendance,
        string $eventType,
        ?int $attemptNumber = null
    ): bool {
        if (! $this->isBotConfigured()) {
            return false;
        }

        $attendance->loadMissing([
            'user:id,employee_code,name,division,role',
            'office:id,name',
            'clockOutOffice:id,name',
            'checkout.office:id,name',
            'midnightCheck1Office:id,name',
            'midnightCheck2Office:id,name',
            'shift:id,name,start_time,end_time,is_overnight',
        ]);

        $destination = $this->resolveDestinationForDivision($attendance->user?->division);

        if ($destination === null) {
            return false;
        }

        $caption = $this->formatMessage($attendance, $eventType, $attemptNumber);
        $logContext = [
            'attendance_id' => $attendance->id,
            'event_type' => $eventType,
            'division' => $attendance->user?->division,
            'group_name' => $destination['group_name'],
            'destination_source' => $destination['source'],
        ];

        $photoPath = match ($eventType) {
            'clock_out' => $attendance->resolvedPhotoOutPath(),
            'midnight_check_1' => $attendance->midnight_check_1_photo_path,
            'midnight_check_2' => $attendance->midnight_check_2_photo_path,
            default => $attendance->photo_in_path,
        };
        $photoAttachment = $this->photoService->prepareTelegramPhoto($photoPath, "selfie-{$eventType}");

        if ($photoAttachment !== null) {
            $photoResult = $this->postPhotoMessage(
                chatId: $destination['chat_id'],
                caption: $caption,
                photoBytes: $photoAttachment['bytes'],
                filename: $photoAttachment['filename'],
                threadId: $destination['thread_id'],
                logContext: $logContext,
            );

            if ($photoResult['ok']) {
                return true;
            }

            Log::warning('Pengiriman sendPhoto Telegram gagal, melakukan fallback ke sendMessage.', [
                ...$logContext,
                'error' => $photoResult['error'],
            ]);
        } elseif ($photoPath !== null && trim($photoPath) !== '') {
            Log::warning('Foto absensi tidak tersedia atau gagal dikonversi untuk sendPhoto, fallback ke sendMessage.', [
                ...$logContext,
                'photo_path' => $photoPath,
            ]);
        }

        $fallbackResult = $this->postHtmlMessage(
            chatId: $destination['chat_id'],
            text: $caption,
            threadId: $destination['thread_id'],
            logContext: $logContext,
        );

        return $fallbackResult['ok'];
    }

    /**
     * Send a test notification message from Admin Dashboard for a configured TelegramGroup.
     *
     * @return array{ok: bool, message: string}
     */
    public function sendTestMessageForGroup(TelegramGroup $group, ?User $actor = null): array
    {
        if (! $this->isBotConfigured()) {
            return [
                'ok' => false,
                'message' => 'Bot Telegram belum aktif. Pastikan TELEGRAM_ENABLED=true dan TELEGRAM_BOT_TOKEN sudah diisi di file .env.',
            ];
        }

        $group->loadMissing('divisions');
        $targetChatId = trim((string) $group->telegram_chat_id);
        $targetThreadId = trim((string) $group->telegram_message_thread_id);

        if ($targetChatId === '') {
            return [
                'ok' => false,
                'message' => "Chat ID pada grup {$group->name} belum diisi.",
            ];
        }

        $nowWib = now(config('app.timezone', 'Asia/Jakarta'))->translatedFormat('d M Y H:i:s');
        $actorLabel = e($actor?->name ?? 'Admin');
        $safeGroupName = e($group->name);
        $safeChatId = e($targetChatId);
        $divisionList = $group->divisionNames();
        $safeDivisions = e($divisionList !== [] ? implode(', ', $divisionList) : 'Belum ada divisi terhubung');
        $statusLabel = $group->is_active ? 'Aktif' : 'Nonaktif (Mode Uji)';

        $lines = [
            '<b>UJI KONEKSI GRUP TELEGRAM ABSENSI</b>',
            '',
            "<b>Nama Grup:</b> {$safeGroupName}",
            "<b>Divisi Terhubung:</b> {$safeDivisions}",
            "<b>Chat ID:</b> <code>{$safeChatId}</code>",
        ];

        if ($targetThreadId !== '') {
            $lines[] = '<b>Topic / Thread ID:</b> <code>'.e($targetThreadId).'</code>';
        }

        $lines[] = "<b>Status Grup:</b> {$statusLabel}";
        $lines[] = "<b>Diuji oleh:</b> {$actorLabel}";
        $lines[] = "<b>Waktu Server:</b> {$nowWib} WIB";
        $lines[] = '';
        $lines[] = 'Bot berhasil terhubung dan siap mengirim notifikasi foto absensi untuk divisi terkait.';

        $result = $this->postHtmlMessage(
            chatId: $targetChatId,
            text: implode("\n", $lines),
            threadId: $targetThreadId !== '' ? $targetThreadId : null,
            logContext: [
                'type' => 'test_send_group',
                'telegram_group_id' => $group->id,
                'group_name' => $group->name,
                'chat_id' => $targetChatId,
                'actor_id' => $actor?->id,
            ],
        );

        if ($result['ok']) {
            return [
                'ok' => true,
                'message' => "Pesan uji berhasil dikirim ke grup {$group->name} ({$targetChatId}).",
            ];
        }

        return [
            'ok' => false,
            'message' => "Gagal mengirim pesan uji ke grup {$group->name}: {$result['error']}",
        ];
    }

    public function formatMessage(Attendance $attendance, string $eventType, ?int $attemptNumber = null): string
    {
        $isClockOut = $eventType === 'clock_out';
        $isMidnight1 = $eventType === 'midnight_check_1';
        $isMidnight2 = $eventType === 'midnight_check_2';
        $isMidnight = $isMidnight1 || $isMidnight2;
        $resolvedAttempt = $attemptNumber ?? max(1, (int) ($attendance->clock_in_count ?? 1));

        $user = $attendance->user;
        $shift = $attendance->shift;
        $office = $attendance->office;

        if ($isMidnight) {
            $slot = $isMidnight2 ? 2 : 1;
            $targets = $user?->midnightCheckpointTargets();
            $targetLabel = $targets !== null ? ($targets[$slot].' WIB') : '';
            $title = $targetLabel !== ''
                ? "ABSEN TENGAH MALAM {$slot} ({$targetLabel})"
                : "ABSEN TENGAH MALAM {$slot}";
        } elseif ($isClockOut) {
            $title = 'ABSEN PULANG (CLOCK-OUT)';
        } else {
            $title = $resolvedAttempt > 1
                ? "ABSEN MASUK (CLOCK-IN) - Absen Ulang #{$resolvedAttempt}"
                : 'ABSEN MASUK (CLOCK-IN)';
        }

        $employeeName = e($user?->name ?? 'Karyawan');
        $employeeCode = e($user?->employee_code ?? '-');
        $division = e($user?->division ?? '-');
        $shiftLabel = $shift !== null
            ? e($shift->name.' ('.$shift->formattedTimeRange().')')
            : '-';
        $workDate = e($attendance->work_date->translatedFormat('d M Y'));
        $officeName = e($office?->name ?? 'Lokasi Kantor');

        $lines = [
            "<b>{$title}</b>",
            '',
            "<b>Karyawan:</b> {$employeeName} ({$employeeCode})",
            "<b>Divisi:</b> {$division}",
            "<b>Tanggal Kerja:</b> {$workDate}",
            "<b>Shift:</b> {$shiftLabel}",
        ];

        if ($isMidnight) {
            $slot = $isMidnight2 ? 2 : 1;
            $recordedAt = $isMidnight2 ? $attendance->midnight_check_2_at : $attendance->midnight_check_1_at;
            $lateMinutes = (int) ($isMidnight2 ? $attendance->midnight_check_2_late_minutes : $attendance->midnight_check_1_late_minutes);
            $distance = $isMidnight2 ? $attendance->midnight_check_2_distance_meters : $attendance->midnight_check_1_distance_meters;
            $lat = $isMidnight2 ? $attendance->midnight_check_2_lat : $attendance->midnight_check_1_lat;
            $lng = $isMidnight2 ? $attendance->midnight_check_2_lng : $attendance->midnight_check_1_lng;
            $checkpointOffice = $isMidnight2
                ? ($attendance->midnightCheck2Office ?? $office)
                : ($attendance->midnightCheck1Office ?? $office);
            $checkpointOfficeName = e($checkpointOffice?->name ?? 'Lokasi Kantor');

            $timeLabel = $recordedAt?->format('H:i:s') ?? '--:--:--';
            $statusText = $lateMinutes > 0
                ? "Tercatat (+{$lateMinutes} menit, Bebas Denda)"
                : 'Tercatat (Shift Malam, Bebas Telat & Denda)';
            $distanceLabel = $distance !== null ? " ({$distance}m)" : '';

            $lines[] = "<b>Waktu Checkpoint {$slot}:</b> {$timeLabel} WIB";
            $lines[] = "<b>Status:</b> {$statusText}";
            $lines[] = "<b>Lokasi:</b> {$checkpointOfficeName}{$distanceLabel}";

            if ($lat !== null && $lng !== null) {
                $coords = sprintf('%.6f, %.6f', (float) $lat, (float) $lng);
                $lines[] = "<b>Koordinat:</b> <code>{$coords}</code>";
            }
        } elseif ($isClockOut) {
            $clockInTime = $attendance->clock_in_at?->format('H:i:s') ?? '--:--:--';
            $clockOutTime = $attendance->resolvedClockOutAt()?->format('H:i:s') ?? '--:--:--';
            $duration = e($attendance->formattedWorkDuration() ?? '-');
            $clockOutOffice = $attendance->resolvedClockOutOffice() ?? $office;
            $clockOutOfficeName = e($clockOutOffice?->name ?? 'Lokasi Kantor');
            $distanceOut = $attendance->resolvedDistanceOutMeters();
            $distanceOutLabel = $distanceOut !== null
                ? " ({$distanceOut}m)"
                : '';

            $lines[] = "<b>Jam Masuk / Pulang:</b> {$clockInTime} / {$clockOutTime} WIB";
            $lines[] = "<b>Durasi Kerja:</b> {$duration}";
            $lines[] = '<b>Status Pulang:</b> Tercatat (Sesuai Shift)';
            if ($clockOutOffice !== null && $office !== null && $clockOutOffice->id !== $office->id) {
                $lines[] = "<b>Lokasi Pulang:</b> {$clockOutOfficeName}{$distanceOutLabel}";
                $lines[] = "<b>Lokasi Masuk:</b> {$officeName}";
            } else {
                $lines[] = "<b>Lokasi:</b> {$clockOutOfficeName}{$distanceOutLabel}";
            }

            $latOut = $attendance->resolvedLatOut();
            $lngOut = $attendance->resolvedLngOut();
            if ($latOut !== null && $lngOut !== null) {
                $coords = sprintf('%.6f, %.6f', (float) $latOut, (float) $lngOut);
                $lines[] = "<b>Koordinat:</b> <code>{$coords}</code>";
            }
        } else {
            $clockInTime = $attendance->clock_in_at?->format('H:i:s') ?? '--:--:--';
            $statusLabel = e($attendance->status->label());
            $statusSuffix = $attendance->late_minutes > 0
                ? " (+{$attendance->late_minutes} menit)"
                : '';
            $distanceLabel = $attendance->distance_in_meters !== null
                ? " ({$attendance->distance_in_meters}m)"
                : '';

            $lines[] = "<b>Jam Masuk:</b> {$clockInTime} WIB";
            $lines[] = "<b>Status:</b> {$statusLabel}{$statusSuffix}";
            $lines[] = "<b>Lokasi:</b> {$officeName}{$distanceLabel}";

            if ($attendance->lat_in !== null && $attendance->lng_in !== null) {
                $coords = sprintf('%.6f, %.6f', (float) $attendance->lat_in, (float) $attendance->lng_in);
                $lines[] = "<b>Koordinat:</b> <code>{$coords}</code>";
            }

            if ($resolvedAttempt > 1) {
                $lines[] = '<b>Catatan:</b> Pembaruan absen masuk (data terbaru dihitung sebagai absen resmi).';
            }

            if ($attendance->is_flagged) {
                $reason = e($attendance->flag_reason ?? 'Perlu verifikasi HRD');
                $lines[] = "<b>Peringatan:</b> {$reason}";
            }
        }

        return implode("\n", $lines);
    }

    /**
     * @param  array<string, mixed>  $logContext
     * @return array{ok: bool, error: ?string}
     */
    private function postPhotoMessage(
        string $chatId,
        string $caption,
        string $photoBytes,
        string $filename,
        ?string $threadId = null,
        array $logContext = []
    ): array {
        $botToken = trim((string) config('services.telegram.bot_token'));
        $timeout = max(2, (int) config('services.telegram.timeout', 5));

        $payload = [
            'chat_id' => $chatId,
            'caption' => Str::limit($caption, 1020, '...'),
            'parse_mode' => 'HTML',
        ];

        if ($threadId !== null && $threadId !== '' && ctype_digit($threadId)) {
            $payload['message_thread_id'] = (int) $threadId;
        }

        try {
            $response = Http::timeout($timeout)
                ->connectTimeout(min(3, $timeout))
                ->attach('photo', $photoBytes, $filename)
                ->post("https://api.telegram.org/bot{$botToken}/sendPhoto", $payload);

            if (! $response->successful() || $response->json('ok') === false) {
                $description = (string) ($response->json('description') ?? "HTTP {$response->status()}");

                Log::warning('API Telegram sendPhoto mengembalikan respons gagal.', [
                    ...$logContext,
                    'status' => $response->status(),
                    'body' => $response->body(),
                ]);

                return ['ok' => false, 'error' => $description];
            }

            return ['ok' => true, 'error' => null];
        } catch (Throwable $exception) {
            Log::error('Gagal menghubungi API Telegram sendPhoto.', [
                ...$logContext,
                'error' => $exception->getMessage(),
            ]);

            return ['ok' => false, 'error' => 'Koneksi ke API Telegram sendPhoto gagal atau timeout.'];
        }
    }

    /**
     * @param  array<string, mixed>  $logContext
     * @return array{ok: bool, error: ?string}
     */
    private function postHtmlMessage(
        string $chatId,
        string $text,
        ?string $threadId = null,
        array $logContext = []
    ): array {
        $botToken = trim((string) config('services.telegram.bot_token'));
        $timeout = max(2, (int) config('services.telegram.timeout', 5));

        $payload = [
            'chat_id' => $chatId,
            'text' => $text,
            'parse_mode' => 'HTML',
            'disable_web_page_preview' => true,
        ];

        if ($threadId !== null && $threadId !== '' && ctype_digit($threadId)) {
            $payload['message_thread_id'] = (int) $threadId;
        }

        try {
            $response = Http::timeout($timeout)
                ->connectTimeout(min(3, $timeout))
                ->post("https://api.telegram.org/bot{$botToken}/sendMessage", $payload);

            if (! $response->successful() || $response->json('ok') === false) {
                $description = (string) ($response->json('description') ?? "HTTP {$response->status()}");

                Log::warning('API Telegram mengembalikan respons gagal.', [
                    ...$logContext,
                    'status' => $response->status(),
                    'body' => $response->body(),
                ]);

                return ['ok' => false, 'error' => $description];
            }

            return ['ok' => true, 'error' => null];
        } catch (Throwable $exception) {
            Log::error('Gagal menghubungi API Telegram.', [
                ...$logContext,
                'error' => $exception->getMessage(),
            ]);

            return ['ok' => false, 'error' => 'Koneksi ke API Telegram gagal atau timeout.'];
        }
    }
}
