<?php

namespace Tests\Feature;

use App\Enums\AttendanceStatus;
use App\Enums\OvertimeStatus;
use App\Enums\UserRole;
use App\Exports\AttendanceDailyDetailSheet;
use App\Exports\AttendanceFinancePenaltySheet;
use App\Exports\AttendanceOvertimeSummarySheet;
use App\Exports\AttendancePayrollSummarySheet;
use App\Exports\AttendanceReportExport;
use App\Models\Attendance;
use App\Models\AttendanceCheckout;
use App\Models\OfficeLocation;
use App\Models\OvertimeRequest;
use App\Models\Shift;
use App\Models\User;
use App\Services\AdminBadgeService;
use App\Services\AttendanceReportService;
use App\Services\NotificationBellService;
use App\Services\OvertimeService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class OvertimeModuleAndMenuReplacementTest extends TestCase
{
    use RefreshDatabase;

    private OfficeLocation $office;

    private Shift $regularShift;

    protected function setUp(): void
    {
        parent::setUp();

        $this->office = OfficeLocation::factory()->create(['name' => 'Kantor Pusat GayuhNet']);
        $this->regularShift = Shift::factory()->create([
            'name' => 'Reguler',
            'start_time' => '08:00:00',
            'end_time' => '17:00:00',
            'is_overnight' => false,
        ]);
    }

    public function test_any_active_role_can_submit_overtime_including_cross_midnight_and_admin_self_submit(): void
    {
        Storage::fake('local');

        $roles = [
            ['role' => UserRole::Admin, 'date' => '2026-12-10', 'start' => '17:00', 'end' => '19:30', 'expected' => 150, 'cross' => false],
            ['role' => UserRole::Hrd, 'date' => '2026-12-11', 'start' => '17:30', 'end' => '20:00', 'expected' => 150, 'cross' => false],
            ['role' => UserRole::AdminFinance, 'date' => '2026-12-12', 'start' => '18:00', 'end' => '21:15', 'expected' => 195, 'cross' => false],
            ['role' => UserRole::Employee, 'date' => '2026-12-13', 'start' => '22:00', 'end' => '01:30', 'expected' => 210, 'cross' => true],
            ['role' => UserRole::Intern, 'date' => '2026-12-14', 'start' => '17:00', 'end' => '18:45', 'expected' => 105, 'cross' => false],
        ];

        foreach ($roles as $index => $case) {
            $user = User::factory()->create([
                'name' => 'User '.$case['role']->value.' '.$index,
                'role' => $case['role'],
                'division' => 'NOC',
                'default_office_id' => $this->office->id,
                'is_active' => true,
            ]);

            $this->actingAs($user)
                ->get(route('employee.overtimes.index'))
                ->assertOk()
                ->assertSee('Pengajuan Lembur');

            $response = $this->actingAs($user)
                ->post(route('employee.overtimes.store'), [
                    'overtime_date' => $case['date'],
                    'start_time' => $case['start'],
                    'end_time' => $case['end'],
                    'reason' => 'Maintenance perangkat dan backup jaringan malam.',
                    'attachment' => UploadedFile::fake()->create('bukti-lembur.pdf', 120, 'application/pdf'),
                ]);

            $response->assertRedirect(route('employee.overtimes.index'));

            $record = OvertimeRequest::query()->where('user_id', $user->id)->first();
            $this->assertNotNull($record);
            $this->assertSame(OvertimeStatus::Pending, $record->status);
            $this->assertSame($case['expected'], $record->requested_minutes);
            $this->assertSame($case['cross'], $record->is_cross_day);
            $this->assertNotNull($record->attachment_path);
            Storage::disk('local')->assertExists($record->attachment_path);
        }

        // Admin & HRD can also submit their own overtime directly from the /admin/lembur page
        $hrd = User::factory()->hrd()->create([
            'division' => 'HRD',
            'default_office_id' => $this->office->id,
        ]);

        $this->actingAs($hrd)
            ->post(route('admin.overtimes.store-self'), [
                'overtime_date' => '2026-12-15',
                'start_time' => '17:00',
                'end_time' => '19:00',
                'reason' => 'Rekap berkas audit karyawan akhir tahun.',
            ])
            ->assertRedirect(route('admin.overtimes.index'));

        $this->assertDatabaseHas('overtime_requests', [
            'user_id' => $hrd->id,
            'overtime_date' => '2026-12-15',
            'requested_minutes' => 120,
            'status' => OvertimeStatus::Pending->value,
        ]);
    }

    public function test_duplicate_active_overtime_on_same_date_is_rejected(): void
    {
        $employee = User::factory()->create([
            'default_office_id' => $this->office->id,
        ]);

        $this->actingAs($employee)
            ->post(route('employee.overtimes.store'), [
                'overtime_date' => '2026-12-16',
                'start_time' => '17:00',
                'end_time' => '19:00',
                'reason' => 'Pengajuan pertama untuk monitoring jaringan.',
            ])
            ->assertRedirect(route('employee.overtimes.index'));

        $this->actingAs($employee)
            ->from(route('employee.overtimes.index'))
            ->post(route('employee.overtimes.store'), [
                'overtime_date' => '2026-12-16',
                'start_time' => '19:00',
                'end_time' => '21:00',
                'reason' => 'Pengajuan ganda di tanggal sama.',
            ])
            ->assertSessionHasErrors('overtime_date');

        $this->assertSame(1, OvertimeRequest::query()->where('user_id', $employee->id)->count());
    }

    public function test_auto_detect_overtime_candidates_from_actual_clock_out(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 16, 20, 0, 0, 'Asia/Jakarta'));

        $employee = User::factory()->create([
            'default_office_id' => $this->office->id,
        ]);

        // Shift ends at 17:00, employee clocks out at 19:15 -> 135 minutes extra (>= 30 min threshold)
        $attendance = Attendance::factory()->create([
            'user_id' => $employee->id,
            'shift_id' => $this->regularShift->id,
            'office_id' => $this->office->id,
            'work_date' => '2026-12-15',
            'clock_in_at' => Carbon::create(2026, 12, 15, 7, 55, 0, 'Asia/Jakarta'),
            'clock_out_at' => Carbon::create(2026, 12, 15, 19, 15, 0, 'Asia/Jakarta'),
            'status' => AttendanceStatus::Present,
        ]);

        AttendanceCheckout::query()->create([
            'attendance_id' => $attendance->id,
            'user_id' => $employee->id,
            'shift_id' => $this->regularShift->id,
            'office_id' => $this->office->id,
            'work_date' => '2026-12-15',
            'checked_out_at' => Carbon::create(2026, 12, 15, 19, 15, 0, 'Asia/Jakarta'),
        ]);

        // Short extra time (10 minutes past 17:00) should NOT be detected
        $shortAttendance = Attendance::factory()->create([
            'user_id' => $employee->id,
            'shift_id' => $this->regularShift->id,
            'office_id' => $this->office->id,
            'work_date' => '2026-12-14',
            'clock_in_at' => Carbon::create(2026, 12, 14, 7, 58, 0, 'Asia/Jakarta'),
            'clock_out_at' => Carbon::create(2026, 12, 14, 17, 10, 0, 'Asia/Jakarta'),
            'status' => AttendanceStatus::Present,
        ]);

        AttendanceCheckout::query()->create([
            'attendance_id' => $shortAttendance->id,
            'user_id' => $employee->id,
            'shift_id' => $this->regularShift->id,
            'office_id' => $this->office->id,
            'work_date' => '2026-12-14',
            'checked_out_at' => Carbon::create(2026, 12, 14, 17, 10, 0, 'Asia/Jakarta'),
        ]);

        $candidates = app(OvertimeService::class)->detectAutoCandidatesForUser($employee);

        $this->assertCount(1, $candidates);
        $this->assertSame('2026-12-15', $candidates->first()['overtime_date']);
        $this->assertSame('17:00', $candidates->first()['start_time']);
        $this->assertSame('19:15', $candidates->first()['end_time']);
        $this->assertSame(135, $candidates->first()['minutes']);

        // Employee page renders the detected candidate banner
        $this->actingAs($employee)
            ->get(route('employee.overtimes.index'))
            ->assertOk()
            ->assertSee('Kelebihan Jam Kerja Terdeteksi dari Absen Pulang')
            ->assertSee('Pakai Jam Ini');

        Carbon::setTestNow();
    }

    public function test_management_can_approve_with_adjusted_minutes_reject_record_direct_spl_and_delete(): void
    {
        $admin = User::factory()->admin()->create(['default_office_id' => $this->office->id]);
        $hrd = User::factory()->hrd()->create(['default_office_id' => $this->office->id]);
        $employee = User::factory()->create([
            'name' => 'Budi NOC',
            'division' => 'NOC',
            'default_office_id' => $this->office->id,
        ]);
        $finance = User::factory()->adminFinance()->create(['default_office_id' => $this->office->id]);

        $pendingApprove = OvertimeRequest::query()->create([
            'user_id' => $employee->id,
            'overtime_date' => '2026-12-10',
            'start_time' => '17:00:00',
            'end_time' => '20:00:00',
            'is_cross_day' => false,
            'requested_minutes' => 180,
            'reason' => 'Upgrade router core cabang utara.',
            'status' => OvertimeStatus::Pending,
        ]);

        // Non-management roles are strictly forbidden on /admin/lembur endpoints
        foreach ([$employee, $finance] as $nonManagement) {
            $this->actingAs($nonManagement)->get(route('admin.overtimes.index'))->assertForbidden();
            $this->actingAs($nonManagement)->post(route('admin.overtimes.approve', $pendingApprove))->assertForbidden();
            $this->actingAs($nonManagement)->post(route('admin.overtimes.reject', $pendingApprove))->assertForbidden();
            $this->actingAs($nonManagement)->post(route('admin.overtimes.store-direct'), [
                'user_id' => $employee->id,
                'overtime_date' => '2026-12-11',
                'start_time' => '17:00',
                'end_time' => '19:00',
                'reason' => 'Unauthorized SPL',
            ])->assertForbidden();
            $this->actingAs($nonManagement)->delete(route('admin.overtimes.destroy', $pendingApprove))->assertForbidden();
        }

        // HRD approves with adjusted minutes (150 min instead of 180 min)
        $this->actingAs($hrd)
            ->post(route('admin.overtimes.approve', $pendingApprove), [
                'approved_minutes' => 150,
                'review_notes' => 'Disetujui sesuai jam efektif kerja.',
            ])
            ->assertRedirect();

        $pendingApprove->refresh();
        $this->assertSame(OvertimeStatus::Approved, $pendingApprove->status);
        $this->assertSame(150, $pendingApprove->approved_minutes);
        $this->assertSame($hrd->id, $pendingApprove->approved_by);
        $this->assertSame('Disetujui sesuai jam efektif kerja.', $pendingApprove->review_notes);

        // Admin rejects another pending request
        $pendingReject = OvertimeRequest::query()->create([
            'user_id' => $employee->id,
            'overtime_date' => '2026-12-11',
            'start_time' => '17:00:00',
            'end_time' => '18:30:00',
            'is_cross_day' => false,
            'requested_minutes' => 90,
            'reason' => 'Menunggu paket kurir pribadi.',
            'status' => OvertimeStatus::Pending,
        ]);

        $this->actingAs($admin)
            ->post(route('admin.overtimes.reject', $pendingReject), [
                'review_notes' => 'Bukan penugasan operasional kantor.',
            ])
            ->assertRedirect();

        $pendingReject->refresh();
        $this->assertSame(OvertimeStatus::Rejected, $pendingReject->status);
        $this->assertSame(0, $pendingReject->approved_minutes);

        // Admin records direct approved overtime (SPL) for employee
        $this->actingAs($admin)
            ->post(route('admin.overtimes.store-direct'), [
                'user_id' => $employee->id,
                'overtime_date' => '2026-12-12',
                'start_time' => '18:00',
                'end_time' => '20:30',
                'reason' => 'SPL perbaikan link fiber darurat.',
            ])
            ->assertRedirect();

        $directRecord = OvertimeRequest::query()
            ->where('user_id', $employee->id)
            ->whereDate('overtime_date', '2026-12-12')
            ->first();

        $this->assertNotNull($directRecord);
        $this->assertSame(OvertimeStatus::Approved, $directRecord->status);
        $this->assertSame(150, $directRecord->approved_minutes);
        $this->assertSame($admin->id, $directRecord->approved_by);

        // Admin can delete a record
        $this->actingAs($admin)
            ->delete(route('admin.overtimes.destroy', $pendingReject))
            ->assertRedirect();

        $this->assertDatabaseMissing('overtime_requests', ['id' => $pendingReject->id]);
    }

    public function test_overtime_attachment_streaming_enforces_owner_or_management_access(): void
    {
        Storage::fake('local');

        $owner = User::factory()->create(['default_office_id' => $this->office->id]);
        $other = User::factory()->create(['default_office_id' => $this->office->id]);
        $hrd = User::factory()->hrd()->create(['default_office_id' => $this->office->id]);

        Storage::disk('local')->put('lembur/2026/12/bukti.pdf', '%PDF-1.4 sample');

        $overtime = OvertimeRequest::query()->create([
            'user_id' => $owner->id,
            'overtime_date' => '2026-12-16',
            'start_time' => '17:00:00',
            'end_time' => '19:00:00',
            'is_cross_day' => false,
            'requested_minutes' => 120,
            'reason' => 'Dokumentasi lembur.',
            'attachment_path' => 'lembur/2026/12/bukti.pdf',
            'status' => OvertimeStatus::Pending,
        ]);

        $this->actingAs($owner)->get(route('media.overtime', $overtime))->assertOk();
        $this->actingAs($hrd)->get(route('media.overtime', $overtime))->assertOk();
        $this->actingAs($other)->get(route('media.overtime', $overtime))->assertForbidden();
    }

    public function test_jadwal_shift_menu_is_replaced_with_lembur_while_master_shift_remains_in_navigation(): void
    {
        $admin = User::factory()->admin()->create(['default_office_id' => $this->office->id]);
        $hrd = User::factory()->hrd()->create(['default_office_id' => $this->office->id]);
        $employee = User::factory()->create(['default_office_id' => $this->office->id]);
        $finance = User::factory()->adminFinance()->create(['default_office_id' => $this->office->id]);

        foreach ([$admin, $hrd] as $manager) {
            $this->actingAs($manager)
                ->get(route('admin.overtimes.index'))
                ->assertOk()
                ->assertSee(route('admin.shifts.index'))
                ->assertSee('Master Shift')
                ->assertSee(route('admin.overtimes.index'))
                ->assertSee('Lembur')
                ->assertDontSee('Jadwal Shift');
        }

        foreach ([$employee, $finance] as $staff) {
            $this->actingAs($staff)
                ->get(route('employee.dashboard'))
                ->assertOk()
                ->assertSee(route('employee.overtimes.index'))
                ->assertSee('Lembur');
        }
    }

    public function test_badges_notification_bell_and_attendance_report_include_overtime_metrics(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 16, 15, 0, 0, 'Asia/Jakarta'));

        $admin = User::factory()->admin()->create(['default_office_id' => $this->office->id]);
        $employee = User::factory()->create([
            'name' => 'Andi Teknisi',
            'division' => 'NOC',
            'default_office_id' => $this->office->id,
        ]);

        OvertimeRequest::query()->create([
            'user_id' => $employee->id,
            'overtime_date' => '2026-12-10',
            'start_time' => '17:00:00',
            'end_time' => '19:30:00',
            'is_cross_day' => false,
            'requested_minutes' => 150,
            'approved_minutes' => 120,
            'reason' => 'Backup fiber malam.',
            'status' => OvertimeStatus::Approved,
            'approved_by' => $admin->id,
            'approved_at' => now(),
        ]);

        OvertimeRequest::query()->create([
            'user_id' => $employee->id,
            'overtime_date' => '2026-12-16',
            'start_time' => '17:00:00',
            'end_time' => '19:00:00',
            'is_cross_day' => false,
            'requested_minutes' => 120,
            'reason' => 'Pending approval.',
            'status' => OvertimeStatus::Pending,
        ]);

        // AdminBadgeService includes pending_overtimes
        app(AdminBadgeService::class)->forget();
        $badges = app(AdminBadgeService::class)->get();
        $this->assertSame(1, $badges['pending_overtimes']);

        // NotificationBellService surfaces pending overtime for Admin and recent approved overtime for Employee
        NotificationBellService::flushCache();
        $adminBell = app(NotificationBellService::class)->forUser($admin);
        $this->assertTrue(collect($adminBell['items'])->contains(fn (array $item): bool => str_starts_with($item['id'], 'overtime-pending-')));

        $employeeBell = app(NotificationBellService::class)->forUser($employee);
        $this->assertTrue(collect($employeeBell['items'])->contains(fn (array $item): bool => str_starts_with($item['id'], 'emp-overtime-')));

        // AttendanceReportService aggregates approved overtime per user and in totals
        $report = app(AttendanceReportService::class)->generate(
            CarbonImmutable::parse('2026-12-01'),
            CarbonImmutable::parse('2026-12-31'),
        );

        $row = collect($report['summary_rows'])->firstWhere('user_id', $employee->id);
        $this->assertNotNull($row);
        $this->assertSame(1, $row['overtime_count']);
        $this->assertSame(120, $row['total_overtime_minutes']);
        $this->assertSame('2j 0m', $row['formatted_overtime_hours']);
        $this->assertSame(120, $report['totals']['overtime_minutes']);

        Carbon::setTestNow();
    }

    public function test_total_overtime_appears_in_reports_excel_and_pdf_for_admin_hrd_and_admin_finance(): void
    {
        $admin = User::factory()->admin()->create(['default_office_id' => $this->office->id]);
        $hrd = User::factory()->hrd()->create(['default_office_id' => $this->office->id]);
        $finance = User::factory()->adminFinance()->create(['default_office_id' => $this->office->id]);
        $employee = User::factory()->create([
            'employee_code' => 'NOC-777',
            'name' => 'Raka Lembur',
            'division' => 'NOC',
            'default_office_id' => $this->office->id,
        ]);

        $attendance = Attendance::factory()->create([
            'user_id' => $employee->id,
            'office_id' => $this->office->id,
            'shift_id' => $this->regularShift->id,
            'work_date' => '2026-12-10',
            'clock_in_at' => Carbon::create(2026, 12, 10, 8, 0, 0, 'Asia/Jakarta'),
            'clock_out_at' => Carbon::create(2026, 12, 10, 19, 30, 0, 'Asia/Jakarta'),
            'status' => AttendanceStatus::Present,
        ]);

        OvertimeRequest::query()->create([
            'user_id' => $employee->id,
            'attendance_id' => $attendance->id,
            'overtime_date' => '2026-12-10',
            'start_time' => '17:00:00',
            'end_time' => '19:30:00',
            'is_cross_day' => false,
            'requested_minutes' => 150,
            'approved_minutes' => 150,
            'reason' => 'Migrasi switch core.',
            'status' => OvertimeStatus::Approved,
            'approved_by' => $admin->id,
            'approved_at' => now(),
        ]);

        $params = ['start_date' => '2026-12-01', 'end_date' => '2026-12-31'];

        // 1. Admin sees Total Lembur in Web, Excel, and PDF
        $this->actingAs($admin)
            ->get(route('admin.reports.index', $params))
            ->assertOk()
            ->assertSee('Total Lembur')
            ->assertSee('2j 30m');

        $this->actingAs($admin)->get(route('admin.reports.export.excel', $params))->assertOk();
        $this->actingAs($admin)->get(route('admin.reports.export.pdf', $params))->assertOk();

        // 2. HRD sees Total Lembur + Rekap Lembur tab without seeing Rekap Payroll
        $this->actingAs($hrd)
            ->get(route('admin.reports.index', $params))
            ->assertOk()
            ->assertSee('Total Lembur')
            ->assertSee('Rekap Lembur')
            ->assertSee('2j 30m')
            ->assertDontSee('Rekap Payroll');

        $this->actingAs($hrd)->get(route('admin.reports.export.excel', $params))->assertOk();
        $this->actingAs($hrd)->get(route('admin.reports.export.pdf', $params))->assertOk();

        // 3. Admin Finance sees Total Lembur alongside Telat & Denda without seeing Log Harian
        $this->actingAs($finance)
            ->get(route('admin.reports.index', $params))
            ->assertOk()
            ->assertSee('Total Lembur')
            ->assertSee('2j 30m')
            ->assertDontSee('Log Harian (');

        $this->actingAs($finance)->get(route('admin.reports.export.excel', $params))->assertOk();
        $this->actingAs($finance)->get(route('admin.reports.export.pdf', $params))->assertOk();

        // Verify Excel sheet structure & overtime values directly across all 3 roles
        $service = app(AttendanceReportService::class);
        $start = CarbonImmutable::parse('2026-12-01', 'Asia/Jakarta')->startOfDay();
        $end = CarbonImmutable::parse('2026-12-31', 'Asia/Jakarta')->endOfDay();
        $report = $service->generate($start, $end, null, null, includeDetails: true);
        $detailQuery = $service->detailQuery($start, $end, null, null);

        $payrollSheet = new AttendancePayrollSummarySheet($report['summary_rows']);
        $payrollRow = collect($payrollSheet->array())->first(fn (array $row): bool => $row[0] === 'NOC-777');
        $this->assertNotNull($payrollRow);
        $this->assertContains('Total Lembur', $payrollSheet->headings());
        $this->assertContains('2j 30m', $payrollRow);

        $financeSheet = new AttendanceFinancePenaltySheet($report['summary_rows']);
        $financeRow = collect($financeSheet->array())->first(fn (array $row): bool => $row[0] === 'NOC-777');
        $this->assertNotNull($financeRow);
        $this->assertContains('Total Lembur', $financeSheet->headings());
        $this->assertContains('2j 30m', $financeRow);

        $hrdExport = new AttendanceReportExport(
            collect(),
            $detailQuery,
            false,
            true,
            false,
            $report['overtime_summary_rows'],
            $report['overtime_by_user_date']
        );
        $hrdSheets = $hrdExport->sheets();
        $this->assertCount(2, $hrdSheets);
        $this->assertInstanceOf(AttendanceOvertimeSummarySheet::class, $hrdSheets[0]);
        $this->assertInstanceOf(AttendanceDailyDetailSheet::class, $hrdSheets[1]);
        $hrdOvertimeRow = collect($hrdSheets[0]->array())->first(fn (array $row): bool => $row[0] === 'NOC-777');
        $this->assertNotNull($hrdOvertimeRow);
        $this->assertContains('2j 30m', $hrdOvertimeRow);
        $this->assertContains('Lembur Disetujui', $hrdSheets[1]->headings());
        $this->assertSame('2j 30m', $hrdSheets[1]->map($detailQuery->firstOrFail())[21]);

        // Verify HRD PDF renders Rekap Total Lembur without Payroll section
        $hrdPdfHtml = view('admin.reports.pdf', [
            'report' => array_merge($report, ['summary_rows' => collect()]),
            'divisionFilter' => null,
            'selectedEmployee' => null,
            'onlyMissingClockOut' => false,
            'canViewPayroll' => false,
            'canViewLogs' => true,
            'brandLogoDataUri' => null,
            'printedAt' => now(),
            'printedBy' => $hrd,
        ])->render();

        $this->assertStringContainsString('Rekap Total Lembur per Karyawan', $hrdPdfHtml);
        $this->assertStringContainsString('2j 30m', $hrdPdfHtml);
        $this->assertStringNotContainsString('Rekapitulasi Payroll per Karyawan', $hrdPdfHtml);
    }
}
