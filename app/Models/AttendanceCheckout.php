<?php

namespace App\Models;

use App\Casts\DateOnlyCast;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'user_id',
    'attendance_id',
    'shift_id',
    'office_id',
    'work_date',
    'checked_out_at',
    'lat_out',
    'lng_out',
    'accuracy_out',
    'distance_out_meters',
    'photo_out_path',
    'is_late',
    'late_minutes',
    'notes',
])]
class AttendanceCheckout extends Model
{
    protected static function booted(): void
    {
        // Check-out records are strictly never marked as late or assigned late minutes.
        static::saving(function (self $checkout): void {
            $checkout->is_late = false;
            $checkout->late_minutes = 0;
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'work_date' => DateOnlyCast::class,
            'checked_out_at' => 'datetime',
            'lat_out' => 'decimal:8',
            'lng_out' => 'decimal:8',
            'accuracy_out' => 'float',
            'distance_out_meters' => 'integer',
            'is_late' => 'boolean',
            'late_minutes' => 'integer',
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
     * @return BelongsTo<Shift, $this>
     */
    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class);
    }

    /**
     * @return BelongsTo<OfficeLocation, $this>
     */
    public function office(): BelongsTo
    {
        return $this->belongsTo(OfficeLocation::class, 'office_id');
    }

    public function photoUrl(): ?string
    {
        return $this->photo_out_path && $this->attendance_id
            ? route('media.attendance', ['attendance' => $this->attendance_id, 'type' => 'out'])
            : null;
    }
}
