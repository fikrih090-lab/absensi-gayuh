<?php

namespace Database\Seeders;

use App\Models\Shift;
use App\Models\ShiftSchedule;
use App\Models\User;
use Carbon\CarbonPeriod;
use Illuminate\Database\Seeder;

class ShiftScheduleSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $regularShift = Shift::query()->where('name', 'Reguler')->first();
        $nightShift = Shift::query()->where('name', 'Malam')->first();

        if ($regularShift === null || $nightShift === null) {
            return;
        }

        $period = CarbonPeriod::create(
            now()->subDays(7)->startOfDay(),
            now()->addDays(14)->startOfDay()
        );

        $users = User::query()->active()->get();

        foreach ($users as $user) {
            $assignedShift = $user->employee_code === 'EMP-003'
                ? $nightShift
                : $regularShift;

            foreach ($period as $date) {
                $workDate = $date->toDateString();

                $schedule = ShiftSchedule::query()
                    ->where('user_id', $user->id)
                    ->whereDate('work_date', $workDate)
                    ->first();

                if ($schedule !== null) {
                    $schedule->update(['shift_id' => $assignedShift->id]);
                } else {
                    ShiftSchedule::query()->create([
                        'user_id' => $user->id,
                        'shift_id' => $assignedShift->id,
                        'work_date' => $workDate,
                    ]);
                }
            }
        }
    }
}
