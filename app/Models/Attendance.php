<?php

namespace App\Models;

use App\Casts\DateOnlyCast;
use App\Enums\AttendanceStatus;
use App\Services\MissingClockOutService;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Database\Factories\AttendanceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable([
    'user_id',
    'office_id',
    'clock_out_office_id',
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
    'midnight_check_1_at',
    'midnight_check_1_lat',
    'midnight_check_1_lng',
    'midnight_check_1_distance_meters',
    'midnight_check_1_office_id',
    'midnight_check_1_photo_path',
    'midnight_check_1_late_minutes',
    'midnight_check_2_at',
    'midnight_check_2_lat',
    'midnight_check_2_lng',
    'midnight_check_2_distance_meters',
    'midnight_check_2_office_id',
    'midnight_check_2_photo_path',
    'midnight_check_2_late_minutes',
    'lat_out',
    'lng_out',
    'distance_out_meters',
    'photo_out_path',
    'late_minutes',
    'status',
    'device_info',
    'ip_address',
    'is_flagged',
    'flag_reason',
    'notes',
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
            'midnight_check_1_at' => 'datetime',
            'midnight_check_1_lat' => 'decimal:8',
            'midnight_check_1_lng' => 'decimal:8',
            'midnight_check_1_distance_meters' => 'integer',
            'midnight_check_1_late_minutes' => 'integer',
            'midnight_check_2_at' => 'datetime',
            'midnight_check_2_lat' => 'decimal:8',
            'midnight_check_2_lng' => 'decimal:8',
            'midnight_check_2_distance_meters' => 'integer',
            'midnight_check_2_late_minutes' => 'integer',
            'lat_out' => 'decimal:8',
            'lng_out' => 'decimal:8',
            'distance_out_meters' => 'integer',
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
     * @return BelongsTo<OfficeLocation, $this>
     */
    public function clockOutOffice(): BelongsTo
    {
        return $this->belongsTo(OfficeLocation::class, 'clock_out_office_id');
    }

    /**
     * @return BelongsTo<OfficeLocation, $this>
     */
    public function midnightCheck1Office(): BelongsTo
    {
        return $this->belongsTo(OfficeLocation::class, 'midnight_check_1_office_id');
    }

    /**
     * @return BelongsTo<OfficeLocation, $this>
     */
    public function midnightCheck2Office(): BelongsTo
    {
        return $this->belongsTo(OfficeLocation::class, 'midnight_check_2_office_id');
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
     * @return HasOne<AttendanceCheckout, $this>
     */
    public function checkout(): HasOne
    {
        return $this->hasOne(AttendanceCheckout::class, 'attendance_id');
    }

    /**
     * @return HasMany<AttendanceClockInLog, $this>
     */
    public function clockInLogs(): HasMany
    {
        return $this->hasMany(AttendanceClockInLog::class);
    }

    /**
     * @return HasMany<OvertimeRequest, $this>
     */
    public function overtimeRequests(): HasMany
    {
        return $this->hasMany(OvertimeRequest::class, 'attendance_id');
    }

    public function approvedOvertimeMinutes(): int
    {
        if ($this->relationLoaded('overtimeRequests')) {
            return (int) $this->overtimeRequests->sum(fn (OvertimeRequest $row): int => $row->effectiveMinutes());
        }

        return (int) $this->overtimeRequests()
            ->approved()
            ->get(['requested_minutes', 'approved_minutes', 'status'])
            ->sum(fn (OvertimeRequest $row): int => $row->effectiveMinutes());
    }

    public function formattedApprovedOvertime(): ?string
    {
        $minutes = $this->approvedOvertimeMinutes();
        if ($minutes <= 0) {
            return null;
        }

        $hours = intdiv($minutes, 60);
        $mins = $minutes % 60;

        return sprintf('%dj %dm', $hours, $mins);
    }

    /**
     * Resolve check-out timestamp from the dedicated attendance_checkouts table first, falling back to legacy column.
     */
    public function resolvedClockOutAt(): ?CarbonInterface
    {
        $checkout = $this->resolveCheckoutRelation();

        if ($checkout?->checked_out_at !== null) {
            return $checkout->checked_out_at;
        }

        $raw = $this->getRawOriginal('clock_out_at');

        if ($raw instanceof CarbonInterface) {
            return $raw;
        }

        return $raw !== null ? $this->asDateTime($raw) : null;
    }

    public function resolvedClockOutOffice(): ?OfficeLocation
    {
        $checkout = $this->resolveCheckoutRelation();

        if ($checkout !== null) {
            return $checkout->relationLoaded('office')
                ? $checkout->office
                : $checkout->office()->first();
        }

        if ($this->relationLoaded('clockOutOffice')) {
            return $this->clockOutOffice;
        }

        if ($this->getRawOriginal('clock_out_office_id') !== null) {
            return $this->clockOutOffice()->first();
        }

        return null;
    }

    public function resolvedClockOutOfficeId(): ?int
    {
        $checkout = $this->resolveCheckoutRelation();

        if ($checkout?->office_id !== null) {
            return (int) $checkout->office_id;
        }

        $raw = $this->getRawOriginal('clock_out_office_id');

        return $raw !== null ? (int) $raw : null;
    }

    public function resolvedDistanceOutMeters(): ?int
    {
        $checkout = $this->resolveCheckoutRelation();

        if ($checkout?->distance_out_meters !== null) {
            return (int) $checkout->distance_out_meters;
        }

        $raw = $this->getRawOriginal('distance_out_meters');

        return $raw !== null ? (int) $raw : null;
    }

    public function resolvedLatOut(): ?string
    {
        $checkout = $this->resolveCheckoutRelation();

        if ($checkout?->lat_out !== null) {
            return (string) $checkout->lat_out;
        }

        $raw = $this->getRawOriginal('lat_out');

        return $raw !== null ? (string) $raw : null;
    }

    public function resolvedLngOut(): ?string
    {
        $checkout = $this->resolveCheckoutRelation();

        if ($checkout?->lng_out !== null) {
            return (string) $checkout->lng_out;
        }

        $raw = $this->getRawOriginal('lng_out');

        return $raw !== null ? (string) $raw : null;
    }

    public function resolvedPhotoOutPath(): ?string
    {
        $checkout = $this->resolveCheckoutRelation();

        if ($checkout?->photo_out_path !== null && $checkout->photo_out_path !== '') {
            return $checkout->photo_out_path;
        }

        $raw = $this->getRawOriginal('photo_out_path');

        return is_string($raw) && $raw !== '' ? $raw : null;
    }

    public function hasCheckedOut(): bool
    {
        return $this->resolvedClockOutAt() !== null;
    }

    /**
     * Never report an active shift as missing clock-out before its effective shift end + grace/overtime cutoff passes.
     */
    public function isEffectivelyMissingClockOut(?CarbonInterface $referenceTime = null): bool
    {
        if (! $this->is_missing_clock_out || $this->hasCheckedOut()) {
            return false;
        }

        $timezone = config('app.timezone', 'Asia/Jakarta');
        $now = CarbonImmutable::instance($referenceTime ?? now())->setTimezone($timezone);

        return ! app(MissingClockOutService::class)->isWithinOvertimeGraceWindow($this, $now, $timezone);
    }

    private function resolveCheckoutRelation(): ?AttendanceCheckout
    {
        if ($this->relationLoaded('checkout')) {
            return $this->getRelation('checkout');
        }

        if (! $this->exists) {
            return null;
        }

        return $this->checkout;
    }

    /**
     * Transparently expose check-out timestamp from attendance_checkouts for consumers reading $attendance->clock_out_at.
     *
     * @return Attribute<?CarbonInterface, mixed>
     */
    protected function clockOutAt(): Attribute
    {
        return Attribute::make(
            get: function (mixed $value): ?CarbonInterface {
                $checkoutAt = $this->resolveCheckoutRelation()?->checked_out_at;
                if ($checkoutAt !== null) {
                    return $checkoutAt;
                }

                if ($value instanceof CarbonInterface) {
                    return $value;
                }

                return $value !== null ? $this->asDateTime($value) : null;
            },
        );
    }

    /**
     * @return Attribute<?string, mixed>
     */
    protected function photoOutPath(): Attribute
    {
        return Attribute::make(
            get: fn (mixed $value): ?string => $this->resolveCheckoutRelation()?->photo_out_path
                ?? (is_string($value) && $value !== '' ? $value : null),
        );
    }

    /**
     * @return Attribute<?int, mixed>
     */
    protected function clockOutOfficeId(): Attribute
    {
        return Attribute::make(
            get: fn (mixed $value): ?int => $this->resolveCheckoutRelation()?->office_id
                ?? ($value !== null ? (int) $value : null),
        );
    }

    /**
     * @return Attribute<?int, mixed>
     */
    protected function distanceOutMeters(): Attribute
    {
        return Attribute::make(
            get: fn (mixed $value): ?int => $this->resolveCheckoutRelation()?->distance_out_meters
                ?? ($value !== null ? (int) $value : null),
        );
    }

    /**
     * @return Attribute<?string, mixed>
     */
    protected function latOut(): Attribute
    {
        return Attribute::make(
            get: fn (mixed $value): ?string => $this->resolveCheckoutRelation()?->lat_out
                ?? ($value !== null ? (string) $value : null),
        );
    }

    /**
     * @return Attribute<?string, mixed>
     */
    protected function lngOut(): Attribute
    {
        return Attribute::make(
            get: fn (mixed $value): ?string => $this->resolveCheckoutRelation()?->lng_out
                ?? ($value !== null ? (string) $value : null),
        );
    }

    public function photoInUrl(): ?string
    {
        return $this->photo_in_path
            ? route('media.attendance', ['attendance' => $this->id, 'type' => 'in'])
            : null;
    }

    public function photoOutUrl(): ?string
    {
        return $this->resolvedPhotoOutPath() !== null
            ? route('media.attendance', ['attendance' => $this->id, 'type' => 'out'])
            : null;
    }

    public function photoMidnightCheck1Url(): ?string
    {
        return $this->midnight_check_1_photo_path
            ? route('media.attendance', ['attendance' => $this->id, 'type' => 'midnight_1'])
            : null;
    }

    public function photoMidnightCheck2Url(): ?string
    {
        return $this->midnight_check_2_photo_path
            ? route('media.attendance', ['attendance' => $this->id, 'type' => 'midnight_2'])
            : null;
    }

    public function requiresMidnightCheckpoints(): bool
    {
        $user = $this->relationLoaded('user') ? $this->user : $this->user()->first();
        $shift = $this->relationLoaded('shift') ? $this->shift : $this->shift()->first();

        return ($user?->hasMidnightCheckpoints() ?? false) && ($shift?->isNightShift() ?? false);
    }

    /**
     * @return array{1: string, 2: string}|null
     */
    public function midnightCheckpointTargets(): ?array
    {
        if (! $this->requiresMidnightCheckpoints()) {
            return null;
        }

        $user = $this->relationLoaded('user') ? $this->user : $this->user()->first();

        return $user?->midnightCheckpointTargets();
    }

    public function completedNightStepsCount(): int
    {
        $steps = 0;
        if ($this->clock_in_at !== null) {
            $steps++;
        }
        if ($this->midnight_check_1_at !== null) {
            $steps++;
        }
        if ($this->midnight_check_2_at !== null) {
            $steps++;
        }
        if ($this->hasCheckedOut()) {
            $steps++;
        }

        return $steps;
    }

    public function midnightCompletionLabel(): ?string
    {
        if (! $this->requiresMidnightCheckpoints()) {
            return null;
        }

        $count = $this->completedNightStepsCount();

        return $count === 4 ? '4/4 Lengkap' : "{$count}/4 Sesi Malam";
    }

    public function workDurationMinutes(): ?int
    {
        $clockOutAt = $this->resolvedClockOutAt();

        if ($this->clock_in_at === null || $clockOutAt === null) {
            return null;
        }

        return (int) max(0, $this->clock_in_at->diffInMinutes($clockOutAt, false));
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
        return $query
            ->where('is_missing_clock_out', true)
            ->whereNull('clock_out_at')
            ->whereDoesntHave('checkout');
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
     * Rolling window lookup supports cross-midnight overtime and overnight shifts whose clock-out happens the next calendar day.
     *
     * @param  Builder<Attendance>  $query
     * @return Builder<Attendance>
     */
    public function scopeOpenWithinHours(Builder $query, int $hours = 18, ?CarbonInterface $referenceTime = null): Builder
    {
        $now = $referenceTime ?? now();
        $todayDate = $now->toDateString();

        return $query
            ->whereNotNull('clock_in_at')
            ->whereNull('clock_out_at')
            ->whereDoesntHave('checkout')
            ->where('is_missing_clock_out', false)
            ->where(function (Builder $sub) use ($now, $hours, $todayDate): void {
                $sub->where('clock_in_at', '>=', $now->copy()->subHours($hours))
                    ->orWhere('work_date', $todayDate);
            })
            ->latest('clock_in_at')
            ->orderByDesc('id');
    }
}
