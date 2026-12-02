<?php

namespace Database\Factories;

use App\Enums\PenaltyRuleType;
use App\Models\Attendance;
use App\Models\AttendancePenalty;
use App\Models\PenaltyRule;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AttendancePenalty>
 */
class AttendancePenaltyFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'attendance_id' => Attendance::factory(),
            'user_id' => User::factory(),
            'penalty_rule_id' => PenaltyRule::factory(),
            'penalty_type' => PenaltyRuleType::NoClockOut,
            'penalty_date' => now()->subDay()->toDateString(),
            'late_minutes' => 0,
            'amount' => 50000.00,
            'leave_deduction_days' => 0,
            'is_leave_deducted' => false,
            'notes' => 'Penandaan otomatis ganti hari: tidak melakukan Clock-Out.',
            'is_waived' => false,
            'waived_by' => null,
            'waived_at' => null,
            'waived_reason' => null,
        ];
    }

    public function leaveDeduction(int $days = 1, float $amount = 0.00): static
    {
        return $this->state(fn (array $attributes): array => [
            'amount' => $amount,
            'leave_deduction_days' => $days,
            'is_leave_deducted' => true,
        ]);
    }

    public function waived(?User $approver = null, string $reason = 'Diberikan dispensasi HRD.'): static
    {
        return $this->state(fn (array $attributes): array => [
            'is_waived' => true,
            'waived_by' => $approver?->id ?? User::factory()->hrd(),
            'waived_at' => now(),
            'waived_reason' => $reason,
        ]);
    }
}
