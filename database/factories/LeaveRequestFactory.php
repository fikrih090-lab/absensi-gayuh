<?php

namespace Database\Factories;

use App\Enums\LeaveStatus;
use App\Enums\LeaveType;
use App\Models\LeaveRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<LeaveRequest>
 */
class LeaveRequestFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $startDate = now()->addDays(2);

        return [
            'user_id' => User::factory(),
            'type' => fake()->randomElement(LeaveType::cases()),
            'start_date' => $startDate->toDateString(),
            'end_date' => $startDate->copy()->addDay()->toDateString(),
            'reason' => fake()->sentence(10),
            'attachment_path' => null,
            'status' => LeaveStatus::Pending,
            'approved_by' => null,
            'approved_at' => null,
        ];
    }

    public function approved(?User $approver = null): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => LeaveStatus::Approved,
            'approved_by' => $approver?->id ?? User::factory()->hrd(),
            'approved_at' => now(),
        ]);
    }

    public function rejected(?User $approver = null): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => LeaveStatus::Rejected,
            'approved_by' => $approver?->id ?? User::factory()->hrd(),
            'approved_at' => now(),
        ]);
    }
}
