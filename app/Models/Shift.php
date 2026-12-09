<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Database\Factories\ShiftFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'name',
    'start_time',
    'end_time',
    'late_tolerance_minutes',
    'is_overnight',
])]
class Shift extends Model
{
    /** @use HasFactory<ShiftFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'late_tolerance_minutes' => 'integer',
            'is_overnight' => 'boolean',
        ];
    }

    /**
     * @return HasMany<ShiftSchedule, $this>
     */
    public function shiftSchedules(): HasMany
    {
        return $this->hasMany(ShiftSchedule::class);
    }

    /**
     * @return HasMany<Attendance, $this>
     */
    public function attendances(): HasMany
    {
        return $this->hasMany(Attendance::class);
    }

    public function isOvernightShift(): bool
    {
        return (bool) $this->is_overnight || ((string) $this->end_time <= (string) $this->start_time);
    }

    /**
     * Detect Night Shifts whose schedule starts at/after midnight (e.g. 00:00 - 08:00 or 00:00 - 07:00)
     * and ends the same morning rather than starting in the late evening.
     */
    public function startsAtOrAfterMidnight(): bool
    {
        $start = substr((string) $this->start_time, 0, 8);
        $end = substr((string) $this->end_time, 0, 8);

        return $start < '06:00:00' && $end > $start && $end <= '12:00:00';
    }

    public function isNightShift(): bool
    {
        if ($this->isOvernightShift() || $this->startsAtOrAfterMidnight()) {
            return true;
        }

        $normalizedName = strtolower(trim((string) $this->name));

        return preg_match('/(malam|night)/', $normalizedName) === 1;
    }

    /**
     * @return array{start: CarbonImmutable, end: CarbonImmutable}
     */
    public function windowBoundsForWorkDate(string $workDate, ?string $timezone = null): array
    {
        $tz = $timezone ?? config('app.timezone', 'Asia/Jakarta');
        $start = CarbonImmutable::parse($workDate.' '.$this->start_time, $tz);
        $end = CarbonImmutable::parse($workDate.' '.$this->end_time, $tz);

        if ($this->isOvernightShift() && $end->lessThanOrEqualTo($start)) {
            $end = $end->addDay();
        }

        return [
            'start' => $start,
            'end' => $end,
        ];
    }

    /**
     * Resolve effective shift [start, end] bounds for an attendance record.
     * When a 00:00 - 08:00 Night Shift was clocked in early the previous evening (>= 18:00)
     * with work_date matching that evening, shift start & end target 00:00 - 08:00 the next day.
     *
     * @return array{start: CarbonImmutable, end: CarbonImmutable}
     */
    public function windowBoundsForAttendance(
        string $workDate,
        ?CarbonInterface $clockInAt = null,
        ?string $timezone = null
    ): array {
        $tz = $timezone ?? config('app.timezone', 'Asia/Jakarta');
        $effectiveDate = $workDate;

        if ($this->startsAtOrAfterMidnight() && $clockInAt !== null) {
            $clockIn = CarbonImmutable::instance($clockInAt)->setTimezone($tz);
            if ($clockIn->hour >= 18 && $clockIn->toDateString() === $workDate) {
                $effectiveDate = $clockIn->addDay()->toDateString();
            }
        }

        return $this->windowBoundsForWorkDate($effectiveDate, $tz);
    }

    public function formattedTimeRange(): string
    {
        $start = substr((string) $this->start_time, 0, 5);
        $end = substr((string) $this->end_time, 0, 5);
        $crossesNextDay = $this->isOvernightShift() && ! $this->startsAtOrAfterMidnight() && ((string) $this->end_time <= (string) $this->start_time);

        return $crossesNextDay
            ? "{$start} - {$end} (+1 hari)"
            : "{$start} - {$end}";
    }
}
