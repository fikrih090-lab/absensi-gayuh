<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\AttendancePenalty;
use App\Models\LeaveRequest;
use App\Models\OvertimeRequest;
use Illuminate\Support\Facades\Cache;

class AdminBadgeService
{
    public const string CACHE_KEY = 'admin.nav.badges';

    private const int TTL_SECONDS = 30;

    /**
     * Request-scoped memoization avoids hitting the database cache store twice on dashboard loads.
     *
     * @var array{pending: int, pending_overtimes: int, flagged: int, missing_clock_out: int, active_penalties: int}|null
     */
    private ?array $resolved = null;

    /**
     * @return array{pending: int, pending_overtimes: int, flagged: int, missing_clock_out: int, active_penalties: int}
     */
    public function get(): array
    {
        if ($this->resolved !== null) {
            return $this->resolved;
        }

        $this->resolved = Cache::remember(self::CACHE_KEY, self::TTL_SECONDS, function (): array {
            $now = now(config('app.timezone', 'Asia/Jakarta'));

            return [
                'pending' => LeaveRequest::query()->pending()->count(),
                'pending_overtimes' => OvertimeRequest::query()->pending()->count(),
                'flagged' => Attendance::query()
                    ->flagged()
                    ->where('work_date', '>=', $now->copy()->subDays(7)->toDateString())
                    ->count(),
                'missing_clock_out' => Attendance::query()
                    ->missingClockOut()
                    ->where('work_date', '>=', $now->copy()->subDays(30)->toDateString())
                    ->count(),
                'active_penalties' => AttendancePenalty::query()
                    ->active()
                    ->whereBetween('penalty_date', [
                        $now->copy()->startOfMonth()->toDateString(),
                        $now->copy()->endOfMonth()->toDateString(),
                    ])
                    ->count(),
            ];
        });

        return $this->resolved;
    }

    public function forget(): void
    {
        $this->resolved = null;
        Cache::forget(self::CACHE_KEY);
        NotificationBellService::flushCache();
    }
}
