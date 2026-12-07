<?php

namespace Tests\Feature;

use App\Enums\AttendanceStatus;
use App\Models\Attendance;
use App\Models\OfficeLocation;
use App\Models\Shift;
use App\Models\ShiftSchedule;
use App\Models\User;
use App\Services\AttendanceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AttendanceCoreTest extends TestCase
{
    use RefreshDatabase;

    private function createRealWebpUpload(string $filename = 'selfie.webp'): UploadedFile
    {
        $tmpPath = tempnam(sys_get_temp_dir(), 'webp_');
        $image = imagecreatetruecolor(160, 120);
        $bg = imagecolorallocate($image, 74, 85, 120);
        imagefill($image, 0, 0, $bg);
        imagewebp($image, $tmpPath, 75);
        imagedestroy($image);

        return new UploadedFile($tmpPath, $filename, 'image/webp', null, true);
    }

    public function test_attendance_page_renders_live_camera_without_file_upload_input(): void
    {
        $office = OfficeLocation::factory()->create();
        $shift = Shift::factory()->create();
        $employee = User::factory()->create(['default_office_id' => $office->id]);

        ShiftSchedule::factory()->create([
            'user_id' => $employee->id,
            'shift_id' => $shift->id,
            'work_date' => now()->toDateString(),
        ]);

        $response = $this->actingAs($employee)->get(route('employee.attendance.index'));

        $response->assertOk();
        $response->assertSee('Kamera Selfie Langsung');
        $response->assertDontSee('type="file"', false);
        $response->assertDontSee("type='file'", false);
    }

    public function test_regular_employee_can_clock_in_within_office_radius_and_stores_private_uuid_webp(): void
    {
        Storage::fake('local');
        Carbon::setTestNow(Carbon::create(2026, 12, 1, 8, 10, 0, 'Asia/Jakarta'));

        $office = OfficeLocation::factory()->create([
            'latitude' => -6.18648600,
            'longitude' => 106.82299500,
            'radius_meters' => 100,
        ]);
        $shift = Shift::factory()->create([
            'start_time' => '08:00:00',
            'end_time' => '17:00:00',
            'late_tolerance_minutes' => 15,
        ]);
        $employee = User::factory()->create([
            'default_office_id' => $office->id,
            'is_flexible_location' => false,
        ]);
        $otherEmployee = User::factory()->create(['default_office_id' => $office->id]);
        $hrd = User::factory()->hrd()->create(['default_office_id' => $office->id]);

        ShiftSchedule::factory()->create([
            'user_id' => $employee->id,
            'shift_id' => $shift->id,
            'work_date' => '2026-12-01',
        ]);

        $response = $this->actingAs($employee)->postJson(route('employee.attendance.clock-in'), [
            'latitude' => -6.18651000,
            'longitude' => 106.82301000,
            'accuracy' => 14.5,
            'photo' => $this->createRealWebpUpload(),
        ]);

        $response->assertCreated();
        $response->assertJsonPath('data.status', AttendanceStatus::Present->value);
        $response->assertJsonPath('data.late_minutes', 0);

        $attendance = Attendance::query()->firstOrFail();
        $this->assertMatchesRegularExpression('#^absensi/2026/12/[0-9a-f-]{36}\.webp$#', $attendance->photo_in_path);
        Storage::disk('local')->assertExists($attendance->photo_in_path);
        $this->assertFalse($attendance->is_flagged);

        $mediaUrl = route('media.attendance', ['attendance' => $attendance->id, 'type' => 'in']);
        $this->actingAs($employee)->get($mediaUrl)->assertOk();
        $this->actingAs($hrd)->get($mediaUrl)->assertOk();
        $this->actingAs($otherEmployee)->get($mediaUrl)->assertForbidden();

        Carbon::setTestNow();
    }

    public function test_regular_employee_outside_radius_is_rejected_with_422_and_actual_distance(): void
    {
        Storage::fake('local');
        Carbon::setTestNow(Carbon::create(2026, 12, 1, 8, 5, 0, 'Asia/Jakarta'));

        $office = OfficeLocation::factory()->create([
            'name' => 'Kantor Pusat Jakarta',
            'latitude' => -6.18648600,
            'longitude' => 106.82299500,
            'radius_meters' => 100,
        ]);
        Shift::factory()->create();
        $employee = User::factory()->create([
            'default_office_id' => $office->id,
            'is_flexible_location' => false,
        ]);

        $response = $this->actingAs($employee)->postJson(route('employee.attendance.clock-in'), [
            'latitude' => -6.19050000,
            'longitude' => 106.82299500,
            'accuracy' => 12.0,
            'photo' => $this->createRealWebpUpload(),
        ]);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors('location');
        $this->assertStringContainsString('meter dari Kantor Pusat Jakarta', $response->json('errors.location.0'));
        $this->assertDatabaseCount('attendances', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());

        Carbon::setTestNow();
    }

    public function test_flexible_location_employee_outside_radius_is_recorded_as_field_duty(): void
    {
        Storage::fake('local');
        Carbon::setTestNow(Carbon::create(2026, 12, 1, 8, 5, 0, 'Asia/Jakarta'));

        $office = OfficeLocation::factory()->create([
            'latitude' => -6.18648600,
            'longitude' => 106.82299500,
            'radius_meters' => 100,
        ]);
        Shift::factory()->create();
        $fieldEmployee = User::factory()->flexibleLocation()->create([
            'default_office_id' => $office->id,
        ]);

        $response = $this->actingAs($fieldEmployee)->postJson(route('employee.attendance.clock-in'), [
            'latitude' => -6.22491200,
            'longitude' => 106.80954100,
            'accuracy' => 15.0,
            'photo' => $this->createRealWebpUpload(),
        ]);

        $response->assertCreated();
        $response->assertJsonPath('data.status', AttendanceStatus::FieldDuty->value);
        $this->assertGreaterThan(1000, $response->json('data.distance_in_meters'));

        Carbon::setTestNow();
    }

    public function test_backend_rejects_low_gps_accuracy_over_100_meters_and_non_webp_uploads(): void
    {
        Storage::fake('local');
        $office = OfficeLocation::factory()->create();
        Shift::factory()->create();
        $employee = User::factory()->create(['default_office_id' => $office->id]);

        $this->actingAs($employee)
            ->postJson(route('employee.attendance.clock-in'), [
                'latitude' => -6.18648600,
                'longitude' => 106.82299500,
                'accuracy' => 145.5,
                'photo' => $this->createRealWebpUpload(),
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('accuracy');

        $this->actingAs($employee)
            ->postJson(route('employee.attendance.clock-in'), [
                'latitude' => -6.18648600,
                'longitude' => 106.82299500,
                'accuracy' => 10.0,
                'photo' => UploadedFile::fake()->create('document.pdf', 120, 'application/pdf'),
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('photo');

        $this->assertDatabaseCount('attendances', 0);
    }

    public function test_late_minutes_are_calculated_from_shift_start_plus_tolerance(): void
    {
        Storage::fake('local');
        Carbon::setTestNow(Carbon::create(2026, 12, 1, 8, 37, 0, 'Asia/Jakarta'));

        $office = OfficeLocation::factory()->create([
            'latitude' => -6.18648600,
            'longitude' => 106.82299500,
            'radius_meters' => 100,
        ]);
        $shift = Shift::factory()->create([
            'start_time' => '08:00:00',
            'end_time' => '17:00:00',
            'late_tolerance_minutes' => 15,
        ]);
        $employee = User::factory()->create(['default_office_id' => $office->id]);

        ShiftSchedule::factory()->create([
            'user_id' => $employee->id,
            'shift_id' => $shift->id,
            'work_date' => '2026-12-01',
        ]);

        $response = $this->actingAs($employee)->postJson(route('employee.attendance.clock-in'), [
            'latitude' => -6.18648600,
            'longitude' => 106.82299500,
            'accuracy' => 10.0,
            'photo' => $this->createRealWebpUpload(),
        ]);

        $response->assertCreated();
        $response->assertJsonPath('data.status', AttendanceStatus::Late->value);
        $response->assertJsonPath('data.late_minutes', 22);

        Carbon::setTestNow();
    }

    public function test_overnight_shift_clock_out_next_morning_updates_previous_work_date_record(): void
    {
        Storage::fake('local');

        $office = OfficeLocation::factory()->create([
            'latitude' => -6.18648600,
            'longitude' => 106.82299500,
            'radius_meters' => 100,
        ]);
        $nightShift = Shift::factory()->overnight()->create([
            'start_time' => '22:00:00',
            'end_time' => '06:00:00',
            'late_tolerance_minutes' => 15,
        ]);
        $nightWorker = User::factory()->create(['default_office_id' => $office->id]);

        ShiftSchedule::factory()->create([
            'user_id' => $nightWorker->id,
            'shift_id' => $nightShift->id,
            'work_date' => '2026-12-01',
        ]);

        Carbon::setTestNow(Carbon::create(2026, 12, 1, 21, 55, 0, 'Asia/Jakarta'));
        $this->actingAs($nightWorker)->postJson(route('employee.attendance.clock-in'), [
            'latitude' => -6.18648600,
            'longitude' => 106.82299500,
            'accuracy' => 8.0,
            'photo' => $this->createRealWebpUpload('in.webp'),
        ])->assertCreated();

        Carbon::setTestNow(Carbon::create(2026, 12, 2, 6, 5, 0, 'Asia/Jakarta'));
        $outResponse = $this->actingAs($nightWorker)->postJson(route('employee.attendance.clock-out'), [
            'latitude' => -6.18649000,
            'longitude' => 106.82299800,
            'accuracy' => 9.5,
            'photo' => $this->createRealWebpUpload('out.webp'),
        ]);

        $outResponse->assertOk();
        $outResponse->assertJsonPath('data.work_date', '2026-12-01');
        $outResponse->assertJsonPath('data.work_duration', '8j 10m');

        $this->assertDatabaseCount('attendances', 1);
        $record = Attendance::query()->firstOrFail();
        $this->assertSame('2026-12-01', $record->work_date->toDateString());
        $this->assertSame('2026-12-02 06:05:00', $record->clock_out_at->format('Y-m-d H:i:s'));
        $this->assertSame(490, $record->workDurationMinutes());
        Storage::disk('local')->assertExists($record->photo_out_path);

        Carbon::setTestNow();
    }

    public function test_anti_fraud_flags_two_accounts_clocking_in_from_same_ip_and_device_within_five_minutes(): void
    {
        Storage::fake('local');

        $office = OfficeLocation::factory()->create([
            'latitude' => -6.18648600,
            'longitude' => 106.82299500,
            'radius_meters' => 100,
        ]);
        Shift::factory()->create();

        $userA = User::factory()->create(['default_office_id' => $office->id]);
        $userB = User::factory()->create(['default_office_id' => $office->id]);
        $userC = User::factory()->create(['default_office_id' => $office->id]);

        $sharedUserAgent = 'Mozilla/5.0 (Linux; Android 14; Pixel 8) AppleWebKit/537.36 Chrome/126.0 Mobile';
        $sharedServer = ['REMOTE_ADDR' => '203.0.113.55', 'HTTP_USER_AGENT' => $sharedUserAgent];

        Carbon::setTestNow(Carbon::create(2026, 12, 1, 8, 0, 0, 'Asia/Jakarta'));
        $this->actingAs($userA)
            ->withServerVariables($sharedServer)
            ->postJson(route('employee.attendance.clock-in'), [
                'latitude' => -6.18648600,
                'longitude' => 106.82299500,
                'accuracy' => 10.0,
                'photo' => $this->createRealWebpUpload('a.webp'),
            ])
            ->assertCreated();

        $attendanceA = Attendance::query()->where('user_id', $userA->id)->firstOrFail();
        $this->assertFalse($attendanceA->is_flagged);

        Carbon::setTestNow(Carbon::create(2026, 12, 1, 8, 3, 0, 'Asia/Jakarta'));
        $this->actingAs($userB)
            ->withServerVariables($sharedServer)
            ->postJson(route('employee.attendance.clock-in'), [
                'latitude' => -6.18648600,
                'longitude' => 106.82299500,
                'accuracy' => 10.0,
                'photo' => $this->createRealWebpUpload('b.webp'),
            ])
            ->assertCreated()
            ->assertJsonPath('data.is_flagged', true);

        $attendanceA->refresh();
        $attendanceB = Attendance::query()->where('user_id', $userB->id)->firstOrFail();

        $this->assertTrue($attendanceA->is_flagged);
        $this->assertSame(AttendanceService::ANTI_FRAUD_REASON, $attendanceA->flag_reason);
        $this->assertTrue($attendanceB->is_flagged);
        $this->assertSame(AttendanceService::ANTI_FRAUD_REASON, $attendanceB->flag_reason);

        Carbon::setTestNow(Carbon::create(2026, 12, 1, 8, 9, 0, 'Asia/Jakarta'));
        $this->actingAs($userC)
            ->withServerVariables($sharedServer)
            ->postJson(route('employee.attendance.clock-in'), [
                'latitude' => -6.18648600,
                'longitude' => 106.82299500,
                'accuracy' => 10.0,
                'photo' => $this->createRealWebpUpload('c.webp'),
            ])
            ->assertCreated()
            ->assertJsonPath('data.is_flagged', false);

        Carbon::setTestNow();
    }

    public function test_employee_history_page_shows_monthly_records_for_authenticated_user_only(): void
    {
        $office = OfficeLocation::factory()->create(['name' => 'Kantor Pusat Jakarta']);
        $shift = Shift::factory()->create(['name' => 'Reguler']);
        $employee = User::factory()->create(['default_office_id' => $office->id]);
        $otherEmployee = User::factory()->create(['default_office_id' => $office->id]);

        Attendance::factory()->create([
            'user_id' => $employee->id,
            'office_id' => $office->id,
            'shift_id' => $shift->id,
            'work_date' => '2026-12-01',
            'clock_in_at' => Carbon::create(2026, 12, 1, 8, 0, 0, 'Asia/Jakarta'),
            'clock_out_at' => Carbon::create(2026, 12, 1, 17, 0, 0, 'Asia/Jakarta'),
        ]);

        Attendance::factory()->create([
            'user_id' => $otherEmployee->id,
            'office_id' => $office->id,
            'shift_id' => $shift->id,
            'work_date' => '2026-12-01',
            'late_minutes' => 99,
            'status' => AttendanceStatus::Late,
        ]);

        $response = $this->actingAs($employee)
            ->get(route('employee.attendance.history', ['month' => '2026-12']));

        $response->assertOk();
        $response->assertSee('Log Kehadiran Bulanan');
        $response->assertSee('9j 0m');
        $response->assertDontSee('+99 mnt');
    }
}
