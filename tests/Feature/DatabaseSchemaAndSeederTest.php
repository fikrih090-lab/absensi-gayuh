<?php

namespace Tests\Feature;

use App\Enums\AttendanceStatus;
use App\Enums\LeaveStatus;
use App\Enums\LeaveType;
use App\Enums\UserRole;
use App\Models\Attendance;
use App\Models\LeaveRequest;
use App\Models\OfficeLocation;
use App\Models\Shift;
use App\Models\ShiftSchedule;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DatabaseSchemaAndSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_application_timezone_defaults_to_asia_jakarta(): void
    {
        $this->assertSame('Asia/Jakarta', config('app.timezone'));
    }

    public function test_all_six_core_tables_and_columns_exist(): void
    {
        $this->assertTrue(Schema::hasColumns('office_locations', [
            'id',
            'name',
            'address',
            'latitude',
            'longitude',
            'radius_meters',
            'is_active',
            'created_at',
            'updated_at',
        ]));

        $this->assertTrue(Schema::hasColumns('shifts', [
            'id',
            'name',
            'start_time',
            'end_time',
            'late_tolerance_minutes',
            'is_overnight',
            'created_at',
            'updated_at',
        ]));

        $this->assertTrue(Schema::hasColumns('users', [
            'id',
            'employee_code',
            'name',
            'email',
            'password',
            'role',
            'division',
            'default_office_id',
            'is_flexible_location',
            'is_active',
            'created_at',
            'updated_at',
        ]));

        $this->assertTrue(Schema::hasColumns('shift_schedules', [
            'id',
            'user_id',
            'shift_id',
            'work_date',
            'created_at',
            'updated_at',
        ]));

        $this->assertTrue(Schema::hasColumns('attendances', [
            'id',
            'user_id',
            'office_id',
            'shift_id',
            'work_date',
            'clock_in_at',
            'clock_out_at',
            'lat_in',
            'lng_in',
            'accuracy_in',
            'distance_in_meters',
            'photo_in_path',
            'lat_out',
            'lng_out',
            'photo_out_path',
            'late_minutes',
            'status',
            'device_info',
            'ip_address',
            'is_flagged',
            'flag_reason',
            'created_at',
            'updated_at',
        ]));

        $this->assertTrue(Schema::hasColumns('leave_requests', [
            'id',
            'user_id',
            'type',
            'start_date',
            'end_date',
            'reason',
            'attachment_path',
            'status',
            'approved_by',
            'approved_at',
            'created_at',
            'updated_at',
        ]));
    }

    public function test_eloquent_relationships_and_casts_work_properly(): void
    {
        $office = OfficeLocation::factory()->create();
        $shift = Shift::factory()->overnight()->create();
        $hrd = User::factory()->hrd()->create(['default_office_id' => $office->id]);
        $employee = User::factory()->flexibleLocation()->create(['default_office_id' => $office->id]);

        $schedule = ShiftSchedule::factory()->create([
            'user_id' => $employee->id,
            'shift_id' => $shift->id,
            'work_date' => '2026-12-01',
        ]);

        $attendance = Attendance::factory()->fieldDuty()->flagged()->create([
            'user_id' => $employee->id,
            'office_id' => $office->id,
            'shift_id' => $shift->id,
            'work_date' => '2026-12-01',
        ]);

        $leave = LeaveRequest::factory()->approved($hrd)->create([
            'user_id' => $employee->id,
            'type' => LeaveType::Cuti,
            'start_date' => '2026-12-10',
            'end_date' => '2026-12-12',
        ]);

        $this->assertTrue($employee->defaultOffice->is($office));
        $this->assertTrue($office->users->contains($employee));
        $this->assertTrue($schedule->user->is($employee));
        $this->assertTrue($schedule->shift->is($shift));
        $this->assertTrue($attendance->user->is($employee));
        $this->assertTrue($attendance->office->is($office));
        $this->assertTrue($attendance->shift->is($shift));
        $this->assertSame(AttendanceStatus::FieldDuty, $attendance->status);
        $this->assertTrue($attendance->is_flagged);
        $this->assertTrue($leave->user->is($employee));
        $this->assertTrue($leave->approver->is($hrd));
        $this->assertTrue($hrd->approvedLeaveRequests->contains($leave));
        $this->assertSame(LeaveStatus::Approved, $leave->status);
        $this->assertSame(3, $leave->totalDays());
        $this->assertTrue($shift->is_overnight);
        $this->assertTrue($employee->is_flexible_location);
        $this->assertTrue($hrd->isManagement());
        $this->assertFalse($employee->isManagement());
    }

    public function test_unique_constraints_prevent_duplicate_shift_schedules_and_attendances(): void
    {
        $office = OfficeLocation::factory()->create();
        $shift = Shift::factory()->create();
        $employee = User::factory()->create(['default_office_id' => $office->id]);

        ShiftSchedule::factory()->create([
            'user_id' => $employee->id,
            'shift_id' => $shift->id,
            'work_date' => '2026-12-01',
        ]);

        try {
            ShiftSchedule::factory()->create([
                'user_id' => $employee->id,
                'shift_id' => $shift->id,
                'work_date' => '2026-12-01',
            ]);
            $this->fail('Expected QueryException for duplicate shift_schedules (user_id, work_date).');
        } catch (QueryException) {
            $this->assertDatabaseCount('shift_schedules', 1);
        }

        Attendance::factory()->create([
            'user_id' => $employee->id,
            'office_id' => $office->id,
            'shift_id' => $shift->id,
            'work_date' => '2026-12-01',
        ]);

        try {
            Attendance::factory()->create([
                'user_id' => $employee->id,
                'office_id' => $office->id,
                'shift_id' => $shift->id,
                'work_date' => '2026-12-01',
            ]);
            $this->fail('Expected QueryException for duplicate attendances (user_id, work_date).');
        } catch (QueryException) {
            $this->assertDatabaseCount('attendances', 1);
        }
    }

    public function test_open_within_hours_scope_supports_overnight_shift_lookup(): void
    {
        $office = OfficeLocation::factory()->create();
        $nightShift = Shift::factory()->overnight()->create();
        $employee = User::factory()->create(['default_office_id' => $office->id]);

        $recentOpen = Attendance::factory()->openSession()->create([
            'user_id' => $employee->id,
            'office_id' => $office->id,
            'shift_id' => $nightShift->id,
            'work_date' => now()->subDay()->toDateString(),
            'clock_in_at' => now()->subHours(8),
        ]);

        Attendance::factory()->openSession()->create([
            'user_id' => $employee->id,
            'office_id' => $office->id,
            'shift_id' => $nightShift->id,
            'work_date' => now()->subDays(2)->toDateString(),
            'clock_in_at' => now()->subHours(20),
        ]);

        $found = $employee->attendances()->openWithinHours(16)->first();

        $this->assertNotNull($found);
        $this->assertTrue($found->is($recentOpen));
    }

    public function test_database_seeder_populates_demo_accounts_and_is_idempotent(): void
    {
        Storage::fake('local');
        Storage::fake('public');

        $this->seed(DatabaseSeeder::class);
        $this->seed(DatabaseSeeder::class);

        $this->assertDatabaseCount('office_locations', 2);
        $this->assertDatabaseCount('shifts', 4);
        $this->assertDatabaseCount('users', 7);

        $admin = User::query()->where('email', 'admin@absensi.test')->first();
        $hrd = User::query()->where('email', 'hrd@absensi.test')->first();
        $regular = User::query()->where('email', 'andi@absensi.test')->first();
        $nightWorker = User::query()->where('email', 'rizky@absensi.test')->first();
        $fieldWorker = User::query()->where('email', 'hendra@absensi.test')->first();
        $intern = User::query()->where('email', 'magang@absensi.test')->first();

        $this->assertSame(UserRole::Admin, $admin?->role);
        $this->assertSame(UserRole::Hrd, $hrd?->role);
        $this->assertSame(UserRole::Employee, $regular?->role);
        $this->assertSame(UserRole::Intern, $intern?->role);
        $this->assertFalse($regular?->is_flexible_location ?? true);
        $this->assertTrue($fieldWorker?->is_flexible_location ?? false);
        $this->assertNotNull($intern?->shiftSchedules()->forDate(now())->first());
        $this->assertSame(0, $intern?->leaveBalances()->count());

        $todayNightSchedule = $nightWorker?->shiftSchedules()->forDate(now())->with('shift')->first();
        $this->assertNotNull($todayNightSchedule);
        $this->assertTrue($todayNightSchedule->shift->is_overnight);

        $this->assertGreaterThanOrEqual(2, Attendance::query()->flagged()->count());
        $this->assertDatabaseCount('leave_requests', 3);
    }
}
