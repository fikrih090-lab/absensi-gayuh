<?php

namespace Database\Seeders;

use App\Models\Shift;
use Illuminate\Database\Seeder;

class ShiftSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $shifts = [
            [
                'name' => 'Reguler',
                'start_time' => '08:00:00',
                'end_time' => '17:00:00',
                'late_tolerance_minutes' => 15,
                'is_overnight' => false,
            ],
            [
                'name' => 'Pagi',
                'start_time' => '07:00:00',
                'end_time' => '15:00:00',
                'late_tolerance_minutes' => 15,
                'is_overnight' => false,
            ],
            [
                'name' => 'Siang',
                'start_time' => '14:00:00',
                'end_time' => '22:00:00',
                'late_tolerance_minutes' => 15,
                'is_overnight' => false,
            ],
            [
                'name' => 'Malam',
                'start_time' => '22:00:00',
                'end_time' => '06:00:00',
                'late_tolerance_minutes' => 15,
                'is_overnight' => true,
            ],
        ];

        foreach ($shifts as $shift) {
            Shift::query()->updateOrCreate(
                ['name' => $shift['name']],
                $shift
            );
        }
    }
}
