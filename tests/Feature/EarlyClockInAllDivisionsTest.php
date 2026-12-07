<?php

namespace Tests\Feature;

use App\Enums\AttendanceStatus;
use App\Enums\PenaltyRuleType;
use App\Models\Attendance;
use App\Models\OfficeLocation;
use App\Models\PenaltyRule;
use App\Models\Shift;
use App\Models\ShiftSchedule;
use App\Models\User;
use App\Services\AttendanceReportService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class EarlyClockInAllDivisionsTest extends TestCase
{
    use RefreshDatabase;

    private function createRealJpegUpload(string $filename = 'selfie.jpg'): UploadedFile
    {
        $tmpPath = tempnam(sys_get_temp_dir(), 'jpg_');
        $image = imagecreatetruecolor(160, 120);
        $bg = imagecolorallocate($image, 74, 85, 120);
        imagefill($image, 0, 0, $bg);
        imagejpeg($image, $tmpPath, 82);
        imagedestroy($image);

        return new UploadedFile($tmpPath, $filename, 'image/jpeg', null, true);
    }

    public function test_early_clock_in_succeeds_with_zero_late_minutes_and_no_penalty_across_all_divisions_and_shifts(): void
    {
        Storage::fake('local');

        $office = OfficeLocation::factory()->create([
            'latitude' => -6.18648600,
            'longitude' => 106.82299500,
            'radius_meters' => 100,
        ]);

        // Strict 0-minute tolerance on Reguler to prove early clock-in (and exact start time) is never marked late
        $regulerZeroTol = Shift::factory()->create([
            'name' => 'Reguler',
            'start_time' => '08:00:00',
            'end_time' => '17:00:00',
            'late_tolerance_minutes' => 0,
            'is_overnight' => false,
        ]);

        $pagi = Shift::factory()->create([
            'name' => 'Pagi',
            'start_time' => '07:00:00',
            'end_time' => '15:00:00',
            'late_tolerance_minutes' => 15,
            'is_overnight' => false,
        ]);

        $siang = Shift::factory()->create([
            'name' => 'Siang',
            'start_time' => '14:00:00',
            'end_time' => '22:00:00',
            'late_tolerance_minutes' => 15,
            'is_overnight' => false,
        ]);

        $malam = Shift::factory()->overnight()->create([
            'name' => 'Malam',
            'start_time' => '22:00:00',
            'end_time' => '06:00:00',
            'late_tolerance_minutes' => 15,
            'is_overnight' => true,
        ]);

        PenaltyRule::factory()->create([
            'code' => 'late_any_minute',
            'name' => 'Denda Telat >= 1 Menit',
            'rule_type' => PenaltyRuleType::LateTiered,
            'min_late_minutes' => 1,
            'max_late_minutes' => null,
            'amount' => 25000,
            'is_active' => true,
        ]);

        $financeEmp = User::factory()->create([
            'employee_code' => 'FIN-001',
            'division' => 'Finance',
            'default_office_id' => $office->id,
        ]);
        $hrd = User::factory()->hrd()->create([
            'employee_code' => 'HRD-009',
            'default_office_id' => $office->id,
        ]);
        $intern = User::factory()->intern()->create([
            'employee_code' => 'PKL-009',
            'division' => 'Engineering',
            'default_office_id' => $office->id,
        ]);
        $nocEmp = User::factory()->create([
            'employee_code' => 'NOC-009',
            'division' => 'NOC',
            'default_office_id' => $office->id,
        ]);
        $helpdeskEmp = User::factory()->create([
            'employee_code' => 'HLP-009',
            'division' => 'Helpdesk',
            'default_office_id' => $office->id,
        ]);

        foreach ([$financeEmp, $hrd, $intern] as $fixedUser) {
            ShiftSchedule::factory()->create([
                'user_id' => $fixedUser->id,
                'shift_id' => $regulerZeroTol->id,
                'work_date' => '2026-12-07',
            ]);
        }

        // 1. Finance clocks in 45 minutes early (07:15 vs 08:00 start, 0m tolerance) -> Present, 0 late, 0 penalty
        Carbon::setTestNow(Carbon::create(2026, 12, 7, 7, 15, 0, 'Asia/Jakarta'));
        $this->actingAs($financeEmp)->postJson(route('employee.attendance.clock-in'), [
            'latitude' => -6.18648600,
            'longitude' => 106.82299500,
            'accuracy' => 10.0,
            'photo' => $this->createRealJpegUpload('fin-early.jpg'),
        ])
            ->assertCreated()
            ->assertJsonPath('data.shift_id', $regulerZeroTol->id)
            ->assertJsonPath('data.status', AttendanceStatus::Present->value)
            ->assertJsonPath('data.late_minutes', 0);

        // 2. HRD clocks in 1 hour 30 minutes early (06:30 vs 08:00) -> Present, 0 late
        Carbon::setTestNow(Carbon::create(2026, 12, 7, 6, 30, 0, 'Asia/Jakarta'));
        $this->actingAs($hrd)->postJson(route('admin.attendance.clock-in'), [
            'latitude' => -6.18648600,
            'longitude' => 106.82299500,
            'accuracy' => 10.0,
            'photo' => $this->createRealJpegUpload('hrd-early.jpg'),
        ])
            ->assertCreated()
            ->assertJsonPath('data.shift_id', $regulerZeroTol->id)
            ->assertJsonPath('data.status', AttendanceStatus::Present->value)
            ->assertJsonPath('data.late_minutes', 0);

        // 3. Intern clocks in at exact shift start (08:00:00 vs 08:00:00, 0m tolerance) -> Present, 0 late
        Carbon::setTestNow(Carbon::create(2026, 12, 7, 8, 0, 0, 'Asia/Jakarta'));
        $this->actingAs($intern)->postJson(route('employee.attendance.clock-in'), [
            'latitude' => -6.18648600,
            'longitude' => 106.82299500,
            'accuracy' => 10.0,
            'photo' => $this->createRealJpegUpload('intern-exact.jpg'),
        ])
            ->assertCreated()
            ->assertJsonPath('data.status', AttendanceStatus::Present->value)
            ->assertJsonPath('data.late_minutes', 0);

        // 4. Helpdesk clocks in early (12:30) explicitly choosing Shift Siang (14:00 - 22:00) -> Present, 0 late
        Carbon::setTestNow(Carbon::create(2026, 12, 7, 12, 30, 0, 'Asia/Jakarta'));
        $this->actingAs($helpdeskEmp)->postJson(route('employee.attendance.clock-in'), [
            'latitude' => -6.18648600,
            'longitude' => 106.82299500,
            'accuracy' => 10.0,
            'shift_id' => $siang->id,
            'photo' => $this->createRealJpegUpload('helpdesk-early.jpg'),
        ])
            ->assertCreated()
            ->assertJsonPath('data.shift_id', $siang->id)
            ->assertJsonPath('data.status', AttendanceStatus::Present->value)
            ->assertJsonPath('data.late_minutes', 0);

        // 5. NOC clocks in early (20:30) for overnight Shift Malam (22:00 - 06:00 next day) -> Present, 0 late
        Carbon::setTestNow(Carbon::create(2026, 12, 7, 20, 30, 0, 'Asia/Jakarta'));
        $this->actingAs($nocEmp)->postJson(route('employee.attendance.clock-in'), [
            'latitude' => -6.18648600,
            'longitude' => 106.82299500,
            'accuracy' => 10.0,
            'shift_id' => $malam->id,
            'photo' => $this->createRealJpegUpload('noc-night-early.jpg'),
        ])
            ->assertCreated()
            ->assertJsonPath('data.work_date', '2026-12-07')
            ->assertJsonPath('data.shift_id', $malam->id)
            ->assertJsonPath('data.status', AttendanceStatus::Present->value)
            ->assertJsonPath('data.late_minutes', 0);

        // Zero late penalties recorded across all 5 early clock-ins
        $this->assertDatabaseCount('attendance_penalties', 0);

        // Verify overnight NOC clock-out next morning at 06:00 records accurate duration (9j 30m) & report totals
        Carbon::setTestNow(Carbon::create(2026, 12, 8, 6, 0, 0, 'Asia/Jakarta'));
        $this->actingAs($nocEmp)->postJson(route('employee.attendance.clock-out'), [
            'latitude' => -6.18648600,
            'longitude' => 106.82299500,
            'accuracy' => 10.0,
            'photo' => $this->createRealJpegUpload('noc-night-out.jpg'),
        ])
            ->assertOk()
            ->assertJsonPath('data.work_date', '2026-12-07')
            ->assertJsonPath('data.work_duration', '9j 30m');

        $report = app(AttendanceReportService::class)->generate(
            CarbonImmutable::parse('2026-12-07', 'Asia/Jakarta'),
            CarbonImmutable::parse('2026-12-07', 'Asia/Jakarta'),
        );

        $this->assertSame(5, $report['totals']['attended']);
        $this->assertSame(0, $report['totals']['late']);
        $this->assertSame(0, $report['totals']['late_minutes']);
        $this->assertSame(0.0, (float) $report['totals']['penalty_amount']);

        // 6. Verify late clock-in past shift start + tolerance STILL triggers Late status and penalty
        Carbon::setTestNow(Carbon::create(2026, 12, 8, 7, 25, 0, 'Asia/Jakarta'));
        $this->actingAs($helpdeskEmp)->postJson(route('employee.attendance.clock-in'), [
            'latitude' => -6.18648600,
            'longitude' => 106.82299500,
            'accuracy' => 10.0,
            'shift_id' => $pagi->id,
            'photo' => $this->createRealJpegUpload('helpdesk-late.jpg'),
        ])
            ->assertCreated()
            ->assertJsonPath('data.status', AttendanceStatus::Late->value)
            ->assertJsonPath('data.late_minutes', 10);

        $this->assertDatabaseCount('attendance_penalties', 1);

        // Verify actual clock_in_at timestamp is persisted accurately for early Finance user
        $financeAtt = Attendance::query()->where('user_id', $financeEmp->id)->firstOrFail();
        $this->assertSame('2026-12-07 07:15:00', $financeAtt->clock_in_at->format('Y-m-d H:i:s'));
        $this->assertSame($regulerZeroTol->id, $financeAtt->shift_id);

        Carbon::setTestNow();
    }
}
