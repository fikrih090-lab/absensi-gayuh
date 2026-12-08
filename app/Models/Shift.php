<?php

namespace App\Models;

use Carbon\CarbonImmutable;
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

    public function isNightShift(): bool
    {
        if ($this->isOvernightShift()) {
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

    public function formattedTimeRange(): string
    {
        $start = substr((string) $this->start_time, 0, 5);
        $end = substr((string) $this->end_time, 0, 5);

        return $this->isOvernightShift()
            ? "{$start} - {$end} (+1 hari)"
            : "{$start} - {$end}";
    }
}
