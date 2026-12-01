<?php

namespace Database\Factories;

use App\Models\LeaveBalance;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<LeaveBalance>
 */
class LeaveBalanceFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'year' => (int) now()->year,
            'total_quota' => LeaveBalance::DEFAULT_ANNUAL_QUOTA,
            'used_days' => 0,
            'remaining_days' => LeaveBalance::DEFAULT_ANNUAL_QUOTA,
        ];
    }
}
