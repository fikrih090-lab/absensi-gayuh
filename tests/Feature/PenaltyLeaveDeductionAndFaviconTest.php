<?php

namespace Tests\Feature;

use App\Enums\AttendanceStatus;
use App\Enums\PenaltyRuleType;
use App\Exports\AttendancePayrollSummarySheet;
use App\Models\Attendance;
use App\Models\AttendancePenalty;
use App\Models\LeaveBalance;
use App\Models\OfficeLocation;
use App\Models\PenaltyRule;
use App\Models\Shift;
use App\Models\ShiftSchedule;
use App\Models\User;
use App\Services\AdminBadgeService;
use App\Services\AttendanceReportService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PenaltyLeaveDeductionAndFaviconTest extends TestCase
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

    public function test_gayuh_favicon_assets_exist_and_are_rendered_in_guest_and_app_layouts(): void
    {
        $this->assertFileExists(public_path('favicon.ico'));
        $this->assertFileExists(public_path('favicon-32x32.png'));
        $this->assertFileExists(public_path('apple-touch-icon.png'));
        $this->assertGreaterThan(100, filesize(public_path('favicon.ico')));

        $this->get('/login')
            ->assertOk()
            ->assertSee('favicon-32x32.png', false)
            ->assertSee('images/logo-gayuh.png', false)
            ->assertSee('favicon.ico', false);

        $office = OfficeLocation::factory()->create();
        $hrd = User::factory()->hrd()->create(['default_office_id' => $office->id]);

        $this->actingAs($hrd)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('favicon-32x32.png', false)
            ->assertSee('images/logo-gayuh.png', false)
            ->assertSee('favicon.ico', false);
    }

    public function test_hrd_can_crud_penalty_rules_with_potong_cuti_options_and_validation_enforces_sanction(): void
    {
        $office = OfficeLocation::factory()->create();
        $hrd = User::factory()->hrd()->create(['default_office_id' => $office->id]);

        $this->actingAs($hrd)
            ->get(route('admin.penalties.index', ['tab' => 'rules']))
            ->assertOk()
            ->assertSee('Bentuk Sanksi')
            ->assertSee('Potong Cuti (Hari)')
            ->assertSee('Potong Kuota Cuti (Hari)');

        // Rejects zero-sanction rule (amount 0 and leave_deduction_days 0)
        $this->actingAs($hrd)
            ->post(route('admin.penalties.rules.store'), [
                'code' => 'empty_rule',
                'rule_type' => PenaltyRuleType::LateTiered->value,
                'sanction_mode' => 'monetary',
                'name' => 'Aturan Kosong',
                'min_late_minutes' => 10,
                'amount' => 0,
                'leave_deduction_days' => 0,
            ])
            ->assertSessionHasErrors('amount');

        // Pure Potong Cuti rule (amount = 0, leave_deduction_days = 1)
        $this->actingAs($hrd)
            ->post(route('admin.penalties.rules.store'), [
                'code' => 'late_cuti_only',
                'rule_type' => PenaltyRuleType::LateTiered->value,
                'sanction_mode' => 'leave',
                'name' => 'Telat >= 60 Menit Potong Cuti',
                'min_late_minutes' => 60,
                'amount' => 25000, // Should be forced to 0 when sanction_mode = leave
                'leave_deduction_days' => 1,
                'is_active' => true,
            ])
            ->assertRedirect();

        $rule = PenaltyRule::query()->where('code', 'late_cuti_only')->firstOrFail();
        $this->assertSame(0.0, (float) $rule->amount);
        $this->assertSame(1, $rule->leave_deduction_days);
        $this->assertSame('leave', $rule->sanctionMode());
        $this->assertSame('Potong 1 hari cuti', $rule->formattedSanction());

        // Edit to combined (Rp 20.000 + Potong 2 hari cuti)
        $this->actingAs($hrd)
            ->put(route('admin.penalties.rules.update', $rule), [
                'code' => 'late_cuti_only',
                'rule_type' => PenaltyRuleType::LateTiered->value,
                'sanction_mode' => 'both',
                'name' => 'Telat >= 60 Menit (Denda + Cuti)',
                'min_late_minutes' => 60,
                'amount' => 20000,
                'leave_deduction_days' => 2,
                'is_active' => true,
            ])
            ->assertRedirect();

        $rule->refresh();
        $this->assertSame(20000.0, (float) $rule->amount);
        $this->assertSame(2, $rule->leave_deduction_days);
        $this->assertSame('both', $rule->sanctionMode());
    }

    public function test_automatic_clock_in_and_midnight_potong_cuti_deduct_leave_balance_and_skip_intern(): void
    {
        Storage::fake('local');

        $office = OfficeLocation::factory()->create([
            'latitude' => -6.18648600,
            'longitude' => 106.82299500,
            'radius_meters' => 100,
        ]);
        $shift = Shift::factory()->create([
            'name' => 'Reguler',
            'start_time' => '08:00:00',
            'end_time' => '17:00:00',
            'late_tolerance_minutes' => 15,
            'is_overnight' => false,
        ]);

        // Pure Potong Cuti rule for late >= 30 minutes
        PenaltyRule::factory()
            ->lateTiered(30, null, 0.00)
            ->withLeaveDeduction(1, 0.00)
            ->create(['code' => 'late_cuti_rule', 'name' => 'Telat Berat Potong Cuti']);

        // Potong Cuti rule for missing clock-out
        PenaltyRule::factory()
            ->withLeaveDeduction(1, 25000.00)
            ->create(['code' => PenaltyRule::CODE_NO_CLOCK_OUT, 'name' => 'Tidak Absen Pulang + Potong Cuti']);

        $employee = User::factory()->create(['default_office_id' => $office->id]);
        $intern = User::factory()->intern()->create(['default_office_id' => $office->id]);

        LeaveBalance::factory()->create([
            'user_id' => $employee->id,
            'year' => 2026,
            'total_quota' => 12,
            'used_days' => 2,
            'remaining_days' => 10,
        ]);

        ShiftSchedule::factory()->create(['user_id' => $employee->id, 'shift_id' => $shift->id, 'work_date' => '2026-12-01']);
        ShiftSchedule::factory()->create(['user_id' => $intern->id, 'shift_id' => $shift->id, 'work_date' => '2026-12-01']);

        // 08:50 WIB -> 35 minutes late past 08:15 tolerance -> triggers Potong 1 hari cuti
        Carbon::setTestNow(Carbon::create(2026, 12, 1, 8, 50, 0, 'Asia/Jakarta'));

        $this->actingAs($employee)
            ->postJson(route('employee.attendance.clock-in'), [
                'latitude' => -6.18649000,
                'longitude' => 106.82299600,
                'accuracy' => 10.0,
                'photo' => $this->createRealWebpUpload('emp-late.webp'),
            ])
            ->assertCreated();

        $balance = LeaveBalance::query()->where('user_id', $employee->id)->where('year', 2026)->firstOrFail();
        $this->assertSame(3, $balance->used_days);
        $this->assertSame(9, $balance->remaining_days);

        $this->assertDatabaseHas('attendance_penalties', [
            'user_id' => $employee->id,
            'amount' => 0.00,
            'leave_deduction_days' => 1,
            'is_leave_deducted' => true,
        ]);

        // Intern clocking in late must NOT get a leave_balances row
        $this->actingAs($intern)
            ->postJson(route('employee.attendance.clock-in'), [
                'latitude' => -6.18649000,
                'longitude' => 106.82299600,
                'accuracy' => 10.0,
                'photo' => $this->createRealWebpUpload('intern-late.webp'),
            ])
            ->assertCreated();

        $this->assertDatabaseMissing('leave_balances', ['user_id' => $intern->id]);
        $this->assertDatabaseHas('attendance_penalties', [
            'user_id' => $intern->id,
            'leave_deduction_days' => 0,
            'is_leave_deducted' => false,
        ]);

        // Next day 00:05 WIB -> still within 18-hour overtime grace (08:50 + 18h = 02:50 WIB), so not marked yet.
        Carbon::setTestNow(Carbon::create(2026, 12, 2, 0, 5, 0, 'Asia/Jakarta'));
        $this->artisan('attendance:check-missing-clockout')->assertSuccessful();
        $balance->refresh();
        $this->assertSame(3, $balance->used_days);

        // Next day 03:05 WIB (past 18-hour overtime grace) -> marks missing clock-out and deducts 1 more day (idempotently).
        Carbon::setTestNow(Carbon::create(2026, 12, 2, 3, 5, 0, 'Asia/Jakarta'));
        $this->artisan('attendance:check-missing-clockout')->assertSuccessful();
        $this->artisan('attendance:check-missing-clockout')->assertSuccessful();

        $balance->refresh();
        $this->assertSame(4, $balance->used_days);
        $this->assertSame(8, $balance->remaining_days);

        // Employee sees Potong Cuti summary on /denda
        $this->actingAs($employee)
            ->get('/denda')
            ->assertOk()
            ->assertSee('Potong Cuti Aktif: 2 hari')
            ->assertSee('Potong 1 hari cuti');

        Carbon::setTestNow();
    }

    public function test_hrd_can_manually_apply_potong_cuti_and_waive_restores_leave_balance(): void
    {
        $office = OfficeLocation::factory()->create();
        $shift = Shift::factory()->create(['name' => 'Reguler']);
        $hrd = User::factory()->hrd()->create(['default_office_id' => $office->id]);
        $employee = User::factory()->create(['default_office_id' => $office->id]);

        $balance = LeaveBalance::factory()->create([
            'user_id' => $employee->id,
            'year' => 2026,
            'total_quota' => 12,
            'used_days' => 1,
            'remaining_days' => 11,
        ]);

        $rule = PenaltyRule::factory()->lateTiered(1, 30, 30000)->create();
        $attendance = Attendance::factory()->create([
            'user_id' => $employee->id,
            'office_id' => $office->id,
            'shift_id' => $shift->id,
            'work_date' => '2026-12-02',
            'status' => AttendanceStatus::Late,
            'late_minutes' => 20,
        ]);

        $penalty = AttendancePenalty::factory()->create([
            'attendance_id' => $attendance->id,
            'user_id' => $employee->id,
            'penalty_rule_id' => $rule->id,
            'penalty_type' => PenaltyRuleType::LateTiered,
            'penalty_date' => '2026-12-02',
            'late_minutes' => 20,
            'amount' => 30000.00,
            'leave_deduction_days' => 0,
            'is_leave_deducted' => false,
        ]);

        Carbon::setTestNow(Carbon::create(2026, 12, 2, 10, 0, 0, 'Asia/Jakarta'));

        // HRD manually converts monetary penalty to Potong Cuti 1 hari
        $this->actingAs($hrd)
            ->post(route('admin.penalties.deduct-leave', $penalty), [
                'leave_deduction_days' => 1,
                'clear_monetary_amount' => true,
                'notes' => 'Diganti potong cuti atas permintaan karyawan',
            ])
            ->assertRedirect();

        $penalty->refresh();
        $balance->refresh();

        $this->assertSame(0.0, (float) $penalty->amount);
        $this->assertSame(1, $penalty->leave_deduction_days);
        $this->assertTrue($penalty->is_leave_deducted);
        $this->assertSame(2, $balance->used_days);
        $this->assertSame(10, $balance->remaining_days);

        // Filter status=leave_deduction shows the penalty
        $this->actingAs($hrd)
            ->get(route('admin.penalties.index', ['month' => '2026-12', 'status' => 'leave_deduction']))
            ->assertOk()
            ->assertSee('Potong 1 hari cuti');

        // Rekap Laporan & Excel summary sheet include Potong Cuti (Hari)
        $report = app(AttendanceReportService::class)->generate(
            CarbonImmutable::parse('2026-12-01', 'Asia/Jakarta'),
            CarbonImmutable::parse('2026-12-31', 'Asia/Jakarta'),
        );
        $empRow = $report['summary_rows']->firstWhere('user_id', $employee->id);
        $this->assertNotNull($empRow);
        $this->assertSame(1, $empRow['leave_deduction_days']);
        $this->assertSame(1, $report['totals']['leave_deduction_days']);

        $summarySheet = new AttendancePayrollSummarySheet($report['summary_rows']);
        $this->assertContains('Potong Cuti (Hari)', $summarySheet->headings());

        // AdminBadgeService returns consistent 4-key payload even when warmed via Dashboard first
        Cache::forget(AdminBadgeService::CACHE_KEY);
        $this->actingAs($hrd)
            ->get(route('admin.dashboard'))
            ->assertOk();
        $cachedBadges = app(AdminBadgeService::class)->get();
        $this->assertArrayHasKey('active_penalties', $cachedBadges);
        $this->assertSame(1, $cachedBadges['active_penalties']);

        // HRD waives the penalty -> automatically refunds 1 day back to leave_balances
        $this->actingAs($hrd)
            ->post(route('admin.penalties.waive', $penalty), [
                'waived_reason' => 'Ternyata sedang ada dinas mendadak pagi hari.',
            ])
            ->assertRedirect();

        $penalty->refresh();
        $balance->refresh();

        $this->assertTrue($penalty->is_waived);
        $this->assertSame(1, $balance->used_days);
        $this->assertSame(11, $balance->remaining_days);

        Carbon::setTestNow();
    }
}
