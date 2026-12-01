<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call([
            OfficeLocationSeeder::class,
            ShiftSeeder::class,
            PenaltyRuleSeeder::class,
            UserSeeder::class,
            ShiftScheduleSeeder::class,
            AttendanceSeeder::class,
            LeaveRequestSeeder::class,
            LeaveBalanceSeeder::class,
        ]);
    }
}
