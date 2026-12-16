<?php

namespace Tests\Feature;

use App\Enums\AttendanceStatus;
use App\Enums\LeaveType;
use App\Enums\UserRole;
use App\Exports\AttendanceDailyDetailSheet;
use App\Exports\AttendanceFinancePenaltySheet;
use App\Exports\AttendancePayrollSummarySheet;
use App\Exports\AttendanceReportExport;
use App\Http\Requests\Admin\ClearReportAttendancesRequest;
use App\Models\Attendance;
use App\Models\LeaveBalance;
use App\Models\OfficeLocation;
use App\Models\Shift;
use App\Models\User;
use App\Services\AttendanceReportService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class AdminFinanceRoleAndPayrollAccessTest extends TestCase
{
    use RefreshDatabase;

    private OfficeLocation $office;

    private Shift $shift;

    protected function setUp(): void
    {
        parent::setUp();

        $this->office = OfficeLocation::factory()->create(['name' => 'Kantor Pusat GayuhNet']);
        $this->shift = Shift::factory()->create([
            'name' => 'Reguler',
            'start_time' => '08:00:00',
            'end_time' => '17:00:00',
            'is_overnight' => false,
        ]);
    }

    public function test_admin_finance_has_employee_portal_access_and_cannot_access_admin_management_pages(): void
    {
        $finance = User::factory()->adminFinance()->create([
            'name' => 'Rina Finance',
            'default_office_id' => $this->office->id,
        ]);

        LeaveBalance::factory()->create([
            'user_id' => $finance->id,
            'year' => 2026,
            'total_quota' => 12,
            'used_days' => 0,
            'remaining_days' => 12,
        ]);

        $this->assertTrue($finance->isAdminFinance());
        $this->assertTrue($finance->isStaffPortal());
        $this->assertFalse($finance->isManagement());
        $this->assertTrue($finance->canPerformAttendance());
        $this->assertTrue($finance->canRequestAnnualLeave());
        $this->assertTrue($finance->canViewPayrollSummary());
        $this->assertFalse($finance->canViewAttendanceLogs());
        $this->assertFalse($finance->canManageAttendanceReports());

        // Home redirects to employee portal, not admin dashboard
        $this->actingAs($finance)
            ->get(route('home'))
            ->assertRedirect(route('employee.dashboard'));

        // Full employee portal pages work and display Payroll quick access
        $this->actingAs($finance)
            ->get(route('employee.dashboard'))
            ->assertOk()
            ->assertSee('Admin Finance')
            ->assertSee('Rekap Payroll')
            ->assertSee('Buka Rekap Payroll');

        $this->actingAs($finance)->get(route('employee.attendance.index'))->assertOk();
        $this->actingAs($finance)->get(route('employee.attendance.history'))->assertOk();
        $this->actingAs($finance)->get(route('employee.leaves.index'))->assertOk();
        $this->actingAs($finance)->get(route('employee.penalties.index'))->assertOk();

        // Can submit annual leave (Cuti) like a regular employee
        $this->actingAs($finance)
            ->post(route('employee.leaves.store'), [
                'type' => LeaveType::Cuti->value,
                'start_date' => '2026-12-21',
                'end_date' => '2026-12-22',
                'reason' => 'Keperluan keluarga',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('leave_requests', [
            'user_id' => $finance->id,
            'type' => LeaveType::Cuti->value,
        ]);

        // Blocked from all admin management menus
        foreach ([
            route('admin.dashboard'),
            route('admin.employees.index'),
            route('admin.offices.index'),
            route('admin.shifts.index'),
            route('admin.schedules.index'),
            route('admin.leaves.index'),
            route('admin.penalties.index'),
            route('admin.telegram.index'),
        ] as $adminRoute) {
            $this->actingAs($finance)->get($adminRoute)->assertForbidden();
        }
    }

    public function test_admin_finance_views_and_exports_payroll_summary_only_without_daily_logs_or_crud(): void
    {
        $finance = User::factory()->adminFinance()->create(['default_office_id' => $this->office->id]);
        $employee = User::factory()->create([
            'employee_code' => 'EMP-901',
            'name' => 'Budi Teknisi',
            'division' => 'Teknisi',
            'default_office_id' => $this->office->id,
        ]);

        $attendance = Attendance::factory()->create([
            'user_id' => $employee->id,
            'office_id' => $this->office->id,
            'shift_id' => $this->shift->id,
            'work_date' => '2026-12-10',
            'clock_in_at' => Carbon::create(2026, 12, 10, 8, 0, 0, 'Asia/Jakarta'),
            'status' => AttendanceStatus::Present,
            'notes' => 'Catatan rahasia log harian',
        ]);

        $params = ['start_date' => '2026-12-01', 'end_date' => '2026-12-31'];

        $this->actingAs($finance)
            ->get(route('admin.reports.index', array_merge($params, ['tab' => 'detail'])))
            ->assertOk()
            ->assertSee('Rekapitulasi Denda &amp; Keterlambatan Payroll', false)
            ->assertSee('Rekap Payroll')
            ->assertSee('Jumlah Telat')
            ->assertSee('Total Menit Telat')
            ->assertSee('Total Lembur')
            ->assertSee('Total Denda (Rp)')
            ->assertSee('Export Excel Payroll (.xlsx)')
            ->assertSee('Export PDF Payroll')
            ->assertSee('Budi Teknisi')
            ->assertSee('EMP-901')
            ->assertDontSee('Dinas Luar')
            ->assertDontSee('Jam Kerja')
            ->assertDontSee('Tdk Pulang')
            ->assertDontSee('Potong Cuti')
            ->assertDontSee('Anomali')
            ->assertDontSee('Log Harian (')
            ->assertDontSee('+ Tambah Data Rekap')
            ->assertDontSee('Clear All Data')
            ->assertDontSee('Catatan rahasia log harian');

        // Cannot access any CRUD or Clear All mutation endpoint
        $this->actingAs($finance)->post(route('admin.reports.records.store'), [
            'user_id' => $employee->id,
            'work_date' => '2026-12-11',
            'shift_id' => $this->shift->id,
            'status' => AttendanceStatus::Present->value,
        ])->assertForbidden();

        $this->actingAs($finance)->put(route('admin.reports.records.update', $attendance), [
            'shift_id' => $this->shift->id,
            'status' => AttendanceStatus::Present->value,
        ])->assertForbidden();

        $this->actingAs($finance)->delete(route('admin.reports.records.destroy', $attendance))->assertForbidden();

        $this->actingAs($finance)->delete(route('admin.reports.clear-all'), [
            'scope' => 'all',
            'confirm_irreversible' => '1',
            'confirm_keyword' => ClearReportAttendancesRequest::CONFIRMATION_KEYWORD,
        ])->assertForbidden();

        // Excel & PDF exports succeed with payroll-only filenames and embedded GayuhNet logo
        $excelRes = $this->actingAs($finance)->get(route('admin.reports.export.excel', $params));
        $excelRes->assertOk();
        $this->assertStringContainsString('rekap-payroll-', (string) $excelRes->headers->get('content-disposition'));
        $excelFile = $excelRes->getFile();
        $this->assertNotNull($excelFile);
        $this->assertStringStartsWith('PK', (string) file_get_contents($excelFile->getPathname(), false, null, 0, 2));

        $pdfRes = $this->actingAs($finance)->get(route('admin.reports.export.pdf', $params));
        $pdfRes->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $pdfRes->headers->get('content-type'));
        $this->assertStringContainsString('laporan-denda-payroll-', (string) $pdfRes->headers->get('content-disposition'));
        $this->assertStringStartsWith('%PDF-', (string) $pdfRes->getContent());

        // Verify GD-free JPEG GayuhNet logo exists and renders inside dedicated Admin Finance PDF
        $pdfLogoPath = public_path('images/logo-gayuh-pdf.jpg');
        $this->assertFileExists($pdfLogoPath);
        $service = app(AttendanceReportService::class);
        $report = $service->generate(
            CarbonImmutable::parse('2026-12-01', 'Asia/Jakarta')->startOfDay(),
            CarbonImmutable::parse('2026-12-31', 'Asia/Jakarta')->endOfDay(),
            null,
            null,
            includeDetails: false
        );
        $logoDataUri = 'data:image/jpeg;base64,'.base64_encode((string) file_get_contents($pdfLogoPath));
        $renderedPdfHtml = view('admin.reports.pdf-finance', [
            'report' => $report,
            'divisionFilter' => null,
            'selectedEmployee' => null,
            'brandLogoDataUri' => $logoDataUri,
            'printedAt' => now(),
            'printedBy' => $finance,
        ])->render();

        $this->assertStringContainsString('data:image/jpeg;base64,', $renderedPdfHtml);
        $this->assertStringContainsString('alt="Logo GayuhNet"', $renderedPdfHtml);
        $this->assertStringContainsString('GAYUHNET', $renderedPdfHtml);
        $this->assertStringContainsString('REKAPITULASI DENDA', $renderedPdfHtml);
        $this->assertStringContainsString('Jumlah Telat', $renderedPdfHtml);
        $this->assertStringContainsString('Total Lembur', $renderedPdfHtml);
        $this->assertStringContainsString('Total Denda (Rp)', $renderedPdfHtml);
        $this->assertStringContainsString('TOTAL KESELURUHAN', $renderedPdfHtml);
        $this->assertStringNotContainsString('Dinas Luar', $renderedPdfHtml);
        $this->assertStringNotContainsString('Jam Kerja', $renderedPdfHtml);
        $this->assertStringNotContainsString('Potong Cuti', $renderedPdfHtml);
        $this->assertStringNotContainsString('Detail Log Kehadiran Harian', $renderedPdfHtml);
    }

    public function test_hrd_cannot_view_or_export_payroll_summary_and_only_sees_daily_logs(): void
    {
        $hrd = User::factory()->hrd()->create(['default_office_id' => $this->office->id]);
        $employee = User::factory()->create([
            'employee_code' => 'EMP-902',
            'name' => 'Siti NOC',
            'division' => 'NOC',
            'default_office_id' => $this->office->id,
        ]);

        Attendance::factory()->create([
            'user_id' => $employee->id,
            'office_id' => $this->office->id,
            'shift_id' => $this->shift->id,
            'work_date' => '2026-12-10',
            'clock_in_at' => Carbon::create(2026, 12, 10, 8, 5, 0, 'Asia/Jakarta'),
            'status' => AttendanceStatus::Present,
        ]);

        $this->assertFalse($hrd->canViewPayrollSummary());
        $this->assertTrue($hrd->canViewAttendanceLogs());
        $this->assertTrue($hrd->canManageAttendanceReports());

        $params = ['start_date' => '2026-12-01', 'end_date' => '2026-12-31'];

        // Even forcing ?tab=summary never exposes Rekap Payroll to HRD
        $this->actingAs($hrd)
            ->get(route('admin.reports.index', array_merge($params, ['tab' => 'summary'])))
            ->assertOk()
            ->assertSee('Rekapitulasi Log Kehadiran Harian')
            ->assertSee('Log Harian')
            ->assertSee('Siti NOC')
            ->assertSee('+ Tambah Data Rekap')
            ->assertSee('Clear All Data')
            ->assertDontSee('Rekap Payroll')
            ->assertDontSee('Rekapitulasi Kehadiran &amp; Payroll', false);

        // Excel & PDF exports use daily-log-only filenames
        $excelRes = $this->actingAs($hrd)->get(route('admin.reports.export.excel', $params));
        $excelRes->assertOk();
        $this->assertStringContainsString('rekap-log-harian-', (string) $excelRes->headers->get('content-disposition'));

        $pdfRes = $this->actingAs($hrd)->get(route('admin.reports.export.pdf', $params));
        $pdfRes->assertOk();
        $this->assertStringContainsString('laporan-log-harian-', (string) $pdfRes->headers->get('content-disposition'));
        $this->assertStringStartsWith('%PDF-', (string) $pdfRes->getContent());
    }

    public function test_admin_full_access_sees_both_payroll_and_daily_logs_and_export_sheets_match_roles(): void
    {
        $admin = User::factory()->admin()->create(['default_office_id' => $this->office->id]);
        $employee = User::factory()->create([
            'employee_code' => 'EMP-903',
            'name' => 'Andi Operasional',
            'division' => 'Operasional',
            'default_office_id' => $this->office->id,
        ]);

        Attendance::factory()->create([
            'user_id' => $employee->id,
            'office_id' => $this->office->id,
            'shift_id' => $this->shift->id,
            'work_date' => '2026-12-10',
            'clock_in_at' => Carbon::create(2026, 12, 10, 8, 0, 0, 'Asia/Jakarta'),
            'status' => AttendanceStatus::Present,
        ]);

        $params = ['start_date' => '2026-12-01', 'end_date' => '2026-12-31'];

        $this->actingAs($admin)
            ->get(route('admin.reports.index', $params))
            ->assertOk()
            ->assertSee('Rekapitulasi Kehadiran &amp; Payroll', false)
            ->assertSee('Rekap Payroll')
            ->assertSee('Log Harian')
            ->assertSee('+ Tambah Data Rekap')
            ->assertSee('Clear All Data');

        // Verify Excel sheet composition per role
        $service = app(AttendanceReportService::class);
        $start = CarbonImmutable::parse('2026-12-01', 'Asia/Jakarta')->startOfDay();
        $end = CarbonImmutable::parse('2026-12-31', 'Asia/Jakarta')->endOfDay();
        $report = $service->generate($start, $end, null, null, includeDetails: false);
        $detailQuery = $service->detailQuery($start, $end, null, null);

        $adminSheets = (new AttendanceReportExport($report['summary_rows'], $detailQuery, true, true))->sheets();
        $this->assertCount(2, $adminSheets);
        $this->assertInstanceOf(AttendancePayrollSummarySheet::class, $adminSheets[0]);
        $this->assertInstanceOf(AttendanceDailyDetailSheet::class, $adminSheets[1]);

        $financeSheets = (new AttendanceReportExport($report['summary_rows'], null, true, false, true))->sheets();
        $this->assertCount(1, $financeSheets);
        $this->assertInstanceOf(AttendanceFinancePenaltySheet::class, $financeSheets[0]);
        $this->assertSame(
            ['Kode Karyawan', 'Nama Karyawan', 'Divisi', 'Jumlah Telat (Kali)', 'Total Telat (Menit)', 'Lembur (Kali)', 'Total Lembur', 'Total Denda (Rp)'],
            $financeSheets[0]->headings()
        );

        $hrdSheets = (new AttendanceReportExport(collect(), $detailQuery, false, true))->sheets();
        $this->assertCount(1, $hrdSheets);
        $this->assertInstanceOf(AttendanceDailyDetailSheet::class, $hrdSheets[0]);

        // Verify Admin and HRD can assign Admin Finance role in Master Karyawan
        $this->actingAs($admin)
            ->post(route('admin.employees.store'), [
                'employee_code' => 'FIN-010',
                'name' => 'Dewi Finance Baru',
                'email' => 'dewi.finance@gayuhnet.test',
                'password' => 'secret123',
                'role' => UserRole::AdminFinance->value,
                'division' => 'Finance',
                'base_salary' => 7000000,
                'default_office_id' => $this->office->id,
                'is_active' => '1',
            ])
            ->assertRedirect(route('admin.employees.index'));

        $this->assertDatabaseHas('users', [
            'employee_code' => 'FIN-010',
            'role' => UserRole::AdminFinance->value,
        ]);
    }
}
