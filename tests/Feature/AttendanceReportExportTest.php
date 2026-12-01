<?php

namespace Tests\Feature;

use App\Enums\AttendanceStatus;
use App\Enums\LeaveType;
use App\Models\Attendance;
use App\Models\LeaveRequest;
use App\Models\OfficeLocation;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class AttendanceReportExportTest extends TestCase
{
    use RefreshDatabase;

    public function test_hrd_can_view_reports_and_export_excel_and_pdf_files(): void
    {
        $office = OfficeLocation::factory()->create(['name' => 'Kantor Pusat Jakarta']);
        $shift = Shift::factory()->create(['name' => 'Reguler']);
        $hrd = User::factory()->hrd()->create(['default_office_id' => $office->id]);
        $employee = User::factory()->create([
            'employee_code' => 'EMP-777',
            'name' => 'Dimas Saputra',
            'division' => 'Engineering',
            'default_office_id' => $office->id,
        ]);

        Attendance::factory()->create([
            'user_id' => $employee->id,
            'office_id' => $office->id,
            'shift_id' => $shift->id,
            'work_date' => '2026-12-01',
            'clock_in_at' => Carbon::create(2026, 12, 1, 8, 25, 0, 'Asia/Jakarta'),
            'clock_out_at' => Carbon::create(2026, 12, 1, 17, 5, 0, 'Asia/Jakarta'),
            'late_minutes' => 10,
            'status' => AttendanceStatus::Late,
        ]);

        LeaveRequest::factory()->approved($hrd)->create([
            'user_id' => $employee->id,
            'type' => LeaveType::Cuti,
            'start_date' => '2026-12-02',
            'end_date' => '2026-12-03',
        ]);

        $filterParams = [
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-31',
            'division' => 'Engineering',
        ];

        $this->actingAs($hrd)
            ->get(route('admin.reports.index', $filterParams))
            ->assertOk()
            ->assertSee('Dimas Saputra')
            ->assertSee('EMP-777')
            ->assertSee('Export Excel (.xlsx)')
            ->assertSee('Export PDF Siap Cetak');

        // Export Excel (.xlsx) — real Maatwebsite Excel v4 binary response
        $excelResponse = $this->actingAs($hrd)
            ->get(route('admin.reports.export.excel', $filterParams));

        $excelResponse->assertOk();
        $this->assertStringContainsString('.xlsx', (string) $excelResponse->headers->get('content-disposition'));
        $excelFile = $excelResponse->getFile();
        $this->assertNotNull($excelFile);
        $this->assertStringStartsWith('PK', (string) file_get_contents($excelFile->getPathname(), false, null, 0, 2));

        // Export PDF (.pdf) — real DomPDF binary response
        $pdfResponse = $this->actingAs($hrd)
            ->get(route('admin.reports.export.pdf', $filterParams));

        $pdfResponse->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $pdfResponse->headers->get('content-type'));
        $this->assertStringContainsString('.pdf', (string) $pdfResponse->headers->get('content-disposition'));
        $this->assertStringStartsWith('%PDF-', (string) $pdfResponse->getContent());

        // PDF range guard (> 93 days redirects cleanly with error flash)
        $this->actingAs($hrd)
            ->get(route('admin.reports.export.pdf', [
                'start_date' => '2026-01-01',
                'end_date' => '2026-12-31',
            ]))
            ->assertRedirect()
            ->assertSessionHas('error');
    }

    public function test_employee_cannot_access_admin_reports_or_exports(): void
    {
        $office = OfficeLocation::factory()->create();
        $employee = User::factory()->create(['default_office_id' => $office->id]);

        $this->actingAs($employee)->get(route('admin.reports.index'))->assertForbidden();
        $this->actingAs($employee)->get(route('admin.reports.export.excel'))->assertForbidden();
        $this->actingAs($employee)->get(route('admin.reports.export.pdf'))->assertForbidden();
    }
}
