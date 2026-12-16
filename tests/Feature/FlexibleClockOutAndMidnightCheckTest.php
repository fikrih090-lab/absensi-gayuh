<?php

namespace Tests\Feature;

use App\Enums\AttendanceStatus;
use App\Exports\AttendanceDailyDetailSheet;
use App\Models\Attendance;
use App\Models\AttendancePenalty;
use App\Models\OfficeLocation;
use App\Models\PenaltyRule;
use App\Models\Shift;
use App\Models\ShiftSchedule;
use App\Models\User;
use App\Services\AttendanceReportService;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class FlexibleClockOutAndMidnightCheckTest extends TestCase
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

    public function test_employee_can_clock_out_immediately_after_clock_in_without_minimum_time_or_early_penalty(): void
    {
        Storage::fake('local');
        PenaltyRule::factory()->create([
            'code' => PenaltyRule::CODE_NO_CLOCK_OUT,
            'amount' => 50000,
            'is_active' => true,
        ]);

        $office = OfficeLocation::factory()->create([
            'latitude' => -6.18648600,
            'longitude' => 106.82299500,
            'radius_meters' => 100,
        ]);
        $shift = Shift::factory()->create([
            'name' => 'Reguler',
            'start_time' => '08:00:00',
            'end_time' => '17:00:00',
            'is_overnight' => false,
        ]);
        $employee = User::factory()->create(['default_office_id' => $office->id]);

        ShiftSchedule::factory()->create([
            'user_id' => $employee->id,
            'shift_id' => $shift->id,
            'work_date' => '2026-12-01',
        ]);

        Carbon::setTestNow(Carbon::create(2026, 12, 1, 8, 0, 0, 'Asia/Jakarta'));

        $this->actingAs($employee)
            ->postJson(route('employee.attendance.clock-in'), [
                'latitude' => -6.18649000,
                'longitude' => 106.82299800,
                'accuracy' => 10.0,
                'photo' => $this->createRealWebpUpload('in.webp'),
            ])
            ->assertCreated();

        // Early clock-out before shift end (17:00) is blocked with clear Indonesian validation message
        Carbon::setTestNow(Carbon::create(2026, 12, 1, 8, 5, 0, 'Asia/Jakarta'));

        $this->actingAs($employee)
            ->postJson(route('employee.attendance.clock-out'), [
                'latitude' => -6.18649500,
                'longitude' => 106.82300100,
                'accuracy' => 12.0,
                'photo' => $this->createRealWebpUpload('early-out.webp'),
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('attendance');

        // Clock-out at shift end (17:00) succeeds cleanly with no penalty
        Carbon::setTestNow(Carbon::create(2026, 12, 1, 17, 0, 0, 'Asia/Jakarta'));

        $clockOutResponse = $this->actingAs($employee)
            ->postJson(route('employee.attendance.clock-out'), [
                'latitude' => -6.18649500,
                'longitude' => 106.82300100,
                'accuracy' => 12.0,
                'photo' => $this->createRealWebpUpload('out.webp'),
            ]);

        $clockOutResponse
            ->assertOk()
            ->assertJsonPath('data.work_duration', '9j 0m');

        $attendance = Attendance::query()->firstOrFail();
        $this->assertNotNull($attendance->clock_out_at);
        $this->assertFalse($attendance->is_missing_clock_out);
        $this->assertDatabaseCount('attendance_penalties', 0);

        Carbon::setTestNow();
    }

    public function test_midnight_check_marks_prior_day_open_regular_attendance_and_records_penalty_idempotently(): void
    {
        Storage::fake('local');

        $office = OfficeLocation::factory()->create();
        $regularShift = Shift::factory()->create([
            'name' => 'Reguler',
            'start_time' => '08:00:00',
            'end_time' => '17:00:00',
            'is_overnight' => false,
        ]);
        $rule = PenaltyRule::factory()->create([
            'code' => PenaltyRule::CODE_NO_CLOCK_OUT,
            'name' => 'Tidak Absen Pulang',
            'amount' => 50000.00,
            'is_active' => true,
        ]);

        $missedUser = User::factory()->create(['default_office_id' => $office->id]);
        $completedUser = User::factory()->create(['default_office_id' => $office->id]);

        $yesterdayOpen = Attendance::factory()->openSession()->create([
            'user_id' => $missedUser->id,
            'office_id' => $office->id,
            'shift_id' => $regularShift->id,
            'work_date' => '2026-12-01',
            'clock_in_at' => Carbon::create(2026, 12, 1, 8, 5, 0, 'Asia/Jakarta'),
        ]);

        $yesterdayCompleted = Attendance::factory()->create([
            'user_id' => $completedUser->id,
            'office_id' => $office->id,
            'shift_id' => $regularShift->id,
            'work_date' => '2026-12-01',
            'clock_in_at' => Carbon::create(2026, 12, 1, 8, 0, 0, 'Asia/Jakarta'),
            'clock_out_at' => Carbon::create(2026, 12, 1, 17, 1, 0, 'Asia/Jakarta'),
        ]);

        $todayOpen = Attendance::factory()->openSession()->create([
            'user_id' => $completedUser->id,
            'office_id' => $office->id,
            'shift_id' => $regularShift->id,
            'work_date' => '2026-12-02',
            'clock_in_at' => Carbon::create(2026, 12, 2, 0, 2, 0, 'Asia/Jakarta'),
        ]);

        // At 00:05 WIB, prior regular shift (clocked in 08:05) is still inside the 18-hour overtime grace window (until 02:05).
        Carbon::setTestNow(Carbon::create(2026, 12, 2, 0, 5, 0, 'Asia/Jakarta'));

        $this->artisan('attendance:check-missing-clockout')->assertSuccessful();

        $yesterdayOpen->refresh();
        $this->assertFalse($yesterdayOpen->is_missing_clock_out);
        $this->assertDatabaseCount('attendance_penalties', 0);

        // At 02:10 WIB (past 18-hour overtime cutoff 02:05), prior open shift is marked missing clock-out with penalty.
        Carbon::setTestNow(Carbon::create(2026, 12, 2, 2, 10, 0, 'Asia/Jakarta'));

        $this->artisan('attendance:check-missing-clockout')->assertSuccessful();

        $yesterdayOpen->refresh();
        $yesterdayCompleted->refresh();
        $todayOpen->refresh();

        $this->assertTrue($yesterdayOpen->is_missing_clock_out);
        $this->assertFalse($yesterdayCompleted->is_missing_clock_out);
        $this->assertFalse($todayOpen->is_missing_clock_out);
        $this->assertDatabaseCount('attendance_penalties', 1);
        $this->assertDatabaseHas('attendance_penalties', [
            'attendance_id' => $yesterdayOpen->id,
            'user_id' => $missedUser->id,
            'penalty_rule_id' => $rule->id,
            'penalty_date' => '2026-12-01',
            'amount' => 50000.00,
        ]);

        // Re-running the command on the same day must be strictly idempotent
        $this->artisan('attendance:check-missing-clockout')->assertSuccessful();
        $this->artisan('attendance:check-missing-clockout')->assertSuccessful();

        $this->assertDatabaseCount('attendance_penalties', 1);

        // Marked attendance past overtime cutoff must not block the employee from clocking in on the new workday
        $this->assertNull($missedUser->attendances()->openWithinHours(18, now())->first());

        Carbon::setTestNow();
    }

    public function test_midnight_check_skips_overnight_shift_until_four_hours_past_shift_end_time(): void
    {
        $office = OfficeLocation::factory()->create();
        $nightShift = Shift::factory()->overnight()->create([
            'name' => 'Malam',
            'start_time' => '22:00:00',
            'end_time' => '06:00:00',
            'is_overnight' => true,
        ]);
        PenaltyRule::factory()->create([
            'code' => PenaltyRule::CODE_NO_CLOCK_OUT,
            'amount' => 50000.00,
            'is_active' => true,
        ]);
        $nightWorker = User::factory()->create(['default_office_id' => $office->id]);

        $overnightAttendance = Attendance::factory()->openSession()->create([
            'user_id' => $nightWorker->id,
            'office_id' => $office->id,
            'shift_id' => $nightShift->id,
            'work_date' => '2026-12-01',
            'clock_in_at' => Carbon::create(2026, 12, 1, 21, 55, 0, 'Asia/Jakarta'),
        ]);

        // 00:05 WIB: still actively working overnight shift -> skip
        Carbon::setTestNow(Carbon::create(2026, 12, 2, 0, 5, 0, 'Asia/Jakarta'));
        $this->artisan('attendance:check-missing-clockout')->assertSuccessful();
        $this->assertFalse($overnightAttendance->fresh()->is_missing_clock_out);
        $this->assertDatabaseCount('attendance_penalties', 0);

        // 10:00 WIB: exact end_time (06:00) + 4h tolerance -> still skip
        Carbon::setTestNow(Carbon::create(2026, 12, 2, 10, 0, 0, 'Asia/Jakarta'));
        $this->artisan('attendance:check-missing-clockout')->assertSuccessful();
        $this->assertFalse($overnightAttendance->fresh()->is_missing_clock_out);
        $this->assertDatabaseCount('attendance_penalties', 0);

        // 10:01 WIB: past end_time + 4h tolerance -> mark missing clock-out and record penalty
        Carbon::setTestNow(Carbon::create(2026, 12, 2, 10, 1, 0, 'Asia/Jakarta'));
        $this->artisan('attendance:check-missing-clockout')->assertSuccessful();
        $this->assertTrue($overnightAttendance->fresh()->is_missing_clock_out);
        $this->assertDatabaseCount('attendance_penalties', 1);

        // Next day 00:05 WIB -> idempotent
        Carbon::setTestNow(Carbon::create(2026, 12, 3, 0, 5, 0, 'Asia/Jakarta'));
        $this->artisan('attendance:check-missing-clockout')->assertSuccessful();
        $this->assertDatabaseCount('attendance_penalties', 1);

        Carbon::setTestNow();
    }

    public function test_midnight_check_still_marks_attendance_without_penalty_when_rule_is_inactive(): void
    {
        $office = OfficeLocation::factory()->create();
        $shift = Shift::factory()->create(['is_overnight' => false]);
        PenaltyRule::factory()->inactive()->create(['code' => PenaltyRule::CODE_NO_CLOCK_OUT]);
        $employee = User::factory()->create(['default_office_id' => $office->id]);

        $attendance = Attendance::factory()->openSession()->create([
            'user_id' => $employee->id,
            'office_id' => $office->id,
            'shift_id' => $shift->id,
            'work_date' => '2026-12-01',
            'clock_in_at' => Carbon::create(2026, 12, 1, 8, 10, 0, 'Asia/Jakarta'),
        ]);

        // Past the 18-hour overtime cutoff (08:10 + 18h = 02:10 WIB next day)
        Carbon::setTestNow(Carbon::create(2026, 12, 2, 2, 15, 0, 'Asia/Jakarta'));
        $this->artisan('attendance:check-missing-clockout')->assertSuccessful();

        $this->assertTrue($attendance->fresh()->is_missing_clock_out);
        $this->assertSame(0, AttendancePenalty::query()->count());

        Carbon::setTestNow();
    }

    public function test_scheduler_registers_missing_clock_out_command_hourly_at_minute_05_wib(): void
    {
        $schedule = app(Schedule::class);
        $event = collect($schedule->events())
            ->first(fn ($e): bool => str_contains((string) $e->command, 'attendance:check-missing-clockout'));

        $this->assertNotNull($event);
        $this->assertSame('5 * * * *', $event->expression);
        $this->assertSame('Asia/Jakarta', $event->timezone);
    }

    public function test_dashboard_history_reports_and_exports_show_and_filter_missing_clock_out(): void
    {
        $office = OfficeLocation::factory()->create(['name' => 'Kantor Pusat Jakarta']);
        $shift = Shift::factory()->create(['name' => 'Reguler']);
        $hrd = User::factory()->hrd()->create(['default_office_id' => $office->id]);
        $missingUser = User::factory()->create([
            'employee_code' => 'EMP-901',
            'name' => 'Budi Lupa Pulang',
            'division' => 'Operasional',
            'default_office_id' => $office->id,
        ]);
        $normalUser = User::factory()->create([
            'employee_code' => 'EMP-902',
            'name' => 'Citra Pulang Normal',
            'division' => 'Operasional',
            'default_office_id' => $office->id,
        ]);

        $targetDate = '2026-12-01';

        Attendance::factory()->missingClockOut()->create([
            'user_id' => $missingUser->id,
            'office_id' => $office->id,
            'shift_id' => $shift->id,
            'work_date' => $targetDate,
            'clock_in_at' => Carbon::create(2026, 12, 1, 8, 2, 0, 'Asia/Jakarta'),
            'status' => AttendanceStatus::Present,
        ]);

        Attendance::factory()->create([
            'user_id' => $normalUser->id,
            'office_id' => $office->id,
            'shift_id' => $shift->id,
            'work_date' => $targetDate,
            'clock_in_at' => Carbon::create(2026, 12, 1, 7, 58, 0, 'Asia/Jakarta'),
            'clock_out_at' => Carbon::create(2026, 12, 1, 17, 2, 0, 'Asia/Jakarta'),
            'status' => AttendanceStatus::Present,
        ]);

        Carbon::setTestNow(Carbon::create(2026, 12, 2, 9, 0, 0, 'Asia/Jakarta'));

        // Employee dashboard & history show badge
        $this->actingAs($missingUser)
            ->get(route('employee.dashboard'))
            ->assertOk()
            ->assertSee('Tidak Absen Pulang');

        $this->actingAs($missingUser)
            ->get(route('employee.attendance.history', ['month' => '2026-12']))
            ->assertOk()
            ->assertSee('Tidak Absen Pulang');

        // HRD dashboard filter: missing_clock_out shows only missing user
        $this->actingAs($hrd)
            ->get(route('admin.dashboard', ['date' => $targetDate, 'status' => 'missing_clock_out']))
            ->assertOk()
            ->assertSee('Budi Lupa Pulang')
            ->assertSee('Tidak Absen Pulang')
            ->assertDontSee('Citra Pulang Normal');

        // HRD reports filter: condition=missing_clock_out
        $reportFilters = [
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-31',
            'condition' => 'missing_clock_out',
        ];

        $reportResponse = $this->actingAs($hrd)
            ->get(route('admin.reports.index', $reportFilters));

        $reportResponse
            ->assertOk()
            ->assertSee('Budi Lupa Pulang')
            ->assertSee('Tidak Absen Pulang')
            ->assertViewHas('report', fn (array $report): bool => $report['summary_rows']->isEmpty()
                && $report['totals']['missing_clock_out'] === 1)
            ->assertViewHas('detailRows', function ($detailRows) use ($missingUser, $normalUser): bool {
                $ids = $detailRows->pluck('user_id')->all();

                return in_array($missingUser->id, $ids, true)
                    && ! in_array($normalUser->id, $ids, true);
            });

        // Full-access Admin receives both filtered Payroll summary rows and daily detail rows
        $admin = User::factory()->admin()->create(['default_office_id' => $office->id]);
        $this->actingAs($admin)
            ->get(route('admin.reports.index', $reportFilters))
            ->assertOk()
            ->assertViewHas('report', function (array $report) use ($missingUser, $normalUser): bool {
                $ids = $report['summary_rows']->pluck('user_id')->all();

                return in_array($missingUser->id, $ids, true)
                    && ! in_array($normalUser->id, $ids, true)
                    && $report['totals']['missing_clock_out'] === 1;
            });

        // Verify Excel sheet mapping contains "Tidak Absen Pulang"
        $reportService = app(AttendanceReportService::class);
        $detailQuery = $reportService->detailQuery(
            CarbonImmutable::parse('2026-12-01', 'Asia/Jakarta'),
            CarbonImmutable::parse('2026-12-31', 'Asia/Jakarta'),
            null,
            null,
            true
        );
        $sheet = new AttendanceDailyDetailSheet($detailQuery);
        $mappedRow = $sheet->map($detailQuery->firstOrFail());
        $this->assertContains('Tidak Absen Pulang', $mappedRow);

        // Verify Excel and PDF download endpoints succeed with filter
        $this->actingAs($hrd)
            ->get(route('admin.reports.export.excel', $reportFilters))
            ->assertOk();

        $pdfResponse = $this->actingAs($hrd)
            ->get(route('admin.reports.export.pdf', $reportFilters));

        $pdfResponse->assertOk();
        $this->assertStringStartsWith('%PDF-', (string) $pdfResponse->getContent());

        Carbon::setTestNow();
    }
}
