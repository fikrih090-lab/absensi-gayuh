<?php

namespace Database\Factories;

use App\Enums\PenaltyRuleType;
use App\Models\PenaltyRule;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PenaltyRule>
 */
class PenaltyRuleFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => PenaltyRule::CODE_NO_CLOCK_OUT,
            'rule_type' => PenaltyRuleType::NoClockOut,
            'name' => 'Tidak Absen Pulang',
            'description' => 'Denda otomatis untuk kehadiran yang belum melakukan Clock-Out saat pergantian hari.',
            'min_late_minutes' => null,
            'max_late_minutes' => null,
            'amount' => 50000.00,
            'max_amount' => null,
            'leave_deduction_days' => 0,
            'is_active' => true,
        ];
    }

    public function withLeaveDeduction(int $days = 1, float $amount = 0.00): static
    {
        return $this->state(fn (array $attributes): array => [
            'amount' => $amount,
            'leave_deduction_days' => $days,
        ]);
    }

    public function lateTiered(int $min = 1, ?int $max = 15, float $amount = 15000.00): static
    {
        return $this->state(fn (array $attributes): array => [
            'code' => 'late_tier_'.$min.'_'.($max ?? 'plus').'_'.fake()->unique()->numberBetween(10, 999),
            'rule_type' => PenaltyRuleType::LateTiered,
            'name' => $max !== null ? "Telat {$min}-{$max} Menit" : "Telat >= {$min} Menit",
            'min_late_minutes' => $min,
            'max_late_minutes' => $max,
            'amount' => $amount,
            'max_amount' => null,
        ]);
    }

    public function latePerMinute(float $perMinute = 2000.00, ?float $maxAmount = 100000.00): static
    {
        return $this->state(fn (array $attributes): array => [
            'code' => 'late_per_minute_'.fake()->unique()->numberBetween(10, 999),
            'rule_type' => PenaltyRuleType::LatePerMinute,
            'name' => 'Denda Telat Per Menit',
            'min_late_minutes' => 1,
            'max_late_minutes' => null,
            'amount' => $perMinute,
            'max_amount' => $maxAmount,
        ]);
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes): array => [
            'is_active' => false,
        ]);
    }
}
