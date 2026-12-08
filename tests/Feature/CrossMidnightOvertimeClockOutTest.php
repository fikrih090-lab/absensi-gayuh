<?php

namespace Tests\Feature;

use App\Exports\AttendanceDailyDetailSheet;
use App\Models\Attendance;
use App\Models\AttendanceCheckout;
use App\Models\AttendancePenalty;
use App\Models\OfficeLocation;
use App\Models\PenaltyRule;
use App\Models\Shift;
use App\Models\ShiftSchedule;
use App\Models\User;
use App\Services\AttendanceReportService;
use App\Services\PenaltyService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CrossMidnightOvertimeClockOutTest extends TestCase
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

    public function test_day_or_afternoon_shift_employee_working_overtime_past_midnight_can_clock_out_and_updates_reports(): void
    {
        Storage::fake('local');

        $office = OfficeLocation::factory()->create([
            'name' => 'Kantor Pusat GayuhNet',
            'latitude' => -6.18648600,
            'longitude' => 106.82299500,
            'radius_meters' => 120,
        ]);

        $afternoonShift = Shift::factory()->create([
            'name' => 'Siang',
            'start_time' => '14:00:00',
            'end_time' => '22:00:00',
            'late_tolerance_minutes' => 15,
            'is_overnight' => false,
        ]);

        PenaltyRule::factory()->create([
            'code' => PenaltyRule::CODE_NO_CLOCK_OUT,
            'name' => 'Tidak Absen Pulang',
            'amount' => 50000.00,
            'is_active' => true,
        ]);

        $hrd = User::factory()->hrd()->create(['default_office_id' => $office->id]);
        $employee = User::factory()->create([
            'name' => 'Rafi Lembur Siang',
            'division' => 'Teknisi',
            'default_office_id' => $office->id,
        ]);

        ShiftSchedule::factory()->create([
            'user_id' => $employee->id,
            'shift_id' => $afternoonShift->id,
            'work_date' => '2026-12-01',
        ]);

        // 1. Clock-In for Shift Siang at 14:00 WIB on Dec 1.
        Carbon::setTestNow(Carbon::create(2026, 12, 1, 14, 0, 0, 'Asia/Jakarta'));

        $this->actingAs($employee)
            ->postJson(route('employee.attendance.clock-in'), [
                'latitude' => -6.18649000,
                'longitude' => 106.82299800,
                'accuracy' => 10.0,
                'photo' => $this->createRealWebpUpload('in-siang.webp'),
            ])
            ->assertCreated();

        // Early clock-out at 21:00 WIB on Dec 1 is still rejected per shift end (22:00 WIB).
        Carbon::setTestNow(Carbon::create(2026, 12, 1, 21, 0, 0, 'Asia/Jakarta'));

        $this->actingAs($employee)
            ->postJson(route('employee.attendance.clock-out'), [
                'latitude' => -6.18649000,
                'longitude' => 106.82299800,
                'accuracy' => 10.0,
                'photo' => $this->createRealWebpUpload('early-out.webp'),
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('attendance');

        // 2. Midnight scheduler runs at 00:05 WIB on Dec 2: must NOT mark Shift Siang overtime session as missing clock-out.
        Carbon::setTestNow(Carbon::create(2026, 12, 2, 0, 5, 0, 'Asia/Jakarta'));
        $this->artisan('attendance:check-missing-clockout')->assertSuccessful();

        $attendance = Attendance::query()->where('user_id', $employee->id)->firstOrFail();
        $this->assertFalse($attendance->is_missing_clock_out);
        $this->assertDatabaseCount('attendance_penalties', 0);

        // 3. Employee opens attendance & dashboard pages at 00:30 WIB on Dec 2: open session from Dec 1 is active and ready to clock out.
        Carbon::setTestNow(Carbon::create(2026, 12, 2, 0, 30, 0, 'Asia/Jakarta'));

        $this->actingAs($employee)
            ->get(route('employee.attendance.index'))
            ->assertOk()
            ->assertViewHas('hasOpenSession', true)
            ->assertViewHas('mode', 'clock_out')
            ->assertViewHas('isCrossDayOpenSession', true)
            ->assertSee('lembur / lintas hari');

        $this->actingAs($employee)
            ->get(route('employee.dashboard'))
            ->assertOk()
            ->assertViewHas('openAttendance', fn (?Attendance $att): bool => $att?->id === $attendance->id)
            ->assertSee('Lakukan Absen Pulang');

        // 4. Employee clocks out at 00:30 WIB on Dec 2: saved cleanly in attendance_checkouts linked to Dec 1 attendance.
        $this->actingAs($employee)
            ->postJson(route('employee.attendance.clock-out'), [
                'latitude' => -6.18649200,
                'longitude' => 106.82299900,
                'accuracy' => 11.0,
                'photo' => $this->createRealWebpUpload('out-overtime.webp'),
            ])
            ->assertOk()
            ->assertJsonPath('data.work_date', '2026-12-01')
            ->assertJsonPath('data.checked_out_at', '00:30:00')
            ->assertJsonPath('data.is_late', false)
            ->assertJsonPath('data.late_minutes', 0)
            ->assertJsonPath('data.work_duration', '10j 30m');

        $checkout = AttendanceCheckout::query()->where('attendance_id', $attendance->id)->firstOrFail();
        $this->assertSame('2026-12-01', $checkout->work_date->toDateString());
        $this->assertSame('2026-12-02 00:30:00', $checkout->checked_out_at->setTimezone('Asia/Jakarta')->format('Y-m-d H:i:s'));
        $this->assertFalse($checkout->is_late);
        $this->assertSame(0, $checkout->late_minutes);

        $rawRow = DB::table('attendances')->where('id', $attendance->id)->first();
        $this->assertNull($rawRow->clock_out_at);
        $this->assertFalse((bool) $rawRow->is_missing_clock_out);

        // 5. Even when scheduler runs later at 08:05 WIB, completed overtime session is never marked missing.
        Carbon::setTestNow(Carbon::create(2026, 12, 2, 8, 5, 0, 'Asia/Jakarta'));
        $this->artisan('attendance:check-missing-clockout')->assertSuccessful();
        $this->assertFalse($attendance->fresh()->is_missing_clock_out);
        $this->assertDatabaseCount('attendance_penalties', 0);

        // 6. Verify Dashboard, Stat Details, Rekap, Excel, and PDF reflect valid check-out (not missing clock-out).
        $this->actingAs($hrd)
            ->get(route('admin.dashboard', ['date' => '2026-12-01']))
            ->assertOk()
            ->assertSee('Rafi Lembur Siang')
            ->assertSee('00:30')
            ->assertViewHas('stats', fn (array $stats): bool => $stats['present'] === 1 && $stats['missing_clock_out'] === 0);

        $this->actingAs($hrd)
            ->getJson(route('admin.dashboard.stat-details', ['date' => '2026-12-01', 'category' => 'present']))
            ->assertOk()
            ->assertJsonPath('count', 1)
            ->assertJsonPath('items.0.timeLabel', '14:00 - 00:30 (+1h)');

        $reportService = app(AttendanceReportService::class);
        $report = $reportService->generate(
            CarbonImmutable::parse('2026-12-01', 'Asia/Jakarta'),
            CarbonImmutable::parse('2026-12-01', 'Asia/Jakarta'),
            null,
            $employee->id
        );
        $this->assertSame(0, $report['totals']['missing_clock_out']);
        $this->assertSame('10j 30m', $report['summary_rows']->first()['formatted_work_hours']);

        $detailQuery = $reportService->detailQuery(
            CarbonImmutable::parse('2026-12-01', 'Asia/Jakarta'),
            CarbonImmutable::parse('2026-12-01', 'Asia/Jakarta'),
            null,
            $employee->id
        );
        $sheet = new AttendanceDailyDetailSheet($detailQuery);
        $mapped = $sheet->map($detailQuery->firstOrFail());
        $this->assertSame('2026-12-02 00:30:00', $mapped[10]);
        $this->assertSame('Sudah Pulang', $mapped[16]);

        Carbon::setTestNow();
    }

    public function test_regular_morning_shift_overtime_past_16_hours_still_clocks_out_at_01_00_next_day(): void
    {
        Storage::fake('local');

        $office = OfficeLocation::factory()->create([
            'latitude' => -6.18648600,
            'longitude' => 106.82299500,
            'radius_meters' => 120,
        ]);

        $regularShift = Shift::factory()->create([
            'name' => 'Reguler',
            'start_time' => '08:00:00',
            'end_time' => '17:00:00',
            'is_overnight' => false,
        ]);

        $employee = User::factory()->create([
            'name' => 'Dina Lembur Reguler',
            'default_office_id' => $office->id,
        ]);

        ShiftSchedule::factory()->create([
            'user_id' => $employee->id,
            'shift_id' => $regularShift->id,
            'work_date' => '2026-12-01',
        ]);

        // Clock-In at 08:00 WIB on Dec 1.
        Carbon::setTestNow(Carbon::create(2026, 12, 1, 8, 0, 0, 'Asia/Jakarta'));

        $this->actingAs($employee)
            ->postJson(route('employee.attendance.clock-in'), [
                'latitude' => -6.18649000,
                'longitude' => 106.82299800,
                'accuracy' => 10.0,
                'photo' => $this->createRealWebpUpload('in-reguler.webp'),
            ])
            ->assertCreated();

        // 00:05 WIB next day: scheduler must NOT close it prematurely.
        Carbon::setTestNow(Carbon::create(2026, 12, 2, 0, 5, 0, 'Asia/Jakarta'));
        $this->artisan('attendance:check-missing-clockout')->assertSuccessful();

        $attendance = Attendance::query()->where('user_id', $employee->id)->firstOrFail();
        $this->assertFalse($attendance->is_missing_clock_out);

        // 01:00 WIB next day (17 hours after 08:00 clock-in): clock-out succeeds cleanly!
        Carbon::setTestNow(Carbon::create(2026, 12, 2, 1, 0, 0, 'Asia/Jakarta'));

        $this->actingAs($employee)
            ->postJson(route('employee.attendance.clock-out'), [
                'latitude' => -6.18649200,
                'longitude' => 106.82299900,
                'accuracy' => 10.0,
                'photo' => $this->createRealWebpUpload('out-reguler-0100.webp'),
            ])
            ->assertOk()
            ->assertJsonPath('data.work_date', '2026-12-01')
            ->assertJsonPath('data.checked_out_at', '01:00:00')
            ->assertJsonPath('data.work_duration', '17j 0m');

        $this->assertDatabaseHas('attendance_checkouts', [
            'attendance_id' => $attendance->id,
            'work_date' => '2026-12-01',
            'is_late' => false,
            'late_minutes' => 0,
        ]);

        Carbon::setTestNow();
    }

    public function test_prematurely_flagged_missing_clock_out_within_overtime_window_recovers_on_clock_out_and_clears_penalty(): void
    {
        Storage::fake('local');

        $office = OfficeLocation::factory()->create([
            'latitude' => -6.18648600,
            'longitude' => 106.82299500,
            'radius_meters' => 120,
        ]);

        $afternoonShift = Shift::factory()->create([
            'name' => 'Siang',
            'start_time' => '14:00:00',
            'end_time' => '22:00:00',
            'is_overnight' => false,
        ]);

        $noClockOutRule = PenaltyRule::factory()->create([
            'code' => PenaltyRule::CODE_NO_CLOCK_OUT,
            'name' => 'Tidak Absen Pulang',
            'amount' => 50000.00,
            'is_active' => true,
        ]);

        $employee = User::factory()->create([
            'name' => 'Farhan Pulih Lembur',
            'default_office_id' => $office->id,
        ]);

        // Simulate an attendance from yesterday that was prematurely flagged as missing clock-out at 00:05.
        $attendance = Attendance::factory()->missingClockOut()->create([
            'user_id' => $employee->id,
            'office_id' => $office->id,
            'shift_id' => $afternoonShift->id,
            'work_date' => '2026-12-01',
            'clock_in_at' => Carbon::create(2026, 12, 1, 14, 0, 0, 'Asia/Jakarta'),
        ]);

        app(PenaltyService::class)->recordMissingClockOutPenalty($attendance, $noClockOutRule);
        $this->assertSame(1, AttendancePenalty::query()->where('attendance_id', $attendance->id)->count());

        // At 01:00 WIB on Dec 2 (still well inside 14:00 + 18h = 08:00 WIB cutoff), employee opens page and clocks out.
        Carbon::setTestNow(Carbon::create(2026, 12, 2, 1, 0, 0, 'Asia/Jakarta'));

        $this->actingAs($employee)
            ->get(route('employee.attendance.index'))
            ->assertOk()
            ->assertViewHas('hasOpenSession', true)
            ->assertViewHas('mode', 'clock_out');

        $this->actingAs($employee)
            ->postJson(route('employee.attendance.clock-out'), [
                'latitude' => -6.18649000,
                'longitude' => 106.82299800,
                'accuracy' => 12.0,
                'photo' => $this->createRealWebpUpload('recover-out.webp'),
            ])
            ->assertOk()
            ->assertJsonPath('data.checked_out_at', '01:00:00')
            ->assertJsonPath('data.work_duration', '11j 0m');

        $attendance->refresh();
        $this->assertFalse($attendance->is_missing_clock_out);
        $this->assertTrue($attendance->hasCheckedOut());
        $this->assertSame(0, AttendancePenalty::query()->where('attendance_id', $attendance->id)->count());

        $report = app(AttendanceReportService::class)->generate(
            CarbonImmutable::parse('2026-12-01', 'Asia/Jakarta'),
            CarbonImmutable::parse('2026-12-01', 'Asia/Jakarta'),
            null,
            $employee->id
        );
        $this->assertSame(0, $report['totals']['missing_clock_out']);

        Carbon::setTestNow();
    }
}
