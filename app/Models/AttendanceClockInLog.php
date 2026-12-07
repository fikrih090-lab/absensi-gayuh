<?php

namespace App\Models;

use App\Casts\DateOnlyCast;
use App\Enums\AttendanceStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'attendance_id',
    'user_id',
    'office_id',
    'shift_id',
    'work_date',
    'attempt_number',
    'clock_in_at',
    'lat_in',
    'lng_in',
    'accuracy_in',
    'distance_in_meters',
    'photo_in_path',
    'late_minutes',
    'status',
    'device_info',
    'ip_address',
    'is_flagged',
    'flag_reason',
    'is_latest',
    'superseded_at',
])]
class AttendanceClockInLog extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'work_date' => DateOnlyCast::class,
            'attempt_number' => 'integer',
            'clock_in_at' => 'datetime',
            'lat_in' => 'decimal:8',
            'lng_in' => 'decimal:8',
            'accuracy_in' => 'float',
            'distance_in_meters' => 'integer',
            'late_minutes' => 'integer',
            'status' => AttendanceStatus::class,
            'is_flagged' => 'boolean',
            'is_latest' => 'boolean',
            'superseded_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Attendance, $this>
     */
    public function attendance(): BelongsTo
    {
        return $this->belongsTo(Attendance::class);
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
     * @param  Builder<AttendanceClockInLog>  $query
     * @return Builder<AttendanceClockInLog>
     */
    public function scopeLatestAttempt(Builder $query): Builder
    {
        return $query->where('is_latest', true);
    }
}
