<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\Shift;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class ShiftResolutionService
{
    public const int DYNAMIC_SHIFT_EARLY_WINDOW_MINUTES = 120;

    /**
     * @var Collection<int, Shift>|null
     */
    private ?Collection $cachedRotationalShifts = null;

    /**
     * @return array{work_date: string, shift: Shift}
     *
     * @throws ValidationException
     */
    public function resolveShiftContextForClockIn(
        User $user,
        ?CarbonInterface $now = null,
        ?int $requestedShiftId = null
    ): array {
        $moment = CarbonImmutable::instance($now ?? now())->setTimezone(config('app.timezone', 'Asia/Jakarta'));

        if ($user->hasDynamicShiftRotation()) {
            return $this->resolveDynamicShiftContext($user, $moment, $requestedShiftId);
        }

        $yesterdayDate = $moment->subDay()->toDateString();
        $todayDate = $moment->toDateString();
        $tomorrowDate = $moment->addDay()->toDateString();

        // Single query fetches yesterday's overnight candidate, today's shift, and tomorrow's 00:00-start night shift.
        $schedules = $user->shiftSchedules()
            ->with('shift')
            ->whereIn('work_date', [$yesterdayDate, $todayDate, $tomorrowDate])
            ->get()
            ->keyBy(fn ($schedule): string => $schedule->work_date->toDateString());

        $yesterdaySchedule = $schedules->get($yesterdayDate);

        if (
            $yesterdaySchedule?->shift !== null
            && $yesterdaySchedule->shift->isNightShift()
            && ! $yesterdaySchedule->shift->startsAtOrAfterMidnight()
        ) {
            $overnightEndAt = $yesterdaySchedule->shift->windowBoundsForWorkDate(
                $yesterdayDate,
                $moment->getTimezone()->getName()
            )['end'];
            $isBeforeNoon = $moment->hour < 12;

            $yesterdayAttendance = $user->attendances()->with('checkout')->forDate($yesterdayDate)->first();
            $canAttachToYesterday = $yesterdayAttendance === null
                || ($yesterdayAttendance->clock_in_at !== null && ! $yesterdayAttendance->hasCheckedOut() && ! $yesterdayAttendance->is_missing_clock_out);

            if ($canAttachToYesterday && ($moment->lessThanOrEqualTo($overnightEndAt) || $isBeforeNoon)) {
                if ($requestedShiftId !== null && $requestedShiftId !== $yesterdaySchedule->shift->id) {
                    throw ValidationException::withMessages([
                        'shift_id' => 'Divisi Anda menggunakan jadwal shift harian yang telah ditetapkan HRD.',
                    ]);
                }

                return [
                    'work_date' => $yesterdayDate,
                    'shift' => $yesterdaySchedule->shift,
                ];
            }
        }

        $tomorrowSchedule = $schedules->get($tomorrowDate);
        if (
            $moment->hour >= 18
            && $tomorrowSchedule?->shift !== null
            && $tomorrowSchedule->shift->startsAtOrAfterMidnight()
        ) {
            if ($requestedShiftId !== null && $requestedShiftId !== $tomorrowSchedule->shift->id) {
                throw ValidationException::withMessages([
                    'shift_id' => 'Divisi Anda menggunakan jadwal shift harian yang telah ditetapkan HRD.',
                ]);
            }

            return [
                'work_date' => $tomorrowDate,
                'shift' => $tomorrowSchedule->shift,
            ];
        }

        $todaySchedule = $schedules->get($todayDate);

        $shift = $todaySchedule?->shift
            ?? Shift::query()->where('name', 'Reguler')->first()
            ?? Shift::query()->orderBy('id')->first();

        if ($shift === null) {
            throw ValidationException::withMessages([
                'shift' => 'Master shift kerja belum tersedia. Hubungi HRD atau Admin.',
            ]);
        }

        if ($requestedShiftId !== null && $requestedShiftId !== $shift->id) {
            throw ValidationException::withMessages([
                'shift_id' => 'Divisi Anda menggunakan jadwal shift harian yang telah ditetapkan HRD.',
            ]);
        }

        return [
            'work_date' => $todayDate,
            'shift' => $shift,
        ];
    }

    /**
     * @return Collection<int, Shift>
     */
    public function resolveDynamicRotationalShifts(): Collection
    {
        if ($this->cachedRotationalShifts !== null) {
            return $this->cachedRotationalShifts;
        }

        $allShifts = Shift::query()
            ->orderBy('start_time')
            ->orderBy('id')
            ->get();

        $namedRotational = $allShifts
            ->filter(fn (Shift $shift): bool => $shift->isOvernightShift() || preg_match('/(pagi|siang|sore|malam|night)/i', trim((string) $shift->name)) === 1)
            ->values();

        if ($namedRotational->isNotEmpty()) {
            return $this->cachedRotationalShifts = $namedRotational;
        }

        $nonRegular = $allShifts
            ->filter(fn (Shift $shift): bool => strtolower(trim((string) $shift->name)) !== 'reguler')
            ->values();

        return $this->cachedRotationalShifts = ($nonRegular->isNotEmpty() ? $nonRegular : $allShifts->values());
    }

    /**
     * @return array<int, array{
     *     id: int,
     *     name: string,
     *     time_range: string,
     *     late_tolerance_minutes: int,
     *     is_overnight: bool,
     *     is_night: bool,
     *     within_window: bool,
     *     recommended: bool
     * }>
     */
    public function getDynamicShiftOptionsForMoment(
        ?CarbonInterface $now = null,
        ?int $recommendedShiftId = null
    ): array {
        $moment = CarbonImmutable::instance($now ?? now())->setTimezone(config('app.timezone', 'Asia/Jakarta'));
        $rotationalShifts = $this->resolveDynamicRotationalShifts();

        if ($rotationalShifts->isEmpty()) {
            return [];
        }

        $candidates = $this->buildDynamicShiftCandidates($rotationalShifts, $moment);

        if ($recommendedShiftId === null) {
            $inWindowCandidates = $candidates->filter(fn (array $candidate): bool => $candidate['is_within_window']);
            $pool = $inWindowCandidates->isNotEmpty() ? $inWindowCandidates : $candidates;
            $recommended = $pool
                ->sortBy([
                    ['distance_to_start_seconds', 'asc'],
                    ['is_started', 'desc'],
                    ['start_at_timestamp', 'asc'],
                ])
                ->first();
            $recommendedShiftId = $recommended['shift']->id ?? null;
        }

        return $rotationalShifts->map(function (Shift $shift) use ($candidates, $recommendedShiftId): array {
            $withinWindow = $candidates->contains(
                fn (array $candidate): bool => $candidate['shift']->id === $shift->id && $candidate['is_within_window']
            );

            return [
                'id' => $shift->id,
                'name' => $shift->name,
                'time_range' => $shift->formattedTimeRange(),
                'late_tolerance_minutes' => $shift->late_tolerance_minutes,
                'is_overnight' => $shift->isOvernightShift(),
                'is_night' => $shift->isNightShift(),
                'within_window' => $withinWindow,
                'recommended' => $shift->id === $recommendedShiftId,
            ];
        })->all();
    }

    public function resolveMinimumClockOutAt(Attendance $attendance): ?CarbonImmutable
    {
        $attendance->loadMissing('shift');

        if ($attendance->shift === null) {
            return null;
        }

        $timezone = config('app.timezone', 'Asia/Jakarta');

        return $attendance->shift->windowBoundsForAttendance(
            $attendance->work_date->toDateString(),
            $attendance->clock_in_at,
            $timezone
        )['end'];
    }

    public function calculateLateMinutes(Shift $shift, string $workDate, CarbonInterface $clockInAt): int
    {
        $timezone = config('app.timezone', 'Asia/Jakarta');
        $actualClockIn = CarbonImmutable::instance($clockInAt)->setTimezone($timezone);

        // Night Shift activities occurring before 12:00 WIB are part of the Night Shift cycle with no late label or penalty.
        if ($shift->isNightShift() && $actualClockIn->hour < 12) {
            return 0;
        }

        $shiftStartAt = $shift->windowBoundsForAttendance($workDate, $actualClockIn, $timezone)['start'];

        if ($actualClockIn->lessThanOrEqualTo($shiftStartAt)) {
            return 0;
        }

        $toleranceMinutes = max(0, (int) $shift->late_tolerance_minutes);
        $toleranceDeadline = $shiftStartAt->addMinutes($toleranceMinutes);

        if ($actualClockIn->lessThanOrEqualTo($toleranceDeadline)) {
            return 0;
        }

        return (int) ceil($toleranceDeadline->diffInSeconds($actualClockIn) / 60);
    }

    /**
     * @return array{work_date: string, shift: Shift}
     *
     * @throws ValidationException
     */
    private function resolveDynamicShiftContext(User $user, CarbonImmutable $moment, ?int $requestedShiftId = null): array
    {
        $rotationalShifts = $this->resolveDynamicRotationalShifts();

        if ($rotationalShifts->isEmpty()) {
            throw ValidationException::withMessages([
                'shift' => 'Master shift rotasi (Pagi, Siang, Malam) belum tersedia. Hubungi HRD atau Admin.',
            ]);
        }

        $timezone = $moment->getTimezone()->getName();
        $todayDate = $moment->toDateString();
        $yesterdayDate = $moment->subDay()->toDateString();
        $tomorrowDate = $moment->addDay()->toDateString();

        if ($requestedShiftId !== null) {
            /** @var Shift|null $requestedShift */
            $requestedShift = $rotationalShifts->firstWhere('id', $requestedShiftId);

            if ($requestedShift === null) {
                throw ValidationException::withMessages([
                    'shift_id' => 'Divisi NOC, Admin, dan Helpdesk hanya dapat memilih Shift Pagi, Siang, atau Malam.',
                ]);
            }

            $workDate = $todayDate;

            if ($requestedShift->startsAtOrAfterMidnight()) {
                // Early evening clock-ins (>= 18:00) for 00:00-start Night Shifts belong to tomorrow's shift date.
                $workDate = $moment->hour >= 18 ? $tomorrowDate : $todayDate;
            } elseif ($requestedShift->isNightShift()) {
                $yesterdayEnd = $requestedShift->windowBoundsForWorkDate($yesterdayDate, $timezone)['end'];
                $isBeforeNoon = $moment->hour < 12;
                $yesterdayAttendance = $user->attendances()->with('checkout')->forDate($yesterdayDate)->first();
                $canAttachToYesterday = $yesterdayAttendance === null
                    || ($yesterdayAttendance->clock_in_at !== null && ! $yesterdayAttendance->hasCheckedOut() && ! $yesterdayAttendance->is_missing_clock_out);

                if ($canAttachToYesterday && ($moment->lessThanOrEqualTo($yesterdayEnd) || $isBeforeNoon)) {
                    $workDate = $yesterdayDate;
                }
            }

            return [
                'work_date' => $workDate,
                'shift' => $requestedShift,
            ];
        }

        // Respect saved division/individual ShiftSchedule when no manual override shift_id was submitted.
        $schedules = $user->shiftSchedules()
            ->with('shift')
            ->whereIn('work_date', [$yesterdayDate, $todayDate, $tomorrowDate])
            ->get()
            ->keyBy(fn ($schedule): string => $schedule->work_date->toDateString());

        $yesterdaySchedule = $schedules->get($yesterdayDate);
        if (
            $yesterdaySchedule?->shift !== null
            && $yesterdaySchedule->shift->isNightShift()
            && ! $yesterdaySchedule->shift->startsAtOrAfterMidnight()
            && $rotationalShifts->contains('id', $yesterdaySchedule->shift->id)
        ) {
            $yesterdayEnd = $yesterdaySchedule->shift->windowBoundsForWorkDate($yesterdayDate, $timezone)['end'];
            $isBeforeNoon = $moment->hour < 12;
            $yesterdayAttendance = $user->attendances()->with('checkout')->forDate($yesterdayDate)->first();
            $canAttachToYesterday = $yesterdayAttendance === null
                || ($yesterdayAttendance->clock_in_at !== null && ! $yesterdayAttendance->hasCheckedOut() && ! $yesterdayAttendance->is_missing_clock_out);

            if ($canAttachToYesterday && ($moment->lessThanOrEqualTo($yesterdayEnd) || $isBeforeNoon)) {
                return [
                    'work_date' => $yesterdayDate,
                    'shift' => $yesterdaySchedule->shift,
                ];
            }
        }

        $tomorrowSchedule = $schedules->get($tomorrowDate);
        if (
            $moment->hour >= 18
            && $tomorrowSchedule?->shift !== null
            && $tomorrowSchedule->shift->startsAtOrAfterMidnight()
            && $rotationalShifts->contains('id', $tomorrowSchedule->shift->id)
        ) {
            return [
                'work_date' => $tomorrowDate,
                'shift' => $tomorrowSchedule->shift,
            ];
        }

        $todaySchedule = $schedules->get($todayDate);
        if ($todaySchedule?->shift !== null && $rotationalShifts->contains('id', $todaySchedule->shift->id)) {
            return [
                'work_date' => $todayDate,
                'shift' => $todaySchedule->shift,
            ];
        }

        $candidates = $this->buildDynamicShiftCandidates($rotationalShifts, $moment);
        $inWindowCandidates = $candidates->filter(fn (array $candidate): bool => $candidate['is_within_window']);
        $pool = $inWindowCandidates->isNotEmpty() ? $inWindowCandidates : $candidates;

        $selected = $pool
            ->sortBy([
                ['distance_to_start_seconds', 'asc'],
                ['is_started', 'desc'],
                ['start_at_timestamp', 'asc'],
            ])
            ->first();

        return [
            'work_date' => $selected['work_date'],
            'shift' => $selected['shift'],
        ];
    }

    /**
     * @param  Collection<int, Shift>  $rotationalShifts
     * @return Collection<int, array{
     *     work_date: string,
     *     shift: Shift,
     *     start_at_timestamp: int,
     *     is_within_window: bool,
     *     is_started: int,
     *     distance_to_start_seconds: int
     * }>
     */
    private function buildDynamicShiftCandidates(Collection $rotationalShifts, CarbonImmutable $moment): Collection
    {
        $timezone = $moment->getTimezone()->getName();
        $todayDate = $moment->toDateString();
        $yesterdayDate = $moment->subDay()->toDateString();
        $tomorrowDate = $moment->addDay()->toDateString();
        $candidates = collect();

        foreach ($rotationalShifts as $shift) {
            if ($shift->startsAtOrAfterMidnight()) {
                $datesToEvaluate = [$todayDate, $tomorrowDate];
            } elseif ($shift->isOvernightShift()) {
                $datesToEvaluate = [$yesterdayDate, $todayDate];
            } else {
                $datesToEvaluate = [$todayDate];
            }

            foreach ($datesToEvaluate as $workDate) {
                $bounds = $shift->windowBoundsForWorkDate($workDate, $timezone);
                $windowStart = $bounds['start']->subMinutes(self::DYNAMIC_SHIFT_EARLY_WINDOW_MINUTES);
                $windowEnd = $bounds['end'];

                $candidates->push([
                    'work_date' => $workDate,
                    'shift' => $shift,
                    'start_at_timestamp' => $bounds['start']->timestamp,
                    'is_within_window' => $moment->betweenIncluded($windowStart, $windowEnd),
                    'is_started' => $moment->greaterThanOrEqualTo($bounds['start']) ? 1 : 0,
                    'distance_to_start_seconds' => (int) abs($moment->diffInSeconds($bounds['start'])),
                ]);
            }
        }

        return $candidates;
    }
}
