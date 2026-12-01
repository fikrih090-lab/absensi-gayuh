<?php

namespace Database\Seeders;

use App\Enums\AttendanceStatus;
use App\Models\Attendance;
use App\Models\OfficeLocation;
use App\Models\Shift;
use App\Models\User;
use App\Services\PenaltyService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class AttendanceSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $hq = OfficeLocation::query()->where('name', 'Kantor Pusat Jakarta')->first();
        $regularShift = Shift::query()->where('name', 'Reguler')->first();
        $nightShift = Shift::query()->where('name', 'Malam')->first();

        if ($hq === null || $regularShift === null || $nightShift === null) {
            return;
        }

        $users = User::query()
            ->whereIn('employee_code', ['EMP-001', 'EMP-002', 'EMP-003', 'EMP-004'])
            ->get()
            ->keyBy('employee_code');

        $yesterday = now()->subDay()->startOfDay();
        $twoDaysAgo = now()->subDays(2)->startOfDay();
        $monthDir = $yesterday->format('Y/m');
        $sharedDevice = 'Mozilla/5.0 (Linux; Android 14; SM-S918B) AppleWebKit/537.36 Chrome/126.0 Mobile Safari/537.36';
        $sharedIp = '103.145.210.44';

        $records = [];

        if (isset($users['EMP-001'])) {
            $records[] = [
                'user_id' => $users['EMP-001']->id,
                'office_id' => $hq->id,
                'shift_id' => $regularShift->id,
                'work_date' => $twoDaysAgo->toDateString(),
                'clock_in_at' => $twoDaysAgo->copy()->setTime(7, 52),
                'clock_out_at' => $twoDaysAgo->copy()->setTime(17, 10),
                'lat_in' => -6.18649100,
                'lng_in' => 106.82298800,
                'accuracy_in' => 11.4,
                'distance_in_meters' => 14,
                'photo_in_path' => "absensi/{$monthDir}/".Str::uuid().'.webp',
                'lat_out' => -6.18650200,
                'lng_out' => 106.82301000,
                'photo_out_path' => "absensi/{$monthDir}/".Str::uuid().'.webp',
                'late_minutes' => 0,
                'status' => AttendanceStatus::Present,
                'device_info' => $sharedDevice,
                'ip_address' => '103.145.210.12',
                'is_flagged' => false,
                'flag_reason' => null,
            ];

            $records[] = [
                'user_id' => $users['EMP-001']->id,
                'office_id' => $hq->id,
                'shift_id' => $regularShift->id,
                'work_date' => $yesterday->toDateString(),
                'clock_in_at' => $yesterday->copy()->setTime(7, 58),
                'clock_out_at' => $yesterday->copy()->setTime(17, 5),
                'lat_in' => -6.18648100,
                'lng_in' => 106.82299900,
                'accuracy_in' => 14.2,
                'distance_in_meters' => 9,
                'photo_in_path' => "absensi/{$monthDir}/".Str::uuid().'.webp',
                'lat_out' => -6.18649500,
                'lng_out' => 106.82300500,
                'photo_out_path' => "absensi/{$monthDir}/".Str::uuid().'.webp',
                'late_minutes' => 0,
                'status' => AttendanceStatus::Present,
                'device_info' => $sharedDevice,
                'ip_address' => $sharedIp,
                'is_flagged' => true,
                'flag_reason' => 'Indikasi titip absen (perangkat sama)',
            ];
        }

        if (isset($users['EMP-002'])) {
            $records[] = [
                'user_id' => $users['EMP-002']->id,
                'office_id' => $hq->id,
                'shift_id' => $regularShift->id,
                'work_date' => $twoDaysAgo->toDateString(),
                'clock_in_at' => $twoDaysAgo->copy()->setTime(8, 37),
                'clock_out_at' => $twoDaysAgo->copy()->setTime(17, 15),
                'lat_in' => -6.18652000,
                'lng_in' => 106.82302000,
                'accuracy_in' => 18.0,
                'distance_in_meters' => 24,
                'photo_in_path' => "absensi/{$monthDir}/".Str::uuid().'.webp',
                'lat_out' => -6.18651000,
                'lng_out' => 106.82301500,
                'photo_out_path' => "absensi/{$monthDir}/".Str::uuid().'.webp',
                'late_minutes' => 22,
                'status' => AttendanceStatus::Late,
                'device_info' => 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 Mobile/15E148 Safari/604.1',
                'ip_address' => '103.145.210.19',
                'is_flagged' => false,
                'flag_reason' => null,
            ];

            $records[] = [
                'user_id' => $users['EMP-002']->id,
                'office_id' => $hq->id,
                'shift_id' => $regularShift->id,
                'work_date' => $yesterday->toDateString(),
                'clock_in_at' => $yesterday->copy()->setTime(8, 0),
                'clock_out_at' => $yesterday->copy()->setTime(17, 2),
                'lat_in' => -6.18648200,
                'lng_in' => 106.82299800,
                'accuracy_in' => 14.2,
                'distance_in_meters' => 10,
                'photo_in_path' => "absensi/{$monthDir}/".Str::uuid().'.webp',
                'lat_out' => -6.18649900,
                'lng_out' => 106.82300100,
                'photo_out_path' => "absensi/{$monthDir}/".Str::uuid().'.webp',
                'late_minutes' => 0,
                'status' => AttendanceStatus::Present,
                'device_info' => $sharedDevice,
                'ip_address' => $sharedIp,
                'is_flagged' => true,
                'flag_reason' => 'Indikasi titip absen (perangkat sama)',
            ];
        }

        if (isset($users['EMP-003'])) {
            $records[] = [
                'user_id' => $users['EMP-003']->id,
                'office_id' => $hq->id,
                'shift_id' => $nightShift->id,
                'work_date' => $twoDaysAgo->toDateString(),
                'clock_in_at' => $twoDaysAgo->copy()->setTime(21, 54),
                'clock_out_at' => $yesterday->copy()->setTime(6, 7),
                'lat_in' => -6.18647500,
                'lng_in' => 106.82299000,
                'accuracy_in' => 9.8,
                'distance_in_meters' => 12,
                'photo_in_path' => "absensi/{$monthDir}/".Str::uuid().'.webp',
                'lat_out' => -6.18648800,
                'lng_out' => 106.82299200,
                'photo_out_path' => "absensi/{$monthDir}/".Str::uuid().'.webp',
                'late_minutes' => 0,
                'status' => AttendanceStatus::Present,
                'device_info' => 'Mozilla/5.0 (Linux; Android 13; Pixel 7) AppleWebKit/537.36 Chrome/126.0 Mobile Safari/537.36',
                'ip_address' => '103.145.210.88',
                'is_flagged' => false,
                'flag_reason' => null,
            ];
        }

        if (isset($users['EMP-004'])) {
            $records[] = [
                'user_id' => $users['EMP-004']->id,
                'office_id' => $hq->id,
                'shift_id' => $regularShift->id,
                'work_date' => $twoDaysAgo->toDateString(),
                'clock_in_at' => $twoDaysAgo->copy()->setTime(8, 4),
                'clock_out_at' => null,
                'is_missing_clock_out' => true,
                'lat_in' => -6.22491200,
                'lng_in' => 106.80954100,
                'accuracy_in' => 15.2,
                'distance_in_meters' => 4510,
                'photo_in_path' => "absensi/{$monthDir}/".Str::uuid().'.webp',
                'lat_out' => null,
                'lng_out' => null,
                'photo_out_path' => null,
                'late_minutes' => 0,
                'status' => AttendanceStatus::FieldDuty,
                'device_info' => 'Mozilla/5.0 (Linux; Android 14; Xiaomi 14) AppleWebKit/537.36 Chrome/126.0 Mobile Safari/537.36',
                'ip_address' => '182.253.112.61',
                'is_flagged' => false,
                'flag_reason' => null,
            ];

            $records[] = [
                'user_id' => $users['EMP-004']->id,
                'office_id' => $hq->id,
                'shift_id' => $regularShift->id,
                'work_date' => $yesterday->toDateString(),
                'clock_in_at' => $yesterday->copy()->setTime(8, 5),
                'clock_out_at' => $yesterday->copy()->setTime(16, 48),
                'is_missing_clock_out' => false,
                'lat_in' => -6.22491200,
                'lng_in' => 106.80954100,
                'accuracy_in' => 16.5,
                'distance_in_meters' => 4520,
                'photo_in_path' => "absensi/{$monthDir}/".Str::uuid().'.webp',
                'lat_out' => -6.22501000,
                'lng_out' => 106.80961200,
                'photo_out_path' => "absensi/{$monthDir}/".Str::uuid().'.webp',
                'late_minutes' => 0,
                'status' => AttendanceStatus::FieldDuty,
                'device_info' => 'Mozilla/5.0 (Linux; Android 14; Xiaomi 14) AppleWebKit/537.36 Chrome/126.0 Mobile Safari/537.36',
                'ip_address' => '182.253.112.61',
                'is_flagged' => false,
                'flag_reason' => null,
            ];
        }

        $penaltyService = app(PenaltyService::class);

        foreach ($records as $record) {
            $attendance = Attendance::query()
                ->where('user_id', $record['user_id'])
                ->whereDate('work_date', $record['work_date'])
                ->first();

            if ($attendance !== null) {
                $record['photo_in_path'] = $attendance->photo_in_path ?: $record['photo_in_path'];
                $record['photo_out_path'] = $attendance->photo_out_path ?: $record['photo_out_path'];
                $attendance->update($record);
            } else {
                $attendance = Attendance::query()->create($record);
            }

            if ($attendance->late_minutes > 0) {
                $penaltyService->recordLatePenalty($attendance);
            }

            if ($attendance->is_missing_clock_out) {
                $penaltyService->recordMissingClockOutPenalty($attendance);
            }

            $employeeName = $attendance->user?->name ?? 'Karyawan';
            $this->ensureDemoWebpExists($attendance->photo_in_path, "{$employeeName} - CLOCK IN ({$attendance->work_date->format('d M Y')})");
            $this->ensureDemoWebpExists($attendance->photo_out_path, "{$employeeName} - CLOCK OUT ({$attendance->work_date->format('d M Y')})");
        }
    }

    private function ensureDemoWebpExists(?string $relativePath, string $caption): void
    {
        if ($relativePath === null || $relativePath === '' || Storage::disk('local')->exists($relativePath)) {
            return;
        }

        if (! function_exists('imagecreatetruecolor') || ! function_exists('imagewebp')) {
            return;
        }

        $image = imagecreatetruecolor(640, 480);
        $navy = imagecolorallocate($image, 74, 85, 120);
        $dark = imagecolorallocate($image, 45, 54, 82);
        $peach = imagecolorallocate($image, 245, 177, 149);
        $white = imagecolorallocate($image, 255, 255, 255);

        imagefill($image, 0, 0, $navy);
        imagefilledellipse($image, 320, 175, 110, 110, $peach);
        imagefilledarc($image, 320, 325, 220, 180, 180, 360, $peach, IMG_ARC_PIE);
        imagefilledrectangle($image, 0, 370, 640, 480, $dark);
        imagefilledrectangle($image, 24, 382, 110, 386, $peach);
        imagestring($image, 5, 24, 398, $caption, $white);
        imagestring($image, 3, 24, 424, 'DEMO LIVE SELFIE WEBP - WIB (Asia/Jakarta)', $peach);
        imagestring($image, 3, 24, 444, 'Kantor Pusat Jakarta (-6.186486, 106.822995)', $white);

        ob_start();
        imagewebp($image, null, 75);
        $binary = (string) ob_get_clean();
        imagedestroy($image);

        Storage::disk('local')->put($relativePath, $binary);
    }
}
