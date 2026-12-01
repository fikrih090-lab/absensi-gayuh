<?php

namespace Tests\Feature;

use App\Enums\AttendanceStatus;
use App\Enums\LeaveStatus;
use App\Enums\LeaveType;
use App\Models\Attendance;
use App\Models\LeaveRequest;
use App\Models\OfficeLocation;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class LeaveApprovalAndMasterDataTest extends TestCase
{
    use RefreshDatabase;

    public function test_employee_can_submit_leave_request_with_private_attachment_and_prevents_overlap(): void
    {
        Storage::fake('local');

        $office = OfficeLocation::factory()->create();
        $employee = User::factory()->create(['default_office_id' => $office->id]);
        $otherEmployee = User::factory()->create(['default_office_id' => $office->id]);
        $hrd = User::factory()->hrd()->create(['default_office_id' => $office->id]);

        $attachment = UploadedFile::fake()->create('surat-dokter.pdf', 250, 'application/pdf');

        $this->actingAs($employee)
            ->post(route('employee.leaves.store'), [
                'type' => LeaveType::Sakit->value,
                'start_date' => '2026-12-10',
                'end_date' => '2026-12-11',
                'reason' => 'Demam tinggi, perlu istirahat sesuai surat dokter.',
                'attachment' => $attachment,
            ])
            ->assertRedirect(route('employee.leaves.index'));

        $leave = LeaveRequest::query()->firstOrFail();
        $this->assertSame(LeaveStatus::Pending, $leave->status);
        $this->assertNotNull($leave->attachment_path);
        Storage::disk('local')->assertExists($leave->attachment_path);

        // Attachment served only to owner or HRD/Admin.
        $mediaUrl = route('media.leave', ['leaveRequest' => $leave->id]);
        $this->actingAs($employee)->get($mediaUrl)->assertOk();
        $this->actingAs($hrd)->get($mediaUrl)->assertOk();
        $this->actingAs($otherEmployee)->get($mediaUrl)->assertForbidden();

        // Overlapping date range must be rejected.
        $this->actingAs($employee)
            ->post(route('employee.leaves.store'), [
                'type' => LeaveType::Izin->value,
                'start_date' => '2026-12-11',
                'end_date' => '2026-12-12',
                'reason' => 'Pengajuan tumpang tindih harus ditolak.',
            ])
            ->assertSessionHasErrors('start_date');

        $this->assertDatabaseCount('leave_requests', 1);
    }

    public function test_hrd_approval_synchronizes_attendance_records_across_leave_date_range(): void
    {
        $office = OfficeLocation::factory()->create();
        Shift::factory()->create(['name' => 'Reguler']);
        $hrd = User::factory()->hrd()->create(['default_office_id' => $office->id]);
        $employee = User::factory()->create(['default_office_id' => $office->id]);

        $leave = LeaveRequest::factory()->create([
            'user_id' => $employee->id,
            'type' => LeaveType::Cuti,
            'start_date' => '2026-12-14',
            'end_date' => '2026-12-16',
            'status' => LeaveStatus::Pending,
        ]);

        $this->actingAs($hrd)
            ->post(route('admin.leaves.approve', $leave))
            ->assertRedirect(route('admin.leaves.index'));

        $leave->refresh();
        $this->assertSame(LeaveStatus::Approved, $leave->status);
        $this->assertSame($hrd->id, $leave->approved_by);
        $this->assertNotNull($leave->approved_at);

        $synced = Attendance::query()
            ->where('user_id', $employee->id)
            ->orderBy('work_date')
            ->get();

        $this->assertCount(3, $synced);
        $this->assertSame(['2026-12-14', '2026-12-15', '2026-12-16'], $synced->map->work_date->map->toDateString()->all());
        $this->assertTrue($synced->every(fn (Attendance $att): bool => $att->status === AttendanceStatus::Absent));
    }

    public function test_hrd_can_reject_leave_request_without_creating_attendance_records(): void
    {
        $office = OfficeLocation::factory()->create();
        $hrd = User::factory()->hrd()->create(['default_office_id' => $office->id]);
        $employee = User::factory()->create(['default_office_id' => $office->id]);

        $leave = LeaveRequest::factory()->create([
            'user_id' => $employee->id,
            'start_date' => '2026-12-20',
            'end_date' => '2026-12-21',
            'status' => LeaveStatus::Pending,
        ]);

        $this->actingAs($hrd)
            ->post(route('admin.leaves.reject', $leave))
            ->assertRedirect(route('admin.leaves.index'));

        $leave->refresh();
        $this->assertSame(LeaveStatus::Rejected, $leave->status);
        $this->assertSame($hrd->id, $leave->approved_by);
        $this->assertDatabaseCount('attendances', 0);
    }

    public function test_hrd_cannot_escalate_privileges_or_modify_admin_accounts(): void
    {
        $office = OfficeLocation::factory()->create();
        $admin = User::factory()->admin()->create(['default_office_id' => $office->id]);
        $hrd = User::factory()->hrd()->create(['default_office_id' => $office->id]);
        $employee = User::factory()->create(['default_office_id' => $office->id]);

        // HRD cannot create an admin account.
        $this->actingAs($hrd)
            ->post(route('admin.employees.store'), [
                'employee_code' => 'ADM-999',
                'name' => 'Rogue Admin',
                'email' => 'rogue@absensi.test',
                'password' => 'password123',
                'role' => 'admin',
                'division' => 'IT',
                'default_office_id' => $office->id,
            ])
            ->assertForbidden();

        // HRD cannot promote an employee to admin.
        $this->actingAs($hrd)
            ->put(route('admin.employees.update', $employee), [
                'employee_code' => $employee->employee_code,
                'name' => $employee->name,
                'email' => $employee->email,
                'role' => 'admin',
                'division' => $employee->division,
                'default_office_id' => $office->id,
                'is_active' => true,
            ])
            ->assertForbidden();

        // HRD cannot edit or delete an existing admin account.
        $this->actingAs($hrd)
            ->put(route('admin.employees.update', $admin), [
                'employee_code' => $admin->employee_code,
                'name' => 'Tampered Admin',
                'email' => $admin->email,
                'role' => 'employee',
                'division' => $admin->division,
                'default_office_id' => $office->id,
                'is_active' => false,
            ])
            ->assertForbidden();

        $this->actingAs($hrd)
            ->delete(route('admin.employees.destroy', $admin))
            ->assertForbidden();

        $this->actingAs($hrd)
            ->patch(route('admin.employees.toggle-flexible', $admin))
            ->assertForbidden();

        $this->assertTrue($admin->fresh()->isAdmin());
    }

    public function test_admin_can_manage_master_data_and_single_quotes_in_names_are_safely_escaped(): void
    {
        $office = OfficeLocation::factory()->create();
        $admin = User::factory()->admin()->create(['default_office_id' => $office->id]);

        $this->actingAs($admin)
            ->post(route('admin.employees.store'), [
                'employee_code' => 'EMP-099',
                'name' => "Rina O'Connor",
                'email' => 'rina@absensi.test',
                'password' => 'password123',
                'role' => 'employee',
                'division' => 'Marketing',
                'default_office_id' => $office->id,
                'is_flexible_location' => false,
                'is_active' => true,
            ])
            ->assertRedirect(route('admin.employees.index'));

        $rina = User::query()->where('employee_code', 'EMP-099')->firstOrFail();

        $indexResponse = $this->actingAs($admin)->get(route('admin.employees.index'));
        $indexResponse->assertOk();
        $indexResponse->assertDontSee("onsubmit=\"return confirm('", false);
        $indexResponse->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $indexResponse->assertHeader('X-Content-Type-Options', 'nosniff');

        $this->actingAs($admin)
            ->patch(route('admin.employees.toggle-flexible', $rina))
            ->assertRedirect(route('admin.employees.index'));

        $this->assertTrue($rina->fresh()->is_flexible_location);

        $this->actingAs($admin)
            ->post(route('admin.offices.store'), [
                'name' => 'Cabang Surabaya',
                'address' => 'Jl. Basuki Rahmat No. 1, Surabaya',
                'latitude' => -7.26575700,
                'longitude' => 112.74194400,
                'radius_meters' => 120,
                'is_active' => true,
            ])
            ->assertRedirect(route('admin.offices.index'));

        $this->assertDatabaseHas('office_locations', ['name' => 'Cabang Surabaya', 'radius_meters' => 120]);

        $this->actingAs($admin)
            ->post(route('admin.shifts.store'), [
                'name' => 'Shift Malam Khusus',
                'start_time' => '23:00',
                'end_time' => '07:00',
                'late_tolerance_minutes' => 10,
                'is_overnight' => true,
            ])
            ->assertRedirect(route('admin.shifts.index'));

        $shift = Shift::query()->where('name', 'Shift Malam Khusus')->firstOrFail();
        $this->assertTrue($shift->is_overnight);

        $this->actingAs($admin)
            ->post(route('admin.schedules.store'), [
                'user_id' => $rina->id,
                'shift_id' => $shift->id,
                'start_date' => '2026-12-01',
                'end_date' => '2026-12-03',
            ])
            ->assertRedirect();

        $this->assertDatabaseCount('shift_schedules', 3);
    }

    public function test_admin_dashboard_filters_by_division_search_and_flagged_status(): void
    {
        $office = OfficeLocation::factory()->create();
        $shift = Shift::factory()->create();
        $hrd = User::factory()->hrd()->create(['default_office_id' => $office->id]);
        $empEng = User::factory()->create(['name' => 'Bambang Eng', 'division' => 'Engineering', 'default_office_id' => $office->id]);
        $empFin = User::factory()->create(['name' => 'Citra Fin', 'division' => 'Finance', 'default_office_id' => $office->id]);

        Attendance::factory()->flagged()->create([
            'user_id' => $empEng->id,
            'office_id' => $office->id,
            'shift_id' => $shift->id,
            'work_date' => '2026-12-01',
        ]);

        Attendance::factory()->create([
            'user_id' => $empFin->id,
            'office_id' => $office->id,
            'shift_id' => $shift->id,
            'work_date' => '2026-12-01',
            'is_flagged' => false,
        ]);

        $response = $this->actingAs($hrd)->get(route('admin.dashboard', [
            'date' => '2026-12-01',
            'division' => 'Engineering',
            'status' => 'flagged',
        ]));

        $response->assertOk();
        $response->assertSee('Bambang Eng');
        $response->assertDontSee('Citra Fin');
    }
}
