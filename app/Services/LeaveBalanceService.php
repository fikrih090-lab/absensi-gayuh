<?php

namespace App\Services;

use App\Enums\LeaveStatus;
use App\Enums\LeaveType;
use App\Models\LeaveBalance;
use App\Models\LeaveRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class LeaveBalanceService
{
    public function getOrCreateForUser(User $user, int $year, int $defaultQuota = LeaveBalance::DEFAULT_ANNUAL_QUOTA): LeaveBalance
    {
        return LeaveBalance::query()->firstOrCreate(
            [
                'user_id' => $user->id,
                'year' => $year,
            ],
            [
                'total_quota' => $defaultQuota,
                'used_days' => 0,
                'remaining_days' => $defaultQuota,
            ],
        );
    }

    /**
     * @return array{created: int, existing: int}
     */
    public function generateForAllEmployees(int $year, int $defaultQuota = LeaveBalance::DEFAULT_ANNUAL_QUOTA): array
    {
        $employees = User::query()->active()->leaveQuotaEligible()->get(['id']);
        $created = 0;
        $existing = 0;

        foreach ($employees as $employee) {
            $alreadyExists = LeaveBalance::query()
                ->where('user_id', $employee->id)
                ->where('year', $year)
                ->exists();

            if ($alreadyExists) {
                $existing++;

                continue;
            }

            $usedDays = (int) LeaveRequest::query()
                ->where('user_id', $employee->id)
                ->where('type', LeaveType::Cuti)
                ->where('status', LeaveStatus::Approved)
                ->whereBetween('start_date', ["{$year}-01-01", "{$year}-12-31"])
                ->get(['start_date', 'end_date', 'total_days'])
                ->sum(fn (LeaveRequest $leave): int => $leave->totalDays());

            LeaveBalance::query()->create([
                'user_id' => $employee->id,
                'year' => $year,
                'total_quota' => $defaultQuota,
                'used_days' => $usedDays,
                'remaining_days' => max(0, $defaultQuota - $usedDays),
            ]);

            $created++;
        }

        return [
            'created' => $created,
            'existing' => $existing,
        ];
    }

    /**
     * @throws ValidationException
     */
    public function updateQuota(LeaveBalance $balance, int $totalQuota): LeaveBalance
    {
        return DB::transaction(function () use ($balance, $totalQuota): LeaveBalance {
            $locked = LeaveBalance::query()->whereKey($balance->id)->lockForUpdate()->firstOrFail();

            if ($totalQuota < $locked->used_days) {
                throw ValidationException::withMessages([
                    'total_quota' => "Total kuota ({$totalQuota} hari) tidak boleh lebih kecil dari cuti yang sudah terpakai ({$locked->used_days} hari).",
                ]);
            }

            $locked->update([
                'total_quota' => $totalQuota,
                'remaining_days' => $totalQuota - $locked->used_days,
            ]);

            return $locked->fresh('user');
        });
    }
}
