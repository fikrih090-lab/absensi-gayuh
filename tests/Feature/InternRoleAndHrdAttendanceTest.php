<?php

namespace Tests\Feature;

use App\Enums\AttendanceStatus;
use App\Enums\LeaveStatus;
use App\Enums\LeaveType;
use App\Enums\PenaltyRuleType;
use App\Enums\UserRole;
use App\Models\Attendance;
use App\Models\LeaveBalance;
use App\Models\LeaveRequest;
use App\Models\OfficeLocation;
use App\Models\PenaltyRule;
use App\Models\Shift;
use App\Models\ShiftSchedule;
use App\Models\User;
use App\Services\AttendanceReportService;
use App\Services\LeaveRequestService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class InternRoleAndHrdAttendanceTest extends TestCase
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

    public function test_intern_has_employee_portal_access_and_can_clock_in_and_clock_out(): void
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
        $intern = User::factory()->intern()->create([
            'employee_code' => 'PKL-101',
            'name' => 'Nadia Magang',
            'email' => 'nadia.pkl@absensi.test',
            'default_office_id' => $office->id,
        ]);

        ShiftSchedule::factory()->create([
            'user_id' => $intern->id,
            'shift_id' => $shift->id,
            'work_date' => '2026-12-02',
        ]);

        Carbon::setTestNow(Carbon::create(2026, 12, 2, 8, 5, 0, 'Asia/Jakarta'));

        $this->post('/login', [
            'email' => 'nadia.pkl@absensi.test',
            'password' => 'password',
        ])->assertRedirect(route('employee.dashboard'));

        $this->actingAs($intern)
            ->get(route('employee.dashboard'))
            ->assertOk()
            ->assertSee('Portal Magang/PKL')
            ->assertSee('Karyawan Magang/PKL')
            ->assertSee('Izin &amp; Sakit', false)
            ->assertDontSee('Cuti &amp; Izin', false);

        $this->actingAs($intern)
            ->get(route('employee.attendance.index'))
            ->assertOk()
            ->assertSee('Kamera Selfie Langsung')
            ->assertDontSee('type="file"', false);

        $clockInResponse = $this->actingAs($intern)
            ->postJson(route('employee.attendance.clock-in'), [
                'latitude' => -6.18649000,
                'longitude' => 106.82299600,
                'accuracy' => 12.0,
                'photo' => $this->createRealWebpUpload('intern-in.webp'),
            ])
            ->assertCreated();

        $attendanceId = $clockInResponse->json('data.id');
        $attendance = Attendance::query()->findOrFail($attendanceId);
        Storage::disk('local')->assertExists($attendance->photo_in_path);

        // Clock-out after shift end (17:00) works for intern
        Carbon::setTestNow(Carbon::create(2026, 12, 2, 17, 5, 0, 'Asia/Jakarta'));

        $this->actingAs($intern)
            ->postJson(route('employee.attendance.clock-out'), [
                'latitude' => -6.18649000,
                'longitude' => 106.82299600,
                'accuracy' => 10.0,
                'photo' => $this->createRealWebpUpload('intern-out.webp'),
            ])
            ->assertOk();

        $attendance->refresh();
        $this->assertNotNull($attendance->clock_out_at);
        Storage::disk('local')->assertExists($attendance->photo_out_path);

        $this->actingAs($intern)->get(route('employee.attendance.history'))->assertOk();
        $this->actingAs($intern)->get(route('employee.penalties.index'))->assertOk();

        // Intern cannot access admin or HRD-only routes
        $this->actingAs($intern)->get(route('admin.dashboard'))->assertForbidden();
        $this->actingAs($intern)->get(route('admin.employees.index'))->assertForbidden();
        $this->actingAs($intern)->get(route('admin.attendance.self'))->assertForbidden();

        Carbon::setTestNow();
    }

    public function test_intern_can_request_sakit_and_izin_but_cannot_request_cuti_or_receive_leave_quota(): void
    {
        $office = OfficeLocation::factory()->create();
        Shift::factory()->create(['name' => 'Reguler']);

        $hrd = User::factory()->hrd()->create(['default_office_id' => $office->id]);
        $employee = User::factory()->create(['default_office_id' => $office->id]);
        $intern = User::factory()->intern()->create(['default_office_id' => $office->id]);

        Carbon::setTestNow(Carbon::create(2026, 12, 2, 9, 0, 0, 'Asia/Jakarta'));

        // /cuti renders Izin & Sakit mode without annual leave quota card or cuti option
        $this->actingAs($intern)
            ->get(route('employee.leaves.index'))
            ->assertOk()
            ->assertSee('Pengajuan Izin &amp; Sakit', false)
            ->assertSee('Ajukan Sakit atau Izin')
            ->assertDontSee('Kuota Cuti Tahunan')
            ->assertDontSee('value="cuti"', false);

        // HTTP submission of type=cuti is rejected with validation error
        $this->actingAs($intern)
            ->post(route('employee.leaves.store'), [
                'type' => LeaveType::Cuti->value,
                'start_date' => '2026-12-10',
                'end_date' => '2026-12-11',
                'reason' => 'Mencoba mengajukan cuti tahunan.',
            ])
            ->assertSessionHasErrors('type');

        $this->assertDatabaseCount('leave_requests', 0);
        $this->assertDatabaseCount('leave_balances', 0);

        // Direct service invocation also blocks cuti for intern
        try {
            app(LeaveRequestService::class)->submit($intern, [
                'type' => LeaveType::Cuti->value,
                'start_date' => '2026-12-10',
                'end_date' => '2026-12-10',
                'reason' => 'Direct service guard check.',
            ]);
            $this->fail('Expected ValidationException when intern submits cuti via service.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('type', $e->errors());
        }

        // Intern CAN submit Sakit and Izin
        $this->actingAs($intern)
            ->post(route('employee.leaves.store'), [
                'type' => LeaveType::Sakit->value,
                'start_date' => '2026-12-10',
                'end_date' => '2026-12-11',
                'reason' => 'Demam dan perlu istirahat dua hari.',
            ])
            ->assertRedirect(route('employee.leaves.index'));

        $this->actingAs($intern)
            ->post(route('employee.leaves.store'), [
                'type' => LeaveType::Izin->value,
                'start_date' => '2026-12-14',
                'end_date' => '2026-12-14',
                'reason' => 'Bimbingan laporan PKL di kampus.',
            ])
            ->assertRedirect(route('employee.leaves.index'));

        $this->assertDatabaseCount('leave_requests', 2);

        // HRD approves intern's Izin -> attendance synced, no leave_balances created for intern
        $izinRequest = LeaveRequest::query()
            ->where('user_id', $intern->id)
            ->where('type', LeaveType::Izin)
            ->firstOrFail();

        $this->actingAs($hrd)
            ->post(route('admin.leaves.approve', $izinRequest))
            ->assertRedirect(route('admin.leaves.index'));

        $this->assertSame(LeaveStatus::Approved, $izinRequest->fresh()->status);
        $this->assertDatabaseHas('attendances', [
            'user_id' => $intern->id,
            'work_date' => '2026-12-14',
            'status' => AttendanceStatus::Absent->value,
        ]);
        $this->assertDatabaseMissing('leave_balances', ['user_id' => $intern->id]);

        // Bulk leave quota generation ONLY creates balances for regular Employee (skips Intern & HRD)
        $this->actingAs($hrd)
            ->post(route('admin.leaves.balances.generate'), [
                'year' => 2026,
                'default_quota' => 12,
            ])
            ->assertRedirect();

        $this->assertDatabaseCount('leave_balances', 1);
        $this->assertTrue(LeaveBalance::query()->where('user_id', $employee->id)->exists());
        $this->assertFalse(LeaveBalance::query()->where('user_id', $intern->id)->exists());
        $this->assertFalse(LeaveBalance::query()->where('user_id', $hrd->id)->exists());

        Carbon::setTestNow();
    }

    public function test_hrd_can_perform_live_selfie_attendance_and_view_personal_history_while_admin_cannot(): void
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
        $lateRule = PenaltyRule::factory()->lateTiered(1, 30, 25000)->create();

        $admin = User::factory()->admin()->create(['default_office_id' => $office->id]);
        $hrd = User::factory()->hrd()->create([
            'employee_code' => 'HRD-010',
            'name' => 'Siti HRD',
            'division' => 'Human Resources',
            'default_office_id' => $office->id,
        ]);

        ShiftSchedule::factory()->create([
            'user_id' => $hrd->id,
            'shift_id' => $shift->id,
            'work_date' => '2026-12-02',
        ]);

        Carbon::setTestNow(Carbon::create(2026, 12, 2, 8, 35, 0, 'Asia/Jakarta'));

        // HRD sees Absensi Saya in dashboard navigation and can open /admin/absensi-saya
        $this->actingAs($hrd)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Absensi Saya');

        $this->actingAs($hrd)
            ->get(route('admin.attendance.self'))
            ->assertOk()
            ->assertSee('Absensi Saya (Live Selfie)')
            ->assertSee('Kamera Selfie Langsung')
            ->assertSee('admin/absensi-saya/riwayat', false)
            ->assertSee('clock-in', false)
            ->assertSee('clock-out', false)
            ->assertDontSee('karyawan/absensi/clock-in', false)
            ->assertDontSee('type="file"', false);

        // HRD Clock-In (20 minutes late -> late penalty automatically logged)
        $clockInResponse = $this->actingAs($hrd)
            ->postJson(route('admin.attendance.clock-in'), [
                'latitude' => -6.18649000,
                'longitude' => 106.82299600,
                'accuracy' => 15.0,
                'photo' => $this->createRealWebpUpload('hrd-in.webp'),
            ])
            ->assertCreated();

        $attendance = Attendance::query()->findOrFail($clockInResponse->json('data.id'));
        $this->assertSame($hrd->id, $attendance->user_id);
        $this->assertSame(AttendanceStatus::Late, $attendance->status);
        $this->assertSame(20, $attendance->late_minutes);
        Storage::disk('local')->assertExists($attendance->photo_in_path);

        $this->assertDatabaseHas('attendance_penalties', [
            'user_id' => $hrd->id,
            'attendance_id' => $attendance->id,
            'penalty_rule_id' => $lateRule->id,
            'penalty_type' => PenaltyRuleType::LateTiered->value,
            'amount' => 25000.00,
        ]);

        // HRD Clock-Out at/after shift end (17:00)
        Carbon::setTestNow(Carbon::create(2026, 12, 2, 17, 5, 0, 'Asia/Jakarta'));

        $this->actingAs($hrd)
            ->postJson(route('admin.attendance.clock-out'), [
                'latitude' => -6.18649000,
                'longitude' => 106.82299600,
                'accuracy' => 10.0,
                'photo' => $this->createRealWebpUpload('hrd-out.webp'),
            ])
            ->assertOk();

        $attendance->refresh();
        $this->assertNotNull($attendance->clock_out_at);
        Storage::disk('local')->assertExists($attendance->photo_out_path);

        // HRD can stream private selfie photos & inspect personal history
        $this->actingAs($hrd)
            ->get(route('media.attendance', ['attendance' => $attendance, 'type' => 'in']))
            ->assertOk();
        $this->actingAs($hrd)
            ->get(route('media.attendance', ['attendance' => $attendance, 'type' => 'out']))
            ->assertOk();

        $this->actingAs($hrd)
            ->get(route('admin.attendance.history', ['month' => '2026-12']))
            ->assertOk()
            ->assertSee('Riwayat Absensi Saya')
            ->assertSee('08:35')
            ->assertSee('17:05');

        // HRD appears in AttendanceReportService summary
        $report = app(AttendanceReportService::class)->generate(
            CarbonImmutable::parse('2026-12-01', 'Asia/Jakarta'),
            CarbonImmutable::parse('2026-12-31', 'Asia/Jakarta'),
        );
        $hrdRow = $report['summary_rows']->firstWhere('user_id', $hrd->id);
        $this->assertNotNull($hrdRow);
        $this->assertSame(1, $hrdRow['total_attended']);
        $this->assertSame(25000.0, $hrdRow['total_penalty_amount']);

        // Admin does NOT get HRD self-attendance route or menu item
        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertDontSee('Absensi Saya');

        $this->actingAs($admin)->get(route('admin.attendance.self'))->assertForbidden();
        $this->actingAs($admin)->get(route('admin.attendance.history'))->assertForbidden();
        $this->actingAs($admin)
            ->postJson(route('admin.attendance.clock-in'), [
                'latitude' => -6.18649000,
                'longitude' => 106.82299600,
                'accuracy' => 10.0,
                'photo' => $this->createRealWebpUpload('admin-blocked.webp'),
            ])
            ->assertForbidden();

        Carbon::setTestNow();
    }

    public function test_hrd_can_create_and_update_intern_users_but_remains_blocked_from_admin_role(): void
    {
        $office = OfficeLocation::factory()->create();
        $hrd = User::factory()->hrd()->create(['default_office_id' => $office->id]);
        $employee = User::factory()->create(['default_office_id' => $office->id]);

        $this->actingAs($hrd)
            ->post(route('admin.employees.store'), [
                'employee_code' => 'PKL-202',
                'name' => 'Rafi Anak Magang',
                'email' => 'rafi.pkl@absensi.test',
                'password' => 'secret123',
                'role' => UserRole::Intern->value,
                'division' => 'Magang & PKL',
                'default_office_id' => $office->id,
                'is_active' => true,
            ])
            ->assertRedirect(route('admin.employees.index'));

        $this->assertDatabaseHas('users', [
            'employee_code' => 'PKL-202',
            'email' => 'rafi.pkl@absensi.test',
            'role' => UserRole::Intern->value,
        ]);

        // HRD can update regular employee to Intern role
        $this->actingAs($hrd)
            ->put(route('admin.employees.update', $employee), [
                'employee_code' => $employee->employee_code,
                'name' => $employee->name,
                'email' => $employee->email,
                'role' => UserRole::Intern->value,
                'division' => 'Magang & PKL',
                'default_office_id' => $office->id,
                'is_active' => true,
            ])
            ->assertRedirect(route('admin.employees.index'));

        $this->assertSame(UserRole::Intern, $employee->fresh()->role);

        // HRD still cannot create Admin user
        $this->actingAs($hrd)
            ->post(route('admin.employees.store'), [
                'employee_code' => 'ADM-999',
                'name' => 'Unauthorized Admin',
                'email' => 'hack.admin@absensi.test',
                'password' => 'secret123',
                'role' => UserRole::Admin->value,
                'division' => 'IT',
                'default_office_id' => $office->id,
                'is_active' => true,
            ])
            ->assertForbidden();
    }
}
