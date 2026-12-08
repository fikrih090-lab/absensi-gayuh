<?php

namespace Tests\Feature;

use App\Enums\AttendanceStatus;
use App\Enums\PenaltyRuleType;
use App\Http\Requests\Admin\ClearReportAttendancesRequest;
use App\Models\Attendance;
use App\Models\AttendanceCheckout;
use App\Models\AttendancePenalty;
use App\Models\LeaveBalance;
use App\Models\OfficeLocation;
use App\Models\PenaltyRule;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class ReportCrudClearAllAndRoleAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_create_update_delete_and_clear_all_report_records_with_separate_checkout(): void
    {
        $office = OfficeLocation::factory()->create(['name' => 'Kantor Pusat GayuhNet']);
        $pagiShift = Shift::factory()->create([
            'name' => 'Reguler',
            'start_time' => '08:00:00',
            'end_time' => '17:00:00',
            'is_overnight' => false,
        ]);
        $malamShift = Shift::factory()->overnight()->create([
            'name' => 'Malam',
            'start_time' => '22:00:00',
            'end_time' => '06:00:00',
            'is_overnight' => true,
        ]);

        $admin = User::factory()->admin()->create(['default_office_id' => $office->id]);
        $employee = User::factory()->create([
            'name' => 'Bagus Rekap Manual',
            'division' => 'Teknisi',
            'default_office_id' => $office->id,
        ]);

        // Admin sees CRUD & Clear All buttons on Rekap Laporan
        $this->actingAs($admin)
            ->get(route('admin.reports.index', ['start_date' => '2026-12-01', 'end_date' => '2026-12-31']))
            ->assertOk()
            ->assertSee('+ Tambah Data Rekap')
            ->assertSee('Clear All Data')
            ->assertSee(ClearReportAttendancesRequest::CONFIRMATION_KEYWORD);

        // 1. CREATE manual attendance with check-out stored strictly in attendance_checkouts (never late)
        $this->actingAs($admin)
            ->post(route('admin.reports.records.store'), [
                'user_id' => $employee->id,
                'work_date' => '2026-12-05',
                'shift_id' => $pagiShift->id,
                'office_id' => $office->id,
                'clock_in_time' => '08:05',
                'clock_out_time' => '17:30',
                'status' => AttendanceStatus::Present->value,
                'notes' => 'Input susulan kendala jaringan',
            ])
            ->assertRedirect();

        $attendance = Attendance::query()
            ->with('checkout')
            ->where('user_id', $employee->id)
            ->forDate('2026-12-05')
            ->firstOrFail();

        $this->assertSame('Input susulan kendala jaringan', $attendance->notes);
        $this->assertSame('08:05', $attendance->clock_in_at?->setTimezone('Asia/Jakarta')->format('H:i'));
        $this->assertNotNull($attendance->checkout);
        $this->assertSame('17:30', $attendance->checkout->checked_out_at->setTimezone('Asia/Jakarta')->format('H:i'));
        $this->assertFalse($attendance->checkout->is_late);
        $this->assertSame(0, $attendance->checkout->late_minutes);

        $rawRow = DB::table('attendances')->where('id', $attendance->id)->first();
        $this->assertNull($rawRow->clock_out_at);

        // 2. UPDATE record to Night Shift with cross-midnight checkout (06:15 next day) & verify checkout stays non-late
        $this->actingAs($admin)
            ->put(route('admin.reports.records.update', $attendance), [
                'shift_id' => $malamShift->id,
                'office_id' => $office->id,
                'clock_in_time' => '22:00',
                'clock_out_time' => '06:15',
                'status' => AttendanceStatus::Present->value,
                'late_minutes' => 0,
                'notes' => 'Koreksi pindah ke Shift Malam',
            ])
            ->assertRedirect();

        $attendance->refresh()->load('checkout');
        $this->assertSame($malamShift->id, $attendance->shift_id);
        $this->assertSame('Koreksi pindah ke Shift Malam', $attendance->notes);
        $this->assertSame('2026-12-06 06:15:00', $attendance->checkout?->checked_out_at->setTimezone('Asia/Jakarta')->format('Y-m-d H:i:s'));
        $this->assertFalse($attendance->checkout->is_late);
        $this->assertSame(0, $attendance->checkout->late_minutes);

        // Attach a leave-deducted penalty to verify single delete cleans up related rows and restores leave quota
        $rule = PenaltyRule::factory()->lateTiered(1, 30, 0)->create(['leave_deduction_days' => 1]);
        $balance = LeaveBalance::factory()->create([
            'user_id' => $employee->id,
            'year' => 2026,
            'total_quota' => 12,
            'used_days' => 3,
            'remaining_days' => 9,
        ]);
        AttendancePenalty::query()->create([
            'user_id' => $employee->id,
            'attendance_id' => $attendance->id,
            'penalty_rule_id' => $rule->id,
            'penalty_type' => PenaltyRuleType::LateTiered,
            'penalty_date' => '2026-12-05',
            'late_minutes' => 15,
            'amount' => 0,
            'leave_deduction_days' => 1,
            'is_leave_deducted' => true,
            'is_waived' => false,
            'notes' => 'Denda uji coba',
        ]);

        // 3. DELETE single record -> removes attendance, checkout, penalty, and restores leave balance
        $this->actingAs($admin)
            ->delete(route('admin.reports.records.destroy', $attendance))
            ->assertRedirect();

        $this->assertDatabaseMissing('attendances', ['id' => $attendance->id]);
        $this->assertDatabaseMissing('attendance_checkouts', ['attendance_id' => $attendance->id]);
        $this->assertDatabaseMissing('attendance_penalties', ['attendance_id' => $attendance->id]);

        $balance->refresh();
        $this->assertSame(2, $balance->used_days);
        $this->assertSame(10, $balance->remaining_days);
    }

    public function test_hrd_can_manage_and_clear_all_reports_only_after_layered_verification(): void
    {
        Log::spy();

        $office = OfficeLocation::factory()->create();
        $shift = Shift::factory()->create(['name' => 'Reguler', 'start_time' => '08:00:00', 'end_time' => '17:00:00']);
        $hrd = User::factory()->hrd()->create(['default_office_id' => $office->id]);
        $emp1 = User::factory()->create(['division' => 'NOC', 'default_office_id' => $office->id]);
        $emp2 = User::factory()->create(['division' => 'Finance', 'default_office_id' => $office->id]);

        // HRD creates 2 records (one in Dec, one in Nov)
        $this->actingAs($hrd)->post(route('admin.reports.records.store'), [
            'user_id' => $emp1->id,
            'work_date' => '2026-12-02',
            'shift_id' => $shift->id,
            'clock_in_time' => '08:00',
            'clock_out_time' => '17:00',
            'status' => AttendanceStatus::Present->value,
        ])->assertRedirect();

        $this->actingAs($hrd)->post(route('admin.reports.records.store'), [
            'user_id' => $emp2->id,
            'work_date' => '2026-11-15',
            'shift_id' => $shift->id,
            'clock_in_time' => '08:00',
            'clock_out_time' => '17:00',
            'status' => AttendanceStatus::Present->value,
        ])->assertRedirect();

        $this->assertSame(2, Attendance::query()->count());
        $this->assertSame(2, AttendanceCheckout::query()->count());

        // Clear All MUST be rejected if checkbox is unchecked or keyword mismatches
        $this->actingAs($hrd)
            ->delete(route('admin.reports.clear-all'), [
                'scope' => 'all',
                'confirm_keyword' => 'SALAH',
            ])
            ->assertSessionHasErrors(['confirm_irreversible', 'confirm_keyword']);

        $this->assertSame(2, Attendance::query()->count());
        $this->assertSame(2, AttendanceCheckout::query()->count());

        // Filtered clear deletes ONLY Dec record, keeping Nov record intact
        $this->actingAs($hrd)
            ->delete(route('admin.reports.clear-all'), [
                'scope' => 'filtered',
                'confirm_irreversible' => '1',
                'confirm_keyword' => ClearReportAttendancesRequest::CONFIRMATION_KEYWORD,
                'start_date' => '2026-12-01',
                'end_date' => '2026-12-31',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame(1, Attendance::query()->count());
        $this->assertSame(1, AttendanceCheckout::query()->count());
        $this->assertDatabaseHas('attendances', ['user_id' => $emp2->id, 'work_date' => '2026-11-15']);

        // Full Clear All wipes remaining records atomically and logs audit entry
        $this->actingAs($hrd)
            ->delete(route('admin.reports.clear-all'), [
                'scope' => 'all',
                'confirm_irreversible' => '1',
                'confirm_keyword' => ClearReportAttendancesRequest::CONFIRMATION_KEYWORD,
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame(0, Attendance::query()->count());
        $this->assertSame(0, AttendanceCheckout::query()->count());
        $this->assertSame(0, AttendancePenalty::query()->count());

        Log::shouldHaveReceived('warning')
            ->withArgs(fn (string $message, array $context): bool => $message === 'attendance_report.cleared'
                && $context['actor_id'] === $hrd->id
                && $context['scope'] === 'all'
                && $context['deleted_attendances'] === 1)
            ->once();
    }

    public function test_non_admin_and_non_hrd_roles_receive_403_for_all_report_crud_and_clear_all_endpoints(): void
    {
        $office = OfficeLocation::factory()->create();
        $shift = Shift::factory()->create(['name' => 'Reguler']);
        $targetEmp = User::factory()->create(['default_office_id' => $office->id]);

        $attendance = Attendance::factory()->create([
            'user_id' => $targetEmp->id,
            'office_id' => $office->id,
            'shift_id' => $shift->id,
            'work_date' => '2026-12-03',
            'clock_in_at' => Carbon::create(2026, 12, 3, 8, 0, 0, 'Asia/Jakarta'),
        ]);

        $staff = User::factory()->create(['division' => 'Finance', 'default_office_id' => $office->id]);
        $nocStaff = User::factory()->create(['division' => 'NOC', 'default_office_id' => $office->id]);
        $intern = User::factory()->intern()->create(['division' => 'Helpdesk', 'default_office_id' => $office->id]);

        foreach ([$staff, $nocStaff, $intern] as $unauthorizedUser) {
            $this->actingAs($unauthorizedUser)
                ->get(route('admin.reports.index'))
                ->assertForbidden();

            $this->actingAs($unauthorizedUser)
                ->post(route('admin.reports.records.store'), [
                    'user_id' => $targetEmp->id,
                    'work_date' => '2026-12-04',
                    'shift_id' => $shift->id,
                    'clock_in_time' => '08:00',
                    'status' => AttendanceStatus::Present->value,
                ])
                ->assertForbidden();

            $this->actingAs($unauthorizedUser)
                ->put(route('admin.reports.records.update', $attendance), [
                    'shift_id' => $shift->id,
                    'clock_in_time' => '08:10',
                    'clock_out_time' => '17:00',
                    'status' => AttendanceStatus::Present->value,
                ])
                ->assertForbidden();

            $this->actingAs($unauthorizedUser)
                ->delete(route('admin.reports.records.destroy', $attendance))
                ->assertForbidden();

            $this->actingAs($unauthorizedUser)
                ->delete(route('admin.reports.clear-all'), [
                    'scope' => 'all',
                    'confirm_irreversible' => '1',
                    'confirm_keyword' => ClearReportAttendancesRequest::CONFIRMATION_KEYWORD,
                ])
                ->assertForbidden();
        }

        // Data remains completely untouched
        $this->assertDatabaseHas('attendances', ['id' => $attendance->id]);
    }
}
