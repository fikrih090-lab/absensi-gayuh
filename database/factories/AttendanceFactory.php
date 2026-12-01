<?php

namespace Database\Factories;

use App\Enums\AttendanceStatus;
use App\Models\Attendance;
use App\Models\OfficeLocation;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Attendance>
 */
class AttendanceFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $workDate = now()->toDateString();
        $clockIn = now()->setTime(7, 55);
        $monthPath = now()->format('Y/m');

        return [
            'user_id' => User::factory(),
            'office_id' => OfficeLocation::factory(),
            'shift_id' => Shift::factory(),
            'work_date' => $workDate,
            'clock_in_at' => $clockIn,
            'clock_out_at' => $clockIn->copy()->addHours(9),
            'is_missing_clock_out' => false,
            'lat_in' => -6.18648600,
            'lng_in' => 106.82299500,
            'accuracy_in' => 12.5,
            'distance_in_meters' => 18,
            'photo_in_path' => "absensi/{$monthPath}/".Str::uuid().'.webp',
            'lat_out' => -6.18650100,
            'lng_out' => 106.82301200,
            'photo_out_path' => "absensi/{$monthPath}/".Str::uuid().'.webp',
            'late_minutes' => 0,
            'status' => AttendanceStatus::Present,
            'device_info' => 'Mozilla/5.0 (Linux; Android 14) AppleWebKit/537.36 Chrome/126.0 Mobile Safari/537.36',
            'ip_address' => fake()->ipv4(),
            'is_flagged' => false,
            'flag_reason' => null,
        ];
    }

    public function openSession(): static
    {
        return $this->state(fn (array $attributes): array => [
            'clock_out_at' => null,
            'is_missing_clock_out' => false,
            'lat_out' => null,
            'lng_out' => null,
            'photo_out_path' => null,
        ]);
    }

    public function missingClockOut(): static
    {
        return $this->state(fn (array $attributes): array => [
            'clock_out_at' => null,
            'is_missing_clock_out' => true,
            'lat_out' => null,
            'lng_out' => null,
            'photo_out_path' => null,
        ]);
    }

    public function late(int $minutes = 25): static
    {
        return $this->state(fn (array $attributes): array => [
            'late_minutes' => $minutes,
            'status' => AttendanceStatus::Late,
        ]);
    }

    public function fieldDuty(): static
    {
        return $this->state(fn (array $attributes): array => [
            'distance_in_meters' => 4500,
            'status' => AttendanceStatus::FieldDuty,
        ]);
    }

    public function flagged(string $reason = 'Indikasi titip absen (perangkat sama)'): static
    {
        return $this->state(fn (array $attributes): array => [
            'is_flagged' => true,
            'flag_reason' => $reason,
        ]);
    }
}
