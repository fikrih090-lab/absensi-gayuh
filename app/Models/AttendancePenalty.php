<?php

namespace App\Models;

use App\Casts\DateOnlyCast;
use App\Enums\PenaltyRuleType;
use Database\Factories\AttendancePenaltyFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'attendance_id',
    'user_id',
    'penalty_rule_id',
    'penalty_type',
    'penalty_date',
    'late_minutes',
    'amount',
    'notes',
    'is_waived',
    'waived_by',
    'waived_at',
    'waived_reason',
])]
class AttendancePenalty extends Model
{
    /** @use HasFactory<AttendancePenaltyFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'penalty_type' => PenaltyRuleType::class,
            'penalty_date' => DateOnlyCast::class,
            'late_minutes' => 'integer',
            'amount' => 'decimal:2',
            'is_waived' => 'boolean',
            'waived_at' => 'datetime',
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
     * @return BelongsTo<PenaltyRule, $this>
     */
    public function penaltyRule(): BelongsTo
    {
        return $this->belongsTo(PenaltyRule::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function waivedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'waived_by');
    }

    public function formattedAmount(): string
    {
        return 'Rp '.number_format((float) $this->amount, 0, ',', '.');
    }

    /**
     * @param  Builder<AttendancePenalty>  $query
     * @return Builder<AttendancePenalty>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_waived', false);
    }

    /**
     * @param  Builder<AttendancePenalty>  $query
     * @return Builder<AttendancePenalty>
     */
    public function scopeWaived(Builder $query): Builder
    {
        return $query->where('is_waived', true);
    }
}
