<?php

namespace App\Jobs;

use App\Models\Attendance;
use App\Services\TelegramNotificationService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SendAttendanceTelegramNotificationJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [5, 15, 30];
    }

    public function __construct(
        public readonly int $attendanceId,
        public readonly string $eventType,
        public readonly ?int $attemptNumber = null,
    ) {}

    public function handle(TelegramNotificationService $telegramService): void
    {
        $attendance = Attendance::query()
            ->with([
                'user:id,employee_code,name,division,role',
                'office:id,name',
                'clockOutOffice:id,name',
                'checkout.office:id,name',
                'midnightCheck1Office:id,name',
                'midnightCheck2Office:id,name',
                'shift:id,name,start_time,end_time,is_overnight',
            ])
            ->find($this->attendanceId);

        if ($attendance === null) {
            return;
        }

        $telegramService->sendAttendanceNotification($attendance, $this->eventType, $this->attemptNumber);
    }
}
