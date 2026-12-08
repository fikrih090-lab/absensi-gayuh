<?php

namespace Tests\Feature;

use App\Enums\AttendanceStatus;
use App\Enums\PenaltyRuleType;
use App\Exports\AttendanceDailyDetailSheet;
use App\Models\Attendance;
use App\Models\AttendanceCheckout;
use App\Models\AttendancePenalty;
use App\Models\OfficeLocation;
use App\Models\PenaltyRule;
use App\Models\Shift;
use App\Models\ShiftSchedule;
use App\Models\TelegramGroup;
use App\Models\User;
use App\Services\AttendanceReportService;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SeparateCheckoutAndNightShiftBeforeNoonTest extends TestCase
{
    use RefreshDatabase;

    public function test_clock_out_persists_in_separate_attendance_checkouts_table_follows_shift_hours_and_is_never_late(): void
    {
        Storage::fake('local');

        $office = OfficeLocation::factory()->create([
            'name' => 'Kantor Pusat GayuhNet',
            'latitude' => -6.18648600,
            'longitude' => 106.82299500,
            'radius_meters' => 150,
            'is_active' => true,
        ]);

        $reguler = Shift::factory()->create([
            'name' => 'Reguler',
            'start_time' => '08:00:00',
            'end_time' => '17:00:00',
            'late_tolerance_minutes' => 15,
            'is_overnight' => false,
        ]);

        $shiftPagi = Shift::factory()->create([
            'name' => 'Pagi',
            'start_time' => '07:00:00',
            'end_time' => '15:00:00',
            'late_tolerance_minutes' => 15,
            'is_overnight' => false,
        ]);

        $hrd = User::factory()->hrd()->create([
            'employee_code' => 'HRD-501',
            'name' => 'Rina HRD',
            'division' => 'Human Resources',
            'default_office_id' => $office->id,
        ]);

        $employee = User::factory()->create([
            'employee_code' => 'ENG-501',
            'name' => 'Tono Engineering',
            'division' => 'Engineering',
            'default_office_id' => $office->id,
        ]);

        ShiftSchedule::factory()->create(['user_id' => $hrd->id, 'shift_id' => $reguler->id, 'work_date' => '2026-12-08']);
        ShiftSchedule::factory()->create(['user_id' => $employee->id, 'shift_id' => $shiftPagi->id, 'work_date' => '2026-12-08']);

        $group = TelegramGroup::query()->create([
            'name' => 'Grup Operasional',
            'telegram_chat_id' => '-1006667778889',
            'is_active' => true,
        ]);
        $group->syncDivisions(['Human Resources', 'Engineering']);

        config()->set('services.telegram.enabled', true);
        config()->set('services.telegram.bot_token', '444555:CHECKOUT_TOKEN');
        config()->set('services.telegram.chat_id', '');
        config()->set('services.telegram.use_queue', false);

        Http::fake([
            'https://api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 501]], 200),
        ]);

        // Employee (Shift Pagi 07:00-15:00) clocks in at 07:00
        Carbon::setTestNow(Carbon::create(2026, 12, 8, 7, 0, 0, 'Asia/Jakarta'));
        $this->actingAs($employee)->postJson(route('employee.attendance.clock-in'), [
            'latitude' => -6.18648600,
            'longitude' => 106.82299500,
            'accuracy' => 9.0,
            'client_stamped' => 1,
            'photo' => $this->createRealImageUpload('emp-in.jpg'),
        ])->assertCreated();

        // HRD (Shift Reguler 08:00-17:00) clocks in at 08:00
        Carbon::setTestNow(Carbon::create(2026, 12, 8, 8, 0, 0, 'Asia/Jakarta'));
        $this->actingAs($hrd)->postJson(route('admin.attendance.clock-in'), [
            'latitude' => -6.18648600,
            'longitude' => 106.82299500,
            'accuracy' => 9.0,
            'client_stamped' => 1,
            'photo' => $this->createRealImageUpload('hrd-in.jpg'),
        ])->assertCreated();

        // At 15:10 WIB: Employee (Pagi ends 15:00) CAN clock out, while HRD (Reguler ends 17:00) is REJECTED
        Carbon::setTestNow(Carbon::create(2026, 12, 8, 15, 10, 0, 'Asia/Jakarta'));
        $this->actingAs($employee)->postJson(route('employee.attendance.clock-out'), [
            'latitude' => -6.18648600,
            'longitude' => 106.82299500,
            'accuracy' => 8.5,
            'client_stamped' => 1,
            'photo' => $this->createRealImageUpload('emp-out.jpg'),
        ])
            ->assertOk()
            ->assertJsonPath('data.is_late', false)
            ->assertJsonPath('data.late_minutes', 0)
            ->assertJsonPath('data.checked_out_at', '15:10:00');

        $this->actingAs($hrd)->postJson(route('admin.attendance.clock-out'), [
            'latitude' => -6.18648600,
            'longitude' => 106.82299500,
            'accuracy' => 8.5,
            'client_stamped' => 1,
            'photo' => $this->createRealImageUpload('hrd-early.jpg'),
        ])->assertUnprocessable()->assertJsonValidationErrors(['attendance']);

        // At 19:30 WIB (2.5h past 17:00 shift end): HRD clocks out -> stored in attendance_checkouts with is_late=false, late_minutes=0
        Carbon::setTestNow(Carbon::create(2026, 12, 8, 19, 30, 0, 'Asia/Jakarta'));
        $this->actingAs($hrd)->postJson(route('admin.attendance.clock-out'), [
            'latitude' => -6.18648600,
            'longitude' => 106.82299500,
            'accuracy' => 8.0,
            'client_stamped' => 1,
            'photo' => $this->createRealImageUpload('hrd-out.jpg'),
        ])
            ->assertOk()
            ->assertJsonPath('data.is_late', false)
            ->assertJsonPath('data.late_minutes', 0)
            ->assertJsonPath('data.checked_out_at', '19:30:00');

        $hrdAtt = Attendance::query()->with('checkout')->where('user_id', $hrd->id)->firstOrFail();

        // Strictly separated storage: raw columns on attendances remain NULL while attendance_checkouts stores the record
        $this->assertNull($hrdAtt->getRawOriginal('clock_out_at'));
        $this->assertNull($hrdAtt->getRawOriginal('photo_out_path'));
        $this->assertNotNull($hrdAtt->checkout);
        $this->assertSame('19:30:00', $hrdAtt->checkout->checked_out_at->format('H:i:s'));
        $this->assertFalse($hrdAtt->checkout->is_late);
        $this->assertSame(0, $hrdAtt->checkout->late_minutes);
        $this->assertSame($reguler->id, $hrdAtt->checkout->shift_id);
        Storage::disk('local')->assertExists($hrdAtt->checkout->photo_out_path);

        // Even direct model creation forces is_late=false and late_minutes=0 on AttendanceCheckout
        $hrdAtt->checkout->update(['is_late' => true, 'late_minutes' => 99]);
        $hrdAtt->checkout->refresh();
        $this->assertFalse($hrdAtt->checkout->is_late);
        $this->assertSame(0, $hrdAtt->checkout->late_minutes);

        // Telegram sendPhoto was sent with non-late checkout caption
        Http::assertSent(function (HttpClientRequest $req): bool {
            $caption = (string) $this->multipartField($req, 'caption');

            return str_contains($req->url(), '/sendPhoto')
                && str_contains($caption, 'ABSEN PULANG (CLOCK-OUT)')
                && str_contains($caption, 'Rina HRD')
                && str_contains($caption, 'Status Pulang:</b> Tercatat (Sesuai Shift)')
                && ! str_contains($caption, 'Terlambat');
        });

        Carbon::setTestNow();
    }

    public function test_night_shift_under_1200_is_treated_as_night_shift_without_late_status_or_penalty_while_regular_late_keeps_penalty(): void
    {
        Storage::fake('local');

        $office = OfficeLocation::factory()->create([
            'latitude' => -6.18648600,
            'longitude' => 106.82299500,
            'radius_meters' => 150,
            'is_active' => true,
        ]);

        $reguler = Shift::factory()->create([
            'name' => 'Reguler',
            'start_time' => '08:00:00',
            'end_time' => '17:00:00',
            'late_tolerance_minutes' => 15,
            'is_overnight' => false,
        ]);

        $malam = Shift::factory()->create([
            'name' => 'Malam',
            'start_time' => '22:00:00',
            'end_time' => '06:00:00',
            'late_tolerance_minutes' => 15,
            'is_overnight' => true,
        ]);

        PenaltyRule::query()->create([
            'code' => 'late_rule_check',
            'name' => 'Denda Telat 1-600 Menit',
            'rule_type' => PenaltyRuleType::LateTiered,
            'min_late_minutes' => 1,
            'max_late_minutes' => 600,
            'amount' => 30000,
            'leave_deduction_days' => 0,
            'is_active' => true,
        ]);

        $nocBeforeNoon = User::factory()->create(['division' => 'NOC', 'default_office_id' => $office->id]);
        $helpdeskBeforeNoon = User::factory()->create(['division' => 'HelpDesk', 'default_office_id' => $office->id]);
        $engNightBeforeNoon = User::factory()->create(['division' => 'Engineering', 'default_office_id' => $office->id]);
        $nocEveningLate = User::factory()->create(['division' => 'NOC', 'default_office_id' => $office->id]);
        $dayLateUser = User::factory()->create(['division' => 'Finance', 'default_office_id' => $office->id]);

        ShiftSchedule::factory()->create(['user_id' => $engNightBeforeNoon->id, 'shift_id' => $malam->id, 'work_date' => '2026-12-08']);
        ShiftSchedule::factory()->create(['user_id' => $dayLateUser->id, 'shift_id' => $reguler->id, 'work_date' => '2026-12-09']);

        // 1. Night Shift clock-ins at < 12:00 WIB (00:45, 07:30, 11:15 on 2026-12-09) attach to 2026-12-08 Night Shift with 0 late & 0 penalty
        Carbon::setTestNow(Carbon::create(2026, 12, 9, 0, 45, 0, 'Asia/Jakarta'));
        $this->actingAs($nocBeforeNoon)->postJson(route('employee.attendance.clock-in'), [
            'latitude' => -6.18648600,
            'longitude' => 106.82299500,
            'accuracy' => 9.0,
            'shift_id' => $malam->id,
            'client_stamped' => 1,
            'photo' => $this->createRealImageUpload('noc-0045.jpg'),
        ])
            ->assertCreated()
            ->assertJsonPath('data.work_date', '2026-12-08')
            ->assertJsonPath('data.status', AttendanceStatus::Present->value)
            ->assertJsonPath('data.late_minutes', 0);

        Carbon::setTestNow(Carbon::create(2026, 12, 9, 7, 30, 0, 'Asia/Jakarta'));
        $this->actingAs($helpdeskBeforeNoon)->postJson(route('employee.attendance.clock-in'), [
            'latitude' => -6.18648600,
            'longitude' => 106.82299500,
            'accuracy' => 9.0,
            'shift_id' => $malam->id,
            'client_stamped' => 1,
            'photo' => $this->createRealImageUpload('hlp-0730.jpg'),
        ])
            ->assertCreated()
            ->assertJsonPath('data.work_date', '2026-12-08')
            ->assertJsonPath('data.status', AttendanceStatus::Present->value)
            ->assertJsonPath('data.late_minutes', 0);

        Carbon::setTestNow(Carbon::create(2026, 12, 9, 11, 15, 0, 'Asia/Jakarta'));
        $this->actingAs($engNightBeforeNoon)->postJson(route('employee.attendance.clock-in'), [
            'latitude' => -6.18648600,
            'longitude' => 106.82299500,
            'accuracy' => 9.0,
            'client_stamped' => 1,
            'photo' => $this->createRealImageUpload('eng-1115.jpg'),
        ])
            ->assertCreated()
            ->assertJsonPath('data.work_date', '2026-12-08')
            ->assertJsonPath('data.status', AttendanceStatus::Present->value)
            ->assertJsonPath('data.late_minutes', 0);

        $this->assertSame(0, AttendancePenalty::query()->whereIn('user_id', [
            $nocBeforeNoon->id,
            $helpdeskBeforeNoon->id,
            $engNightBeforeNoon->id,
        ])->count());

        // 2. Contrast: Night Shift clock-in late at evening start (22:30 >= 12:00) STILL gets Late + Rp 30.000 penalty
        Carbon::setTestNow(Carbon::create(2026, 12, 8, 22, 30, 0, 'Asia/Jakarta'));
        $this->actingAs($nocEveningLate)->postJson(route('employee.attendance.clock-in'), [
            'latitude' => -6.18648600,
            'longitude' => 106.82299500,
            'accuracy' => 9.0,
            'shift_id' => $malam->id,
            'client_stamped' => 1,
            'photo' => $this->createRealImageUpload('noc-2230.jpg'),
        ])
            ->assertCreated()
            ->assertJsonPath('data.status', AttendanceStatus::Late->value)
            ->assertJsonPath('data.late_minutes', 15);
        $this->assertSame(1, AttendancePenalty::query()->where('user_id', $nocEveningLate->id)->count());

        // 3. Contrast: Day Shift Reguler late at 08:35 (< 12:00, NOT Night Shift) STILL gets Late + Rp 30.000 penalty
        Carbon::setTestNow(Carbon::create(2026, 12, 9, 8, 35, 0, 'Asia/Jakarta'));
        $this->actingAs($dayLateUser)->postJson(route('employee.attendance.clock-in'), [
            'latitude' => -6.18648600,
            'longitude' => 106.82299500,
            'accuracy' => 9.0,
            'client_stamped' => 1,
            'photo' => $this->createRealImageUpload('fin-0835.jpg'),
        ])
            ->assertCreated()
            ->assertJsonPath('data.status', AttendanceStatus::Late->value)
            ->assertJsonPath('data.late_minutes', 20);
        $this->assertSame(1, AttendancePenalty::query()->where('user_id', $dayLateUser->id)->count());

        Carbon::setTestNow();
    }

    public function test_reports_dashboard_history_excel_and_pdf_merge_separate_checkouts_and_midnight_checkpoints_accurately(): void
    {
        Storage::fake('local');

        $office1 = OfficeLocation::factory()->create([
            'name' => 'Kantor Pusat',
            'latitude' => -6.18648600,
            'longitude' => 106.82299500,
            'radius_meters' => 150,
            'is_active' => true,
        ]);

        $office2 = OfficeLocation::factory()->create([
            'name' => 'Kantor Cabang Timur',
            'latitude' => -6.23827000,
            'longitude' => 106.97557300,
            'radius_meters' => 150,
            'is_active' => true,
        ]);

        $malam = Shift::factory()->create([
            'name' => 'Malam',
            'start_time' => '22:00:00',
            'end_time' => '06:00:00',
            'late_tolerance_minutes' => 15,
            'is_overnight' => true,
        ]);

        $hrd = User::factory()->hrd()->create(['default_office_id' => $office1->id]);
        $noc = User::factory()->create([
            'employee_code' => 'NOC-777',
            'name' => 'Dimas NOC',
            'division' => 'NOC',
            'default_office_id' => $office1->id,
            'secondary_office_id' => $office2->id,
        ]);
        $openWorker = User::factory()->create([
            'employee_code' => 'NOC-778',
            'name' => 'Surya BelumPulang',
            'division' => 'NOC',
            'default_office_id' => $office1->id,
        ]);

        // Dimas NOC completes full 4-step Night Shift (clock-in at Office 1, TM1 03:15, TM2 06:10, checkout at Office 2 at 06:20)
        Carbon::setTestNow(Carbon::create(2026, 12, 8, 22, 0, 0, 'Asia/Jakarta'));
        $this->actingAs($noc)->postJson(route('employee.attendance.clock-in'), [
            'latitude' => -6.18648600,
            'longitude' => 106.82299500,
            'accuracy' => 9.0,
            'shift_id' => $malam->id,
            'client_stamped' => 1,
            'photo' => $this->createRealImageUpload('r-in.jpg'),
        ])->assertCreated();

        $this->actingAs($openWorker)->postJson(route('employee.attendance.clock-in'), [
            'latitude' => -6.18648600,
            'longitude' => 106.82299500,
            'accuracy' => 9.0,
            'shift_id' => $malam->id,
            'client_stamped' => 1,
            'photo' => $this->createRealImageUpload('r-open-in.jpg'),
        ])->assertCreated();

        Carbon::setTestNow(Carbon::create(2026, 12, 9, 3, 15, 0, 'Asia/Jakarta'));
        $this->actingAs($noc)->postJson(route('employee.attendance.midnight-check'), [
            'slot' => 1,
            'latitude' => -6.18648600,
            'longitude' => 106.82299500,
            'accuracy' => 9.0,
            'client_stamped' => 1,
            'photo' => $this->createRealImageUpload('r-tm1.jpg'),
        ])->assertCreated();

        Carbon::setTestNow(Carbon::create(2026, 12, 9, 6, 10, 0, 'Asia/Jakarta'));
        $this->actingAs($noc)->postJson(route('employee.attendance.midnight-check'), [
            'slot' => 2,
            'latitude' => -6.18648600,
            'longitude' => 106.82299500,
            'accuracy' => 9.0,
            'client_stamped' => 1,
            'photo' => $this->createRealImageUpload('r-tm2.jpg'),
        ])->assertCreated();

        Carbon::setTestNow(Carbon::create(2026, 12, 9, 6, 20, 0, 'Asia/Jakarta'));
        $this->actingAs($noc)->postJson(route('employee.attendance.clock-out'), [
            'latitude' => -6.23827000,
            'longitude' => 106.97557300,
            'accuracy' => 9.0,
            'client_stamped' => 1,
            'photo' => $this->createRealImageUpload('r-out.jpg'),
        ])->assertOk();

        // Confirm checkout exists in attendance_checkouts and NOT written to raw attendances.clock_out_at
        $this->assertDatabaseCount('attendance_checkouts', 1);
        $nocAtt = Attendance::query()->with(['checkout.office', 'office', 'shift', 'user', 'penalties'])
            ->where('user_id', $noc->id)
            ->firstOrFail();
        $this->assertNull($nocAtt->getRawOriginal('clock_out_at'));
        $this->assertSame('06:20:00', $nocAtt->checkout->checked_out_at->format('H:i:s'));

        // Verify AttendanceReportService summary computes 8j 20m duration from attendance_checkouts cleanly
        $reportService = app(AttendanceReportService::class);
        $report = $reportService->generate(
            CarbonImmutable::parse('2026-12-08', 'Asia/Jakarta'),
            CarbonImmutable::parse('2026-12-08', 'Asia/Jakarta')
        );
        $nocSummary = $report['summary_rows']->firstWhere('user_id', $noc->id);
        $this->assertSame('8j 20m', $nocSummary['formatted_work_hours']);
        $this->assertSame(0, $nocSummary['late']);

        // Verify Admin Reports page, Dashboard, History, Excel sheet, and PDF render merged data without error (even with openWorker having null checkout)
        $this->actingAs($hrd)->get(route('admin.reports.index', ['start_date' => '2026-12-08', 'end_date' => '2026-12-08']))
            ->assertOk()
            ->assertSee('Dimas NOC')
            ->assertSee('Surya BelumPulang')
            ->assertSee('03:15')
            ->assertSee('06:10')
            ->assertSee('06:20')
            ->assertSee('Kantor Cabang Timur')
            ->assertSee('8j 20m')
            ->assertSee('4/4 Lengkap');

        $this->actingAs($hrd)->get(route('admin.dashboard', ['date' => '2026-12-08']))
            ->assertOk()
            ->assertSee('Dimas NOC')
            ->assertSee('22:00 -')
            ->assertSee('06:20')
            ->assertSee('Pulang: Kantor Cabang Timur');

        $this->actingAs($noc)->get(route('employee.attendance.history', ['month' => '2026-12']))
            ->assertOk()
            ->assertSee('06:20')
            ->assertSee('Pulang: Kantor Cabang Timur')
            ->assertSee('8j 20m');

        $sheet = new AttendanceDailyDetailSheet(
            $reportService->detailQuery(
                CarbonImmutable::parse('2026-12-08', 'Asia/Jakarta'),
                CarbonImmutable::parse('2026-12-08', 'Asia/Jakarta')
            )
        );
        $mappedRow = $sheet->map($nocAtt);
        $this->assertStringContainsString('2026-12-09 06:20:00', (string) $mappedRow[10]);
        $this->assertSame('Kantor Cabang Timur', $mappedRow[11]);
        $this->assertSame('8j 20m', $mappedRow[12]);

        $this->actingAs($hrd)->get(route('admin.reports.export.pdf', ['start_date' => '2026-12-08', 'end_date' => '2026-12-08']))
            ->assertOk();

        Carbon::setTestNow();
    }

    private function createRealImageUpload(string $filename): UploadedFile
    {
        $img = imagecreatetruecolor(160, 120);
        $bg = imagecolorallocate($img, 45, 54, 82);
        imagefilledrectangle($img, 0, 0, 160, 120, $bg);

        ob_start();
        imagejpeg($img, null, 85);
        $bytes = (string) ob_get_clean();
        imagedestroy($img);

        return UploadedFile::fake()->createWithContent($filename, $bytes)->mimeType('image/jpeg');
    }

    private function multipartField(HttpClientRequest $request, string $name): ?string
    {
        if (! $request->isMultipart()) {
            return null;
        }

        foreach ($request->data() as $part) {
            if (($part['name'] ?? null) === $name) {
                return (string) ($part['contents'] ?? '');
            }
        }

        return null;
    }
}
