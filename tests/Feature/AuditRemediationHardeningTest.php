<?php

namespace Tests\Feature;

use App\Enums\AttendanceStatus;
use App\Enums\LeaveStatus;
use App\Enums\LeaveType;
use App\Enums\UserRole;
use App\Http\Middleware\SecurityHeaders;
use App\Models\Attendance;
use App\Models\AttendanceCheckout;
use App\Models\LeaveRequest;
use App\Models\OfficeLocation;
use App\Models\Shift;
use App\Models\ShiftSchedule;
use App\Models\User;
use App\Services\AdminBadgeService;
use App\Services\AttendanceReportManagementService;
use App\Services\AttendanceService;
use App\Services\NotificationBellService;
use App\Services\ShiftResolutionService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AuditRemediationHardeningTest extends TestCase
{
    use RefreshDatabase;

    private OfficeLocation $office;

    private Shift $nightShift;

    protected function setUp(): void
    {
        parent::setUp();

        $this->office = OfficeLocation::query()->create([
            'name' => 'Kantor Pusat GayuhNet',
            'address' => 'Jl. Raya Bekasi',
            'latitude' => -6.2000000,
            'longitude' => 106.8166667,
            'radius_meters' => 150,
            'is_active' => true,
        ]);

        $this->nightShift = Shift::query()->create([
            'name' => 'Malam',
            'start_time' => '00:00:00',
            'end_time' => '08:00:00',
            'late_tolerance_minutes' => 5,
            'is_overnight' => true,
        ]);
    }

    public function test_notification_bell_caches_queries_and_invalidates_immediately_on_mutation(): void
    {
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
            'division' => 'Admin',
            'default_office_id' => $this->office->id,
        ]);

        $employee = User::factory()->create([
            'role' => UserRole::Employee,
            'division' => 'NOC',
            'default_office_id' => $this->office->id,
        ]);

        $bellService = app(NotificationBellService::class);
        $bellService->forget();

        DB::enableQueryLog();
        DB::flushQueryLog();
        $first = $bellService->forUser($admin);
        $firstQueries = count(DB::getQueryLog());

        // Second call within TTL must be served from memo/cache with zero DB queries.
        DB::flushQueryLog();
        $second = $bellService->forUser($admin);
        $secondQueries = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertSame(0, $first['total']);
        $this->assertSame($first, $second);
        $this->assertGreaterThan(0, $firstQueries);
        $this->assertSame(0, $secondQueries);

        // Creating a pending leave + invalidating badges must immediately refresh bell items.
        LeaveRequest::query()->create([
            'user_id' => $employee->id,
            'type' => LeaveType::Izin,
            'start_date' => now()->toDateString(),
            'end_date' => now()->toDateString(),
            'total_days' => 1,
            'reason' => 'Keperluan keluarga',
            'status' => LeaveStatus::Pending,
        ]);

        app(AdminBadgeService::class)->forget();

        $freshBell = app(NotificationBellService::class);
        $afterMutation = $freshBell->forUser($admin);

        $this->assertSame(1, $afterMutation['total']);
        $this->assertStringContainsString($employee->name, $afterMutation['items'][0]['title']);
    }

    public function test_security_headers_include_csp_report_only_and_conditional_hsts(): void
    {
        $middleware = new SecurityHeaders;

        $httpRequest = Request::create('http://absensi.test/login', 'GET');
        $httpResponse = $middleware->handle($httpRequest, fn () => new Response('OK'));

        $this->assertSame('SAMEORIGIN', $httpResponse->headers->get('X-Frame-Options'));
        $this->assertSame('nosniff', $httpResponse->headers->get('X-Content-Type-Options'));
        $this->assertNull($httpResponse->headers->get('Strict-Transport-Security'));

        $csp = (string) $httpResponse->headers->get('Content-Security-Policy-Report-Only');
        $this->assertStringContainsString("default-src 'self'", $csp);
        $this->assertStringContainsString('https://www.openstreetmap.org', $csp);
        $this->assertStringContainsString("object-src 'none'", $csp);
    }

    public function test_schedule_page_renders_accessible_delete_confirmation_modal(): void
    {
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
            'division' => 'Admin',
            'default_office_id' => $this->office->id,
        ]);

        $employee = User::factory()->create([
            'role' => UserRole::Employee,
            'division' => 'NOC',
            'default_office_id' => $this->office->id,
        ]);

        ShiftSchedule::query()->create([
            'user_id' => $employee->id,
            'shift_id' => $this->nightShift->id,
            'work_date' => now()->toDateString(),
        ]);

        $response = $this->actingAs($admin)->get(route('admin.schedules.index'));

        $response->assertOk();
        $response->assertSee('schedule-delete-modal-title', false);
        $response->assertSee('Hapus Jadwal Shift?', false);
        $response->assertSee('Ya, Hapus Jadwal', false);
        $response->assertSee('role="dialog"', false);
        $response->assertSee('aria-modal="true"', false);
    }

    public function test_chunked_clear_records_removes_attendances_and_related_checkouts_cleanly(): void
    {
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
            'division' => 'Admin',
            'default_office_id' => $this->office->id,
        ]);

        $employee = User::factory()->create([
            'role' => UserRole::Employee,
            'division' => 'NOC',
            'default_office_id' => $this->office->id,
        ]);

        for ($day = 1; $day <= 4; $day++) {
            $workDate = sprintf('2026-12-%02d', $day);
            $att = Attendance::query()->create([
                'user_id' => $employee->id,
                'office_id' => $this->office->id,
                'shift_id' => $this->nightShift->id,
                'work_date' => $workDate,
                'clock_in_at' => "{$workDate} 00:00:00",
                'clock_in_count' => 1,
                'late_minutes' => 0,
                'status' => AttendanceStatus::Present,
            ]);

            AttendanceCheckout::query()->create([
                'user_id' => $employee->id,
                'attendance_id' => $att->id,
                'shift_id' => $this->nightShift->id,
                'office_id' => $this->office->id,
                'work_date' => $workDate,
                'checked_out_at' => "{$workDate} 08:05:00",
                'is_late' => false,
                'late_minutes' => 0,
            ]);
        }

        $counts = app(AttendanceReportManagementService::class)->clearRecords($admin, 'all');

        $this->assertSame(4, $counts['attendances']);
        $this->assertSame(4, $counts['checkouts']);
        $this->assertDatabaseCount('attendances', 0);
        $this->assertDatabaseCount('attendance_checkouts', 0);
    }

    public function test_shift_resolution_service_delegation_and_performance_indexes_and_assets(): void
    {
        $noc = User::factory()->create([
            'role' => UserRole::Employee,
            'division' => 'NOC',
            'default_office_id' => $this->office->id,
        ]);

        $eveningMoment = CarbonImmutable::parse('2026-12-09 23:55:00', 'Asia/Jakarta');

        $fromAttendanceService = app(AttendanceService::class)
            ->resolveShiftContextForClockIn($noc, $eveningMoment, $this->nightShift->id);
        $fromShiftService = app(ShiftResolutionService::class)
            ->resolveShiftContextForClockIn($noc, $eveningMoment, $this->nightShift->id);

        $this->assertSame('2026-12-10', $fromAttendanceService['work_date']);
        $this->assertSame($fromShiftService['work_date'], $fromAttendanceService['work_date']);
        $this->assertSame(
            0,
            app(AttendanceService::class)->calculateLateMinutes($this->nightShift, '2026-12-10', $eveningMoment)
        );

        $userIndexNames = array_map(fn (array $idx): string => $idx['name'], Schema::getIndexes('users'));
        $attIndexNames = array_map(fn (array $idx): string => $idx['name'], Schema::getIndexes('attendances'));

        $this->assertContains('users_active_role_division_idx', $userIndexNames);
        $this->assertContains('attendances_missing_out_work_date_idx', $attIndexNames);

        $this->assertFileDoesNotExist(public_path('images/logo-gayuh-rhino.png'));
        $this->assertFileExists(public_path('images/logo-gayuh-rhino.webp'));
        $this->assertFileExists(public_path('images/logo-gayuh.png'));
    }
}
