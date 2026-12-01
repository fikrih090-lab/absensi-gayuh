<?php

namespace Tests\Feature;

use App\Enums\AttendanceStatus;
use App\Enums\LeaveStatus;
use App\Enums\LeaveType;
use App\Enums\PenaltyRuleType;
use App\Exports\AttendancePayrollSummarySheet;
use App\Models\Attendance;
use App\Models\AttendancePenalty;
use App\Models\LeaveBalance;
use App\Models\LeaveRequest;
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

class LeaveBalanceAndPenaltySystemTest extends TestCase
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

    public function test_employee_leave_page_shows_quota_and_rejects_cuti_exceeding_remaining_days(): void
    {
        $office = OfficeLocation::factory()->create();
        $employee = User::factory()->create(['default_office_id' => $office->id]);

        LeaveBalance::factory()->create([
            'user_id' => $employee->id,
            'year' => 2026,
            'total_quota' => 12,
            'used_days' => 10,
            'remaining_days' => 2,
        ]);

        Carbon::setTestNow(Carbon::create(2026, 12, 1, 9, 0, 0, 'Asia/Jakarta'));

        $this->actingAs($employee)
            ->get('/cuti')
            ->assertOk()
            ->assertSee('Kuota Cuti Tahunan 2026')
            ->assertSee('Cuti &amp; Izin', false)
            ->assertSee('Riwayat Denda');

        // 4 days cuti exceeds remaining 2 days -> rejected
        $this->actingAs($employee)
            ->post('/cuti', [
                'type' => LeaveType::Cuti->value,
                'start_date' => '2026-12-10',
                'end_date' => '2026-12-13',
                'reason' => 'Rencana liburan keluarga akhir tahun.',
            ])
            ->assertSessionHasErrors('end_date');

        $this->assertDatabaseCount('leave_requests', 0);

        // Sakit does not require cuti quota -> allowed
        $this->actingAs($employee)
            ->post('/cuti', [
                'type' => LeaveType::Sakit->value,
                'start_date' => '2026-12-10',
                'end_date' => '2026-12-13',
                'reason' => 'Rawat inap 4 hari.',
            ])
            ->assertRedirect(route('employee.leaves.index'));

        $this->assertDatabaseHas('leave_requests', [
            'user_id' => $employee->id,
            'type' => LeaveType::Sakit->value,
            'total_days' => 4,
        ]);

        Carbon::setTestNow();
    }

    public function test_hrd_can_generate_edit_leave_quotas_and_approve_cuti_deducting_balance(): void
    {
        $office = OfficeLocation::factory()->create();
        Shift::factory()->create(['name' => 'Reguler']);
        $hrd = User::factory()->hrd()->create(['default_office_id' => $office->id]);
        $employee = User::factory()->create(['default_office_id' => $office->id]);

        Carbon::setTestNow(Carbon::create(2026, 12, 1, 9, 0, 0, 'Asia/Jakarta'));

        $this->actingAs($hrd)
            ->get('/admin/cuti')
            ->assertOk()
            ->assertSee('Manajemen Cuti')
            ->assertSee('Denda &amp; Pelanggaran', false);

        // Generate quotas idempotently
        $this->actingAs($hrd)
            ->post(route('admin.leaves.balances.generate'), [
                'year' => 2026,
                'default_quota' => 12,
            ])
            ->assertRedirect();

        $this->actingAs($hrd)
            ->post(route('admin.leaves.balances.generate'), [
                'year' => 2026,
                'default_quota' => 12,
            ])
            ->assertRedirect();

        $this->assertDatabaseCount('leave_balances', 1);
        $balance = LeaveBalance::query()->firstOrFail();

        // Update employee quota to 15 days
        $this->actingAs($hrd)
            ->put(route('admin.leaves.balances.update', $balance), [
                'total_quota' => 15,
            ])
            ->assertRedirect();

        $balance->refresh();
        $this->assertSame(15, $balance->total_quota);
        $this->assertSame(15, $balance->remaining_days);

        // Employee submits 3-day cuti and HRD approves
        $leave = LeaveRequest::factory()->create([
            'user_id' => $employee->id,
            'type' => LeaveType::Cuti,
            'start_date' => '2026-12-15',
            'end_date' => '2026-12-17',
            'total_days' => 3,
            'status' => LeaveStatus::Pending,
        ]);

        $this->actingAs($hrd)
            ->post(route('admin.leaves.approve', $leave))
            ->assertRedirect(route('admin.leaves.index'));

        $balance->refresh();
        $this->assertSame(3, $balance->used_days);
        $this->assertSame(12, $balance->remaining_days);
        $this->assertDatabaseCount('attendances', 3);

        Carbon::setTestNow();
    }

    public function test_clock_in_records_late_tiered_and_late_per_minute_penalties_automatically(): void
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
        ]);

        $tier1 = PenaltyRule::factory()->lateTiered(1, 15, 15000)->create();
        $tier2 = PenaltyRule::factory()->lateTiered(16, 30, 30000)->create();
        $perMin = PenaltyRule::factory()->latePerMinute(2000, 25000)->inactive()->create();

        $emp1 = User::factory()->create(['default_office_id' => $office->id]);
        $emp2 = User::factory()->create(['default_office_id' => $office->id]);

        ShiftSchedule::factory()->create(['user_id' => $emp1->id, 'shift_id' => $shift->id, 'work_date' => '2026-12-01']);
        ShiftSchedule::factory()->create(['user_id' => $emp2->id, 'shift_id' => $shift->id, 'work_date' => '2026-12-01']);

        // 08:35 WIB -> 20 minutes past 08:15 tolerance -> matches tier2 (Rp 30.000)
        Carbon::setTestNow(Carbon::create(2026, 12, 1, 8, 35, 0, 'Asia/Jakarta'));

        $this->actingAs($emp1)
            ->postJson(route('employee.attendance.clock-in'), [
                'latitude' => -6.18649000,
                'longitude' => 106.82299600,
                'accuracy' => 12.0,
                'photo' => $this->createRealWebpUpload('late1.webp'),
            ])
            ->assertCreated();

        $this->assertDatabaseHas('attendance_penalties', [
            'user_id' => $emp1->id,
            'penalty_rule_id' => $tier2->id,
            'penalty_type' => PenaltyRuleType::LateTiered->value,
            'late_minutes' => 20,
            'amount' => 30000.00,
            'is_waived' => false,
        ]);

        // Switch to late_per_minute active (20 * 2000 = 40000, capped at max_amount 25000)
        $tier1->update(['is_active' => false]);
        $tier2->update(['is_active' => false]);
        $perMin->update(['is_active' => true]);

        $this->actingAs($emp2)
            ->postJson(route('employee.attendance.clock-in'), [
                'latitude' => -6.18649000,
                'longitude' => 106.82299600,
                'accuracy' => 12.0,
                'photo' => $this->createRealWebpUpload('late2.webp'),
            ])
            ->assertCreated();

        $this->assertDatabaseHas('attendance_penalties', [
            'user_id' => $emp2->id,
            'penalty_rule_id' => $perMin->id,
            'penalty_type' => PenaltyRuleType::LatePerMinute->value,
            'late_minutes' => 20,
            'amount' => 25000.00,
            'is_waived' => false,
        ]);

        Carbon::setTestNow();
    }

    public function test_employee_penalty_page_hrd_crud_waive_and_report_exports_work(): void
    {
        $office = OfficeLocation::factory()->create();
        $shift = Shift::factory()->create(['name' => 'Reguler']);
        $hrd = User::factory()->hrd()->create(['default_office_id' => $office->id]);
        $employee = User::factory()->create([
            'employee_code' => 'EMP-555',
            'name' => 'Raka Pratama',
            'division' => 'Engineering',
            'default_office_id' => $office->id,
        ]);

        $noClockOutRule = PenaltyRule::factory()->create([
            'code' => PenaltyRule::CODE_NO_CLOCK_OUT,
            'rule_type' => PenaltyRuleType::NoClockOut,
            'amount' => 50000,
        ]);

        $attendance = Attendance::factory()->missingClockOut()->create([
            'user_id' => $employee->id,
            'office_id' => $office->id,
            'shift_id' => $shift->id,
            'work_date' => '2026-12-01',
            'clock_in_at' => Carbon::create(2026, 12, 1, 8, 5, 0, 'Asia/Jakarta'),
            'status' => AttendanceStatus::Present,
        ]);

        $penalty = AttendancePenalty::factory()->create([
            'attendance_id' => $attendance->id,
            'user_id' => $employee->id,
            'penalty_rule_id' => $noClockOutRule->id,
            'penalty_type' => PenaltyRuleType::NoClockOut,
            'penalty_date' => '2026-12-01',
            'amount' => 50000,
        ]);

        Carbon::setTestNow(Carbon::create(2026, 12, 2, 10, 0, 0, 'Asia/Jakarta'));

        // Employee views /denda
        $this->actingAs($employee)
            ->get('/denda')
            ->assertOk()
            ->assertSee('Total Denda Bulan Ini')
            ->assertSee('Rp 50.000')
            ->assertSee('Tidak Absen Pulang');

        // HRD views /admin/denda and manages penalty rules CRUD
        $this->actingAs($hrd)
            ->get('/admin/denda')
            ->assertOk()
            ->assertSee('Raka Pratama')
            ->assertSee('Tidak Absen Pulang')
            ->assertSee('Rp 50.000');

        $this->actingAs($hrd)
            ->post(route('admin.penalties.rules.store'), [
                'code' => 'late_custom_1',
                'rule_type' => PenaltyRuleType::LateTiered->value,
                'name' => 'Telat Custom 1-20 Menit',
                'min_late_minutes' => 1,
                'max_late_minutes' => 20,
                'amount' => 20000,
                'is_active' => true,
            ])
            ->assertRedirect();

        $createdRule = PenaltyRule::query()->where('code', 'late_custom_1')->firstOrFail();

        $this->actingAs($hrd)
            ->patch(route('admin.penalties.rules.toggle', $createdRule))
            ->assertRedirect();
        $this->assertFalse($createdRule->fresh()->is_active);

        $this->actingAs($hrd)
            ->delete(route('admin.penalties.rules.destroy', $createdRule))
            ->assertRedirect();
        $this->assertDatabaseMissing('penalty_rules', ['id' => $createdRule->id]);

        // Report service and Excel summary include Rp 50.000 before waive
        $reportService = app(AttendanceReportService::class);
        $report = $reportService->generate(
            CarbonImmutable::parse('2026-12-01', 'Asia/Jakarta'),
            CarbonImmutable::parse('2026-12-31', 'Asia/Jakarta'),
        );
        $this->assertSame(50000.0, $report['totals']['penalty_amount']);

        $summarySheet = new AttendancePayrollSummarySheet($report['summary_rows']);
        $this->assertContains('Total Denda (Rp)', $summarySheet->headings());
        $this->assertContains(50000, $summarySheet->array()[0]);

        $this->actingAs($hrd)
            ->get(route('admin.reports.index', ['start_date' => '2026-12-01', 'end_date' => '2026-12-31']))
            ->assertOk()
            ->assertSee('Total Denda (Rp)')
            ->assertSee('Rp 50.000');

        // HRD waives penalty with reason
        $this->actingAs($hrd)
            ->post(route('admin.penalties.waive', $penalty), [
                'waived_reason' => 'Karyawan sudah lapor kendala jaringan ke HRD.',
            ])
            ->assertRedirect();

        $penalty->refresh();
        $this->assertTrue($penalty->is_waived);
        $this->assertSame($hrd->id, $penalty->waived_by);
        $this->assertSame('Karyawan sudah lapor kendala jaringan ke HRD.', $penalty->waived_reason);

        // After waiving, active total on /denda drops to Rp 0
        $this->actingAs($employee)
            ->get('/denda')
            ->assertOk()
            ->assertSee('Rp 0')
            ->assertSee('Dibebaskan');

        Carbon::setTestNow();
    }
}
