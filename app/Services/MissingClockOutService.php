<?php

namespace App\Services;

use App\Enums\PenaltyRuleType;
use App\Models\Attendance;
use App\Models\PenaltyRule;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class MissingClockOutService
{
    public const int OVERNIGHT_TOLERANCE_HOURS = 4;

    public const int REGULAR_OVERTIME_TOLERANCE_HOURS = 18;

    public function __construct(
        private readonly PenaltyService $penaltyService,
    ) {}

    /**
     * Resolve the exact WIB deadline after which an unclosed attendance is considered missing clock-out.
     * Overnight shifts retain shift end + 4h tolerance; regular/day/afternoon shifts get up to 18h overtime
     * tolerance from clock-in (capped at the next day's shift start).
     */
    public function resolveCutoffAt(Attendance $attendance, ?string $timezone = null): CarbonImmutable
    {
        $tz = $timezone ?? config('app.timezone', 'Asia/Jakarta');
        $shift = $attendance->relationLoaded('shift') ? $attendance->shift : $attendance->shift()->first();
        $workDate = $attendance->work_date->toDateString();

        $clockInAt = $attendance->clock_in_at !== null
            ? CarbonImmutable::instance($attendance->clock_in_at)->setTimezone($tz)
            : CarbonImmutable::parse($workDate.' 00:00:00', $tz);

        if ($shift !== null && $shift->isNightShift()) {
            $bounds = $shift->windowBoundsForAttendance($workDate, $attendance->clock_in_at, $tz);

            return $bounds['end']->addHours(self::OVERNIGHT_TOLERANCE_HOURS);
        }

        if ($shift !== null) {
            $bounds = $shift->windowBoundsForAttendance($workDate, $attendance->clock_in_at, $tz);
            $overtimeDeadline = $clockInAt->addHours(self::REGULAR_OVERTIME_TOLERANCE_HOURS);
            $nextDayShiftStart = $bounds['start']->addDay();

            return $overtimeDeadline->lessThan($nextDayShiftStart)
                ? $overtimeDeadline
                : $nextDayShiftStart;
        }

        return $clockInAt->addHours(self::REGULAR_OVERTIME_TOLERANCE_HOURS);
    }

    public function isWithinOvertimeGraceWindow(Attendance $attendance, CarbonImmutable $now, ?string $timezone = null): bool
    {
        return $now->lessThanOrEqualTo($this->resolveCutoffAt($attendance, $timezone));
    }

    /**
     * Mark open attendances from prior work dates as missing clock-out and apply the active no_clock_out rule idempotently.
     *
     * @return array{checked: int, marked: int, skipped_overnight: int, penalties_recorded: int}
     */
    public function process(?CarbonInterface $referenceTime = null): array
    {
        $timezone = config('app.timezone', 'Asia/Jakarta');
        $now = CarbonImmutable::instance($referenceTime ?? now())->setTimezone($timezone);
        $todayDate = $now->toDateString();

        $activeRule = PenaltyRule::query()
            ->active()
            ->where(function ($query): void {
                $query->where('rule_type', PenaltyRuleType::NoClockOut)
                    ->orWhere('code', PenaltyRule::CODE_NO_CLOCK_OUT);
            })
            ->orderBy('id')
            ->first();

        $checked = 0;
        $marked = 0;
        $skippedOvernight = 0;
        $penaltiesRecorded = 0;

        Attendance::query()
            ->with('shift:id,name,start_time,end_time,is_overnight')
            ->where('work_date', '<', $todayDate)
            ->whereNotNull('clock_in_at')
            ->whereNull('clock_out_at')
            ->whereDoesntHave('checkout')
            ->where('is_missing_clock_out', false)
            ->chunkById(200, function ($attendances) use (
                $now,
                $timezone,
                $activeRule,
                &$checked,
                &$marked,
                &$skippedOvernight,
                &$penaltiesRecorded
            ): void {
                foreach ($attendances as $attendance) {
                    $checked++;

                    if ($this->isWithinOvertimeGraceWindow($attendance, $now, $timezone)) {
                        $skippedOvernight++;

                        continue;
                    }

                    $result = DB::transaction(function () use ($attendance, $activeRule): array {
                        $locked = Attendance::query()
                            ->with('checkout')
                            ->whereKey($attendance->id)
                            ->lockForUpdate()
                            ->first();

                        if (
                            $locked === null
                            || $locked->clock_in_at === null
                            || $locked->hasCheckedOut()
                            || $locked->is_missing_clock_out
                        ) {
                            return ['marked' => false, 'penalty_created' => false];
                        }

                        $locked->update(['is_missing_clock_out' => true]);

                        $penaltyCreated = false;
                        if ($activeRule !== null) {
                            $penalty = $this->penaltyService->recordMissingClockOutPenalty($locked, $activeRule);
                            $penaltyCreated = $penalty?->wasRecentlyCreated ?? false;
                        }

                        return ['marked' => true, 'penalty_created' => $penaltyCreated];
                    });

                    if ($result['marked']) {
                        $marked++;
                    }
                    if ($result['penalty_created']) {
                        $penaltiesRecorded++;
                    }
                }
            });

        if ($marked > 0) {
            Cache::forget('admin.nav.badges');
            NotificationBellService::flushCache();
        }

        return [
            'checked' => $checked,
            'marked' => $marked,
            'skipped_overnight' => $skippedOvernight,
            'penalties_recorded' => $penaltiesRecorded,
        ];
    }
}
