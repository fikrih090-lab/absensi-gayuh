<?php

namespace Database\Seeders;

use App\Enums\LeaveStatus;
use App\Enums\LeaveType;
use App\Models\LeaveBalance;
use App\Models\LeaveRequest;
use App\Models\User;
use Illuminate\Database\Seeder;

class LeaveBalanceSeeder extends Seeder
{
    public function run(): void
    {
        $year = (int) now()->year;
        $employees = User::query()->active()->leaveQuotaEligible()->get(['id']);

        foreach ($employees as $employee) {
            $usedDays = (int) LeaveRequest::query()
                ->where('user_id', $employee->id)
                ->where('type', LeaveType::Cuti)
                ->where('status', LeaveStatus::Approved)
                ->whereBetween('start_date', ["{$year}-01-01", "{$year}-12-31"])
                ->get(['start_date', 'end_date', 'total_days'])
                ->sum(fn (LeaveRequest $leave): int => $leave->totalDays());

            $quota = LeaveBalance::DEFAULT_ANNUAL_QUOTA;
            $remaining = max(0, $quota - $usedDays);

            LeaveBalance::query()->updateOrCreate(
                [
                    'user_id' => $employee->id,
                    'year' => $year,
                ],
                [
                    'total_quota' => $quota,
                    'used_days' => $usedDays,
                    'remaining_days' => $remaining,
                ],
            );
        }
    }
}
