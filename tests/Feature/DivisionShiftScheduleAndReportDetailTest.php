<?php

namespace Tests\Feature;

use App\Enums\AttendanceStatus;
use App\Exports\AttendanceDailyDetailSheet;
use App\Models\Attendance;
use App\Models\AttendanceCheckout;
use App\Models\OfficeLocation;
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

class DivisionShiftScheduleAndReportDetailTest extends TestCase
{
    use RefreshDatabase;

    private function createRealWebpUpload(string $filename = 'selfie.webp'): UploadedFile
    {
        $tmpPath = tempnam(sys_get_temp_dir(), 'sched_');
        $image = imagecreatetruecolor(160, 120);
        $bg = imagecolorallocate($image, 62, 74, 114);
        imagefill($image, 0, 0, $bg);
        imagewebp($image, $tmpPath, 75);
        imagedestroy($image);

        return new UploadedFile($tmpPath, $filename, 'image/webp', null, true);
    }

    public function test_admin_can_assign_shift_schedules_per_division_with_weekend_skip_filter_and_attendance_resolution(): void
    {
        Storage::fake('local');

        $office = OfficeLocation::factory()->create([
            'name' => 'Kantor Pusat GayuhNet',
            'latitude' => -6.18648600,
            'longitude' => 106.82299500,
            'radius_meters' => 150,
        ]);

        $pagiShift = Shift::factory()->create([
            'name' => 'Pagi',
            'start_time' => '07:00:00',
            'end_time' => '15:00:00',
            'is_overnight' => false,
        ]);

        $malamShift = Shift::factory()->overnight()->create([
            'name' => 'Malam',
            'start_time' => '22:00:00',
            'end_time' => '06:00:00',
            'is_overnight' => true,
        ]);

        $admin = User::factory()->admin()->create(['default_office_id' => $office->id]);
        $noc1 = User::factory()->create(['name' => 'Aldi NOC', 'division' => 'NOC', 'default_office_id' => $office->id]);
        $noc2 = User::factory()->create(['name' => 'Bima NOC', 'division' => 'noc', 'default_office_id' => $office->id]);
        $helpdesk = User::factory()->create(['name' => 'Citra HelpDesk', 'division' => 'HelpDesk', 'default_office_id' => $office->id]);
        $finance = User::factory()->create(['name' => 'Dodi Finance', 'division' => 'Finance', 'default_office_id' => $office->id]);

        // Dec 4 (Fri), Dec 5 (Sat), Dec 6 (Sun), Dec 7 (Mon) -> with skip_weekends=1 only Fri & Mon (2 days) should be created!
        $this->actingAs($admin)
            ->post(route('admin.schedules.store'), [
                'target_mode' => 'division',
                'divisions' => ['NOC', 'Helpdesk'],
                'shift_id' => $malamShift->id,
                'start_date' => '2026-12-04',
                'end_date' => '2026-12-07',
                'skip_weekends' => '1',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        // 3 employees (noc1, noc2, helpdesk) x 2 weekdays (Dec 4, Dec 7) = 6 schedule rows; finance untouched
        $this->assertSame(6, ShiftSchedule::query()->count());
        $this->assertDatabaseHas('shift_schedules', ['user_id' => $noc1->id, 'shift_id' => $malamShift->id, 'work_date' => '2026-12-04']);
        $this->assertDatabaseHas('shift_schedules', ['user_id' => $noc2->id, 'shift_id' => $malamShift->id, 'work_date' => '2026-12-07']);
        $this->assertDatabaseHas('shift_schedules', ['user_id' => $helpdesk->id, 'shift_id' => $malamShift->id, 'work_date' => '2026-12-04']);
        $this->assertDatabaseMissing('shift_schedules', ['work_date' => '2026-12-05']);
        $this->assertDatabaseMissing('shift_schedules', ['work_date' => '2026-12-06']);
        $this->assertDatabaseMissing('shift_schedules', ['user_id' => $finance->id]);

        // Secondary mode: assign individual override for Finance employee on Dec 7
        $this->actingAs($admin)
            ->post(route('admin.schedules.store'), [
                'target_mode' => 'employee',
                'user_id' => $finance->id,
                'shift_id' => $pagiShift->id,
                'start_date' => '2026-12-07',
                'end_date' => '2026-12-07',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseHas('shift_schedules', ['user_id' => $finance->id, 'shift_id' => $pagiShift->id, 'work_date' => '2026-12-07']);

        // Filter by division=NOC returns strictly NOC schedule rows (4 rows: noc1 & noc2 x 2 weekdays)
        $this->actingAs($admin)
            ->get(route('admin.schedules.index', ['start_date' => '2026-12-04', 'division' => 'NOC']))
            ->assertOk()
            ->assertSee('Aldi NOC')
            ->assertSee('Bima NOC')
            ->assertViewHas('schedules', function ($schedules): bool {
                return $schedules->count() === 4
                    && $schedules->every(fn (ShiftSchedule $s): bool => strtolower(trim((string) $s->user?->division)) === 'noc');
            });

        // When NOC employee clocks in on Dec 4 WITHOUT passing shift_id manually, division Night Shift schedule is resolved automatically!
        Carbon::setTestNow(Carbon::create(2026, 12, 4, 21, 50, 0, 'Asia/Jakarta'));

        $this->actingAs($noc1)
            ->postJson(route('employee.attendance.clock-in'), [
                'latitude' => -6.18649000,
                'longitude' => 106.82299800,
                'accuracy' => 10.0,
                'photo' => $this->createRealWebpUpload('noc-sched.webp'),
            ])
            ->assertCreated()
            ->assertJsonPath('data.shift_id', $malamShift->id)
            ->assertJsonPath('data.is_night', true)
            ->assertJsonPath('data.midnight_checkpoints.eligible', true)
            ->assertJsonPath('data.midnight_checkpoints.slots.1.target_time', '03:00')
            ->assertJsonPath('data.midnight_checkpoints.slots.2.target_time', '06:00');

        // Non-admin/non-hrd role cannot access shift schedule management
        $this->actingAs($noc1)
            ->post(route('admin.schedules.store'), [
                'target_mode' => 'division',
                'divisions' => ['NOC'],
                'shift_id' => $malamShift->id,
                'start_date' => '2026-12-08',
                'end_date' => '2026-12-08',
            ])
            ->assertForbidden();

        Carbon::setTestNow();
    }

    public function test_report_detail_modal_night_checkpoints_and_filtered_excel_pdf_exports_are_consistent(): void
    {
        $office1 = OfficeLocation::factory()->create(['name' => 'Kantor Pusat']);
        $office2 = OfficeLocation::factory()->create(['name' => 'POP Cikarang']);
        $malamShift = Shift::factory()->overnight()->create([
            'name' => 'Malam',
            'start_time' => '22:00:00',
            'end_time' => '06:00:00',
            'is_overnight' => true,
        ]);

        $hrd = User::factory()->hrd()->create(['default_office_id' => $office1->id]);
        $noc = User::factory()->create([
            'employee_code' => 'NOC-777',
            'name' => 'Fajar NOC Malam',
            'division' => 'NOC',
            'default_office_id' => $office1->id,
            'secondary_office_id' => $office2->id,
        ]);

        $attendance = Attendance::factory()->openSession()->create([
            'user_id' => $noc->id,
            'office_id' => $office1->id,
            'shift_id' => $malamShift->id,
            'work_date' => '2026-12-04',
            'clock_in_at' => Carbon::create(2026, 12, 4, 21, 55, 0, 'Asia/Jakarta'),
            'midnight_check_1_at' => Carbon::create(2026, 12, 5, 3, 12, 0, 'Asia/Jakarta'),
            'midnight_check_1_office_id' => $office1->id,
            'midnight_check_1_late_minutes' => 0,
            'midnight_check_2_at' => Carbon::create(2026, 12, 5, 6, 8, 0, 'Asia/Jakarta'),
            'midnight_check_2_office_id' => $office2->id,
            'midnight_check_2_late_minutes' => 0,
            'status' => AttendanceStatus::Present,
            'late_minutes' => 0,
            'notes' => 'Shift malam lengkap 4 sesi',
        ]);

        AttendanceCheckout::query()->create([
            'user_id' => $noc->id,
            'attendance_id' => $attendance->id,
            'shift_id' => $malamShift->id,
            'office_id' => $office2->id,
            'work_date' => '2026-12-04',
            'checked_out_at' => Carbon::create(2026, 12, 5, 6, 20, 0, 'Asia/Jakarta'),
            'distance_out_meters' => 18,
            'is_late' => false,
            'late_minutes' => 0,
        ]);

        $filters = [
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-31',
            'division' => 'NOC',
            'tab' => 'detail',
        ];

        $this->actingAs($hrd)
            ->get(route('admin.reports.index', $filters))
            ->assertOk()
            ->assertSee('Fajar NOC Malam')
            ->assertSee('4/4 Lengkap')
            ->assertSee('Bebas Telat (Rp 0)')
            ->assertSee('report-detail-modal-title', false)
            ->assertSee('Detail')
            ->assertSee('Edit')
            ->assertSee('Hapus')
            ->assertSee('POP Cikarang');

        $detailQuery = app(AttendanceReportService::class)->detailQuery(
            CarbonImmutable::parse('2026-12-01', 'Asia/Jakarta'),
            CarbonImmutable::parse('2026-12-31', 'Asia/Jakarta'),
            'NOC'
        );
        $sheet = new AttendanceDailyDetailSheet($detailQuery);
        $mapped = $sheet->map($detailQuery->firstOrFail());

        $this->assertStringContainsString('Tercatat, Bebas Telat', (string) $mapped[7]);
        $this->assertStringContainsString('Tercatat, Bebas Telat', (string) $mapped[8]);
        $this->assertSame('4/4 Lengkap', $mapped[9]);
        $this->assertSame('POP Cikarang', $mapped[11]);
        $this->assertSame('Sudah Pulang', $mapped[16]);

        $this->actingAs($hrd)
            ->get(route('admin.reports.export.excel', $filters))
            ->assertOk();

        $pdf = $this->actingAs($hrd)
            ->get(route('admin.reports.export.pdf', $filters))
            ->assertOk();
        $this->assertStringStartsWith('%PDF-', (string) $pdf->getContent());
    }
}
