<?php

namespace App\Services;

use App\Jobs\SendAttendanceTelegramNotificationJob;
use App\Models\Attendance;
use App\Models\TelegramGroup;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class TelegramNotificationService
{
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
    public function dispatchAttendanceNotification(Attendance $attendance, string $eventType): void
    {
        if (! $this->isBotConfigured()) {
            return;
        }

        $attendance->loadMissing('user:id,division');

        if ($this->resolveDestinationForDivision($attendance->user?->division) === null) {
            return;
        }

        try {
            if ((bool) config('services.telegram.use_queue', false)) {
                SendAttendanceTelegramNotificationJob::dispatch($attendance->id, $eventType)->afterCommit();

                return;
            }

            $attendanceId = $attendance->id;
            $dispatched = false;

            app()->terminating(function () use (&$dispatched, $attendanceId, $eventType): void {
                if ($dispatched) {
                    return;
                }

                $dispatched = true;

                (new SendAttendanceTelegramNotificationJob($attendanceId, $eventType))->handle(app(self::class));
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
     * Send formatted HTML notification to Telegram Bot API. Never throws unhandled exceptions.
     */
    public function sendAttendanceNotification(Attendance $attendance, string $eventType): bool
    {
        if (! $this->isBotConfigured()) {
            return false;
        }

        $attendance->loadMissing([
            'user:id,employee_code,name,division,role',
            'office:id,name',
            'shift:id,name,start_time,end_time,is_overnight',
        ]);

        $destination = $this->resolveDestinationForDivision($attendance->user?->division);

        if ($destination === null) {
            return false;
        }

        $result = $this->postHtmlMessage(
            chatId: $destination['chat_id'],
            text: $this->formatMessage($attendance, $eventType),
            threadId: $destination['thread_id'],
            logContext: [
                'attendance_id' => $attendance->id,
                'event_type' => $eventType,
                'division' => $attendance->user?->division,
                'group_name' => $destination['group_name'],
                'destination_source' => $destination['source'],
            ],
        );

        return $result['ok'];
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
        $lines[] = 'Bot berhasil terhubung dan siap mengirim notifikasi absensi untuk divisi terkait.';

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

    public function formatMessage(Attendance $attendance, string $eventType): string
    {
        $isClockOut = $eventType === 'clock_out';
        $title = $isClockOut ? 'ABSEN PULANG (CLOCK-OUT)' : 'ABSEN MASUK (CLOCK-IN)';
        $user = $attendance->user;
        $shift = $attendance->shift;
        $office = $attendance->office;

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

        if ($isClockOut) {
            $clockInTime = $attendance->clock_in_at?->format('H:i:s') ?? '--:--:--';
            $clockOutTime = $attendance->clock_out_at?->format('H:i:s') ?? '--:--:--';
            $duration = e($attendance->formattedWorkDuration() ?? '-');
            $lines[] = "<b>Jam Masuk / Pulang:</b> {$clockInTime} / {$clockOutTime} WIB";
            $lines[] = "<b>Durasi Kerja:</b> {$duration}";
            $lines[] = "<b>Lokasi:</b> {$officeName}";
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
