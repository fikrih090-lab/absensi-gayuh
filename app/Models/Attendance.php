<?php

namespace App\Models;

use App\Casts\DateOnlyCast;
use App\Enums\AttendanceStatus;
use Carbon\CarbonInterface;
use Database\Factories\AttendanceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'user_id',
    'office_id',
    'shift_id',
    'work_date',
    'clock_in_at',
    'clock_in_count',
    'clock_out_at',
    'is_missing_clock_out',
    'lat_in',
    'lng_in',
    'accuracy_in',
    'distance_in_meters',
    'photo_in_path',
    'lat_out',
    'lng_out',
    'photo_out_path',
    'late_minutes',
    'status',
    'device_info',
    'ip_address',
    'is_flagged',
    'flag_reason',
])]
class Attendance extends Model
{
    /** @use HasFactory<AttendanceFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'work_date' => DateOnlyCast::class,
            'clock_in_at' => 'datetime',
            'clock_in_count' => 'integer',
            'clock_out_at' => 'datetime',
            'is_missing_clock_out' => 'boolean',
            'lat_in' => 'decimal:8',
            'lng_in' => 'decimal:8',
            'accuracy_in' => 'float',
            'distance_in_meters' => 'integer',
            'lat_out' => 'decimal:8',
            'lng_out' => 'decimal:8',
            'late_minutes' => 'integer',
            'status' => AttendanceStatus::class,
            'is_flagged' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<OfficeLocation, $this>
     */
    public function office(): BelongsTo
    {
        return $this->belongsTo(OfficeLocation::class, 'office_id');
    }

    /**
     * @return BelongsTo<Shift, $this>
     */
    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class);
    }

    /**
     * @return HasMany<AttendancePenalty, $this>
     */
    public function penalties(): HasMany
    {
        return $this->hasMany(AttendancePenalty::class);
    }

    /**
     * @return HasMany<AttendanceClockInLog, $this>
     */
    public function clockInLogs(): HasMany
    {
        return $this->hasMany(AttendanceClockInLog::class);
    }

    public function photoInUrl(): ?string
    {
        return $this->photo_in_path
            ? route('media.attendance', ['attendance' => $this->id, 'type' => 'in'])
            : null;
    }

    public function photoOutUrl(): ?string
    {
        return $this->photo_out_path
            ? route('media.attendance', ['attendance' => $this->id, 'type' => 'out'])
            : null;
    }

    public function workDurationMinutes(): ?int
    {
        if ($this->clock_in_at === null || $this->clock_out_at === null) {
            return null;
        }

        return (int) max(0, $this->clock_in_at->diffInMinutes($this->clock_out_at, false));
    }

    public function formattedWorkDuration(): ?string
    {
        $minutes = $this->workDurationMinutes();

        if ($minutes === null) {
            return null;
        }

        return sprintf('%dj %dm', intdiv($minutes, 60), $minutes % 60);
    }

    /**
     * @param  Builder<Attendance>  $query
     * @return Builder<Attendance>
     */
    public function scopeFlagged(Builder $query): Builder
    {
        return $query->where('is_flagged', true);
    }

    /**
     * @param  Builder<Attendance>  $query
     * @return Builder<Attendance>
     */
    public function scopeMissingClockOut(Builder $query): Builder
    {
        return $query->where('is_missing_clock_out', true);
    }

    /**
     * @param  Builder<Attendance>  $query
     * @return Builder<Attendance>
     */
    public function scopeForDate(Builder $query, CarbonInterface|string $date): Builder
    {
        $dateString = $date instanceof CarbonInterface ? $date->toDateString() : $date;

        return $query->where('work_date', $dateString);
    }

    /**
     * @param  Builder<Attendance>  $query
     * @return Builder<Attendance>
     */
    public function scopeBetweenDates(Builder $query, CarbonInterface|string $start, CarbonInterface|string $end): Builder
    {
        $startStr = $start instanceof CarbonInterface ? $start->toDateString() : $start;
        $endStr = $end instanceof CarbonInterface ? $end->toDateString() : $end;

        return $query->whereBetween('work_date', [$startStr, $endStr]);
    }

    /**
     * Rolling window lookup supports overnight shifts whose clock-out happens the next calendar day.
     *
     * @param  Builder<Attendance>  $query
     * @return Builder<Attendance>
     */
    public function scopeOpenWithinHours(Builder $query, int $hours = 16, ?CarbonInterface $referenceTime = null): Builder
    {
        $now = $referenceTime ?? now();

        return $query
            ->whereNotNull('clock_in_at')
            ->whereNull('clock_out_at')
            ->where('is_missing_clock_out', false)
            ->where('clock_in_at', '>=', $now->copy()->subHours($hours))
            ->latest('clock_in_at');
    }
}
