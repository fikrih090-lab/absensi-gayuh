<?php

namespace App\Models;

use App\Enums\PenaltyRuleType;
use Database\Factories\PenaltyRuleFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'code',
    'rule_type',
    'name',
    'description',
    'min_late_minutes',
    'max_late_minutes',
    'amount',
    'max_amount',
    'is_active',
])]
class PenaltyRule extends Model
{
    /** @use HasFactory<PenaltyRuleFactory> */
    use HasFactory;

    public const string CODE_NO_CLOCK_OUT = 'no_clock_out';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'rule_type' => PenaltyRuleType::class,
            'min_late_minutes' => 'integer',
            'max_late_minutes' => 'integer',
            'amount' => 'decimal:2',
            'max_amount' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return HasMany<AttendancePenalty, $this>
     */
    public function attendancePenalties(): HasMany
    {
        return $this->hasMany(AttendancePenalty::class);
    }

    public function rangeLabel(): string
    {
        if ($this->rule_type === PenaltyRuleType::NoClockOut) {
            return 'Tidak Clock-Out saat ganti hari';
        }

        $min = $this->min_late_minutes ?? 1;

        if ($this->rule_type === PenaltyRuleType::LatePerMinute) {
            $base = "Mulai telat {$min} mnt (per menit)";

            return $this->max_amount !== null
                ? $base.', maks. Rp '.number_format((float) $this->max_amount, 0, ',', '.')
                : $base;
        }

        if ($this->max_late_minutes !== null) {
            return "Telat {$min} s.d. {$this->max_late_minutes} menit";
        }

        return "Telat >= {$min} menit";
    }

    /**
     * @param  Builder<PenaltyRule>  $query
     * @return Builder<PenaltyRule>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * @param  Builder<PenaltyRule>  $query
     * @return Builder<PenaltyRule>
     */
    public function scopeForCode(Builder $query, string $code): Builder
    {
        return $query->where('code', $code);
    }

    /**
     * @param  Builder<PenaltyRule>  $query
     * @return Builder<PenaltyRule>
     */
    public function scopeOfType(Builder $query, PenaltyRuleType $type): Builder
    {
        return $query->where('rule_type', $type);
    }
}
