<?php

namespace App\Models;

use App\Casts\DateOnlyCast;
use App\Enums\OvertimeStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'user_id',
    'attendance_id',
    'overtime_date',
    'start_time',
    'end_time',
    'is_cross_day',
    'requested_minutes',
    'approved_minutes',
    'reason',
    'attachment_path',
    'status',
    'approved_by',
    'approved_at',
    'review_notes',
])]
class OvertimeRequest extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'overtime_date' => DateOnlyCast::class,
            'is_cross_day' => 'boolean',
            'requested_minutes' => 'integer',
            'approved_minutes' => 'integer',
            'status' => OvertimeStatus::class,
            'approved_at' => 'datetime',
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
     * @return BelongsTo<Attendance, $this>
     */
    public function attendance(): BelongsTo
    {
        return $this->belongsTo(Attendance::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function effectiveMinutes(): int
    {
        if ($this->status === OvertimeStatus::Approved && $this->approved_minutes !== null) {
            return max(0, (int) $this->approved_minutes);
        }

        return max(0, (int) $this->requested_minutes);
    }

    public function formattedDuration(?int $minutes = null): string
    {
        $total = max(0, $minutes ?? $this->effectiveMinutes());
        $hours = intdiv($total, 60);
        $mins = $total % 60;

        if ($hours > 0 && $mins > 0) {
            return "{$hours}j {$mins}m";
        }
        if ($hours > 0) {
            return "{$hours} jam";
        }

        return "{$mins} mnt";
    }

    public function formattedTimeRange(): string
    {
        $start = substr((string) $this->start_time, 0, 5);
        $end = substr((string) $this->end_time, 0, 5);

        return $this->is_cross_day ? "{$start} - {$end} (+1h)" : "{$start} - {$end}";
    }

    public function attachmentUrl(): ?string
    {
        return $this->attachment_path ? route('media.overtime', ['overtimeRequest' => $this->id]) : null;
    }

    /**
     * @param  Builder<OvertimeRequest>  $query
     * @return Builder<OvertimeRequest>
     */
    public function scopePending(Builder $query): Builder
    {
        return $query->where('status', OvertimeStatus::Pending);
    }

    /**
     * @param  Builder<OvertimeRequest>  $query
     * @return Builder<OvertimeRequest>
     */
    public function scopeApproved(Builder $query): Builder
    {
        return $query->where('status', OvertimeStatus::Approved);
    }
}
