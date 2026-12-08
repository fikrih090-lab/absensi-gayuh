<?php

namespace Tests\Feature;

use App\Enums\AttendanceStatus;
use App\Enums\LeaveStatus;
use App\Enums\LeaveType;
use App\Enums\UserRole;
use App\Exports\AttendanceDailyDetailSheet;
use App\Models\Attendance;
use App\Models\LeaveRequest;
use App\Models\OfficeLocation;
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

class HrdClockOutDashboardBellAndDualLocationTest extends TestCase
{
    use RefreshDatabase;

    public function test_hrd_clock_out_validates_shift_persists_photo_and_location_and_sends_telegram_photo(): void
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

        $hrdGroup = TelegramGroup::query()->create([
            'name' => 'Grup Manajemen HRD',
            'telegram_chat_id' => '-1008887776661',
            'telegram_message_thread_id' => '5',
            'is_active' => true,
        ]);
        $hrdGroup->syncDivisions(['Human Resources']);

        $hrd = User::factory()->hrd()->create([
            'employee_code' => 'HRD-101',
            'name' => 'Siti HRD',
            'division' => 'Human Resources',
            'default_office_id' => $office->id,
        ]);

        ShiftSchedule::factory()->create([
            'user_id' => $hrd->id,
            'shift_id' => $reguler->id,
            'work_date' => '2026-12-08',
        ]);

        config()->set('services.telegram.enabled', true);
        config()->set('services.telegram.bot_token', '888999:HRD_OUT_TOKEN');
        config()->set('services.telegram.chat_id', '');
        config()->set('services.telegram.use_queue', false);

        Http::fake([
            'https://api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 101]], 200),
        ]);

        // Clock-In at 05:30 WIB (tests >16 hour same-day session continuity too)
        Carbon::setTestNow(Carbon::create(2026, 12, 8, 5, 30, 0, 'Asia/Jakarta'));
        $this->actingAs($hrd)->postJson(route('admin.attendance.clock-in'), [
            'latitude' => -6.18648600,
            'longitude' => 106.82299500,
            'accuracy' => 10.0,
            'client_stamped' => 0,
            'photo' => $this->createRealImageUpload('jpeg', 'hrd-in.jpg'),
        ])->assertCreated();

        // Premature Clock-Out at 16:30 WIB (before 17:00) is rejected
        Carbon::setTestNow(Carbon::create(2026, 12, 8, 16, 30, 0, 'Asia/Jakarta'));
        $this->actingAs($hrd)->postJson(route('admin.attendance.clock-out'), [
            'latitude' => -6.18648600,
            'longitude' => 106.82299500,
            'accuracy' => 10.0,
            'client_stamped' => 0,
            'photo' => $this->createRealImageUpload('jpeg', 'hrd-early-out.jpg'),
        ])->assertUnprocessable()->assertJsonValidationErrors(['attendance']);

        // Valid Clock-Out at 22:15 WIB (>16h after 05:30 same day!) succeeds, stores photo + office + distance, sends Telegram photo
        Carbon::setTestNow(Carbon::create(2026, 12, 8, 22, 15, 0, 'Asia/Jakarta'));
        $this->actingAs($hrd)->postJson(route('admin.attendance.clock-out'), [
            'latitude' => -6.18648600,
            'longitude' => 106.82299500,
            'accuracy' => 9.0,
            'client_stamped' => 0,
            'photo' => $this->createRealImageUpload('jpeg', 'hrd-out.jpg'),
        ])
            ->assertOk()
            ->assertJsonPath('data.clock_out_at', '22:15:00')
            ->assertJsonPath('data.clock_out_office_name', 'Kantor Pusat GayuhNet')
            ->assertJsonPath('data.distance_out_meters', 0);

        $attendance = Attendance::query()->where('user_id', $hrd->id)->firstOrFail();
        $this->assertSame('22:15:00', $attendance->clock_out_at->format('H:i:s'));
        $this->assertSame($office->id, $attendance->clock_out_office_id);
        $this->assertSame(0, $attendance->distance_out_meters);
        Storage::disk('local')->assertExists($attendance->photo_out_path);

        Http::assertSentCount(2);
        Http::assertSent(function (HttpClientRequest $req): bool {
            $caption = (string) $this->multipartField($req, 'caption');

            return str_contains($req->url(), 'bot888999:HRD_OUT_TOKEN/sendPhoto')
                && $this->multipartField($req, 'chat_id') === '-1008887776661'
                && $this->multipartField($req, 'message_thread_id') === '5'
                && str_contains($caption, 'ABSEN PULANG (CLOCK-OUT)')
                && str_contains($caption, 'Siti HRD')
                && str_contains($caption, 'Kantor Pusat GayuhNet (0m)');
        });

        Carbon::setTestNow();
    }

    public function test_dashboard_stat_cards_provide_accurate_lists_and_notification_bell_dropdown_is_active(): void
    {
        $office = OfficeLocation::factory()->create(['name' => 'Kantor Pusat']);
        $shift = Shift::factory()->create(['name' => 'Reguler']);

        $hrd = User::factory()->hrd()->create([
            'employee_code' => 'HRD-001',
            'name' => 'Siti HRD',
            'default_office_id' => $office->id,
        ]);
        $empPresent = User::factory()->create(['employee_code' => 'EMP-001', 'name' => 'Andi Hadir', 'division' => 'Engineering', 'default_office_id' => $office->id]);
        $empField = User::factory()->create(['employee_code' => 'EMP-002', 'name' => 'Hendra Lapangan', 'division' => 'Sales', 'is_flexible_location' => true, 'default_office_id' => $office->id]);
        $empLate = User::factory()->create(['employee_code' => 'EMP-003', 'name' => 'Dewi Telat', 'division' => 'Finance', 'default_office_id' => $office->id]);
        $empLeave = User::factory()->create(['employee_code' => 'EMP-004', 'name' => 'Raka Cuti', 'division' => 'NOC', 'default_office_id' => $office->id]);
        $empMissing = User::factory()->create(['employee_code' => 'EMP-005', 'name' => 'Budi BelumAbsen', 'division' => 'Engineering', 'default_office_id' => $office->id]);

        Carbon::setTestNow(Carbon::create(2026, 12, 8, 10, 0, 0, 'Asia/Jakarta'));

        Attendance::factory()->create([
            'user_id' => $empPresent->id,
            'office_id' => $office->id,
            'shift_id' => $shift->id,
            'work_date' => '2026-12-08',
            'clock_in_at' => Carbon::create(2026, 12, 8, 7, 55, 0, 'Asia/Jakarta'),
            'clock_out_at' => null,
            'status' => AttendanceStatus::Present,
            'late_minutes' => 0,
        ]);

        Attendance::factory()->create([
            'user_id' => $empField->id,
            'office_id' => $office->id,
            'shift_id' => $shift->id,
            'work_date' => '2026-12-08',
            'clock_in_at' => Carbon::create(2026, 12, 8, 8, 5, 0, 'Asia/Jakarta'),
            'status' => AttendanceStatus::FieldDuty,
            'late_minutes' => 0,
        ]);

        Attendance::factory()->create([
            'user_id' => $empLate->id,
            'office_id' => $office->id,
            'shift_id' => $shift->id,
            'work_date' => '2026-12-08',
            'clock_in_at' => Carbon::create(2026, 12, 8, 8, 35, 0, 'Asia/Jakarta'),
            'status' => AttendanceStatus::Late,
            'late_minutes' => 20,
            'is_flagged' => true,
            'flag_reason' => 'Indikasi titip absen (perangkat sama)',
        ]);

        LeaveRequest::factory()->create([
            'user_id' => $empLeave->id,
            'type' => LeaveType::Cuti,
            'status' => LeaveStatus::Approved,
            'start_date' => '2026-12-08',
            'end_date' => '2026-12-09',
            'reason' => 'Acara keluarga di luar kota',
        ]);

        LeaveRequest::factory()->create([
            'user_id' => $empMissing->id,
            'type' => LeaveType::Izin,
            'status' => LeaveStatus::Pending,
            'start_date' => '2026-12-10',
            'end_date' => '2026-12-10',
            'reason' => 'Keperluan administrasi bank',
        ]);

        $response = $this->actingAs($hrd)->get(route('admin.dashboard', ['date' => '2026-12-08']));
        $response->assertOk()
            ->assertSee("openStatModal('present')", false)
            ->assertSee("openStatModal('late')", false)
            ->assertSee("openStatModal('on_leave')", false)
            ->assertSee("openStatModal('not_checked_in')", false)
            ->assertSee('topbar-notification-panel', false)
            ->assertSee('Tandai Dibaca')
            ->assertSee('Budi BelumAbsen mengajukan Izin')
            ->assertSee('Anomali absensi: Dewi Telat');

        // Clicking each of the 4 stat cards hits /admin/dashboard/stat-details and returns exact employee lists
        $this->actingAs($hrd)->getJson(route('admin.dashboard.stat-details', ['date' => '2026-12-08', 'category' => 'present']))
            ->assertOk()
            ->assertJsonPath('count', 2)
            ->assertJsonFragment(['name' => 'Andi Hadir'])
            ->assertJsonFragment(['name' => 'Hendra Lapangan']);

        $this->actingAs($hrd)->getJson(route('admin.dashboard.stat-details', ['date' => '2026-12-08', 'category' => 'late']))
            ->assertOk()
            ->assertJsonPath('count', 1)
            ->assertJsonFragment(['name' => 'Dewi Telat', 'badge' => '+20 mnt']);

        $this->actingAs($hrd)->getJson(route('admin.dashboard.stat-details', ['date' => '2026-12-08', 'category' => 'on_leave']))
            ->assertOk()
            ->assertJsonPath('count', 1)
            ->assertJsonFragment(['name' => 'Raka Cuti', 'badge' => 'Cuti']);

        $this->actingAs($hrd)->getJson(route('admin.dashboard.stat-details', ['date' => '2026-12-08', 'category' => 'not_checked_in']))
            ->assertOk()
            ->assertJsonPath('count', 2)
            ->assertJsonFragment(['name' => 'Budi BelumAbsen']);

        // Filtering dashboard table via status=present_all returns both Present and FieldDuty (excluding Late)
        $this->actingAs($hrd)->get(route('admin.dashboard', ['date' => '2026-12-08', 'status' => 'present_all']))
            ->assertOk()
            ->assertViewHas('monitoredAttendances', function ($paginator) use ($empPresent, $empField, $empLate): bool {
                $ids = collect($paginator->items())->pluck('user_id')->all();

                return in_array($empPresent->id, $ids, true)
                    && in_array($empField->id, $ids, true)
                    && ! in_array($empLate->id, $ids, true);
            });

        // Employee portal also renders the interactive notification bell panel
        $this->actingAs($empPresent)->get(route('employee.dashboard'))
            ->assertOk()
            ->assertSee('topbar-notification-panel', false)
            ->assertSee('Sesi Kerja Sedang Berlangsung');

        Carbon::setTestNow();
    }

    public function test_employee_with_two_locations_can_clock_in_at_office_1_and_clock_out_at_office_2_while_outside_both_is_rejected(): void
    {
        Storage::fake('local');

        $office1 = OfficeLocation::factory()->create([
            'name' => 'Kantor Pusat Jakarta',
            'latitude' => -6.18648600,
            'longitude' => 106.82299500,
            'radius_meters' => 150,
            'is_active' => true,
        ]);

        $office2 = OfficeLocation::factory()->create([
            'name' => 'Kantor Cabang Bekasi',
            'latitude' => -6.23827000,
            'longitude' => 106.97557300,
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

        $admin = User::factory()->admin()->create(['default_office_id' => $office1->id]);

        // Admin creates an employee assigned to TWO geofence locations
        $this->actingAs($admin)->post(route('admin.employees.store'), [
            'employee_code' => 'EMP-DUAL',
            'name' => 'Fajar MultiLokasi',
            'email' => 'fajar.dual@absensi.test',
            'password' => 'secret123',
            'role' => UserRole::Employee->value,
            'division' => 'Engineering',
            'base_salary' => 6000000,
            'default_office_id' => $office1->id,
            'secondary_office_id' => $office2->id,
            'is_flexible_location' => false,
            'is_active' => true,
        ])->assertRedirect(route('admin.employees.index'));

        $dualEmployee = User::query()->where('employee_code', 'EMP-DUAL')->firstOrFail();
        $this->assertSame($office1->id, $dualEmployee->default_office_id);
        $this->assertSame($office2->id, $dualEmployee->secondary_office_id);

        // Single-location employee for contrast
        $singleEmployee = User::factory()->create([
            'employee_code' => 'EMP-SINGLE',
            'division' => 'Engineering',
            'default_office_id' => $office1->id,
            'secondary_office_id' => null,
        ]);

        ShiftSchedule::factory()->create(['user_id' => $dualEmployee->id, 'shift_id' => $reguler->id, 'work_date' => '2026-12-08']);
        ShiftSchedule::factory()->create(['user_id' => $singleEmployee->id, 'shift_id' => $reguler->id, 'work_date' => '2026-12-08']);

        $engGroup = TelegramGroup::query()->create([
            'name' => 'Grup Engineering',
            'telegram_chat_id' => '-1003332221110',
            'is_active' => true,
        ]);
        $engGroup->syncDivisions(['Engineering']);

        config()->set('services.telegram.enabled', true);
        config()->set('services.telegram.bot_token', '555444:DUAL_TOKEN');
        config()->set('services.telegram.chat_id', '');
        config()->set('services.telegram.use_queue', false);

        Http::fake([
            'https://api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 201]], 200),
        ]);

        // Attendance page shows both locations for the 2-location employee
        Carbon::setTestNow(Carbon::create(2026, 12, 8, 7, 55, 0, 'Asia/Jakarta'));
        $this->actingAs($dualEmployee)->get(route('employee.attendance.index'))
            ->assertOk()
            ->assertSee('Kantor Pusat Jakarta')
            ->assertSee('Kantor Cabang Bekasi')
            ->assertSee('Lokasi 1 (Utama)')
            ->assertSee('Lokasi 2');

        // Clock-In at Location 1 (Jakarta) succeeds
        $this->actingAs($dualEmployee)->postJson(route('employee.attendance.clock-in'), [
            'latitude' => -6.18648600,
            'longitude' => 106.82299500,
            'accuracy' => 8.0,
            'client_stamped' => 1,
            'photo' => $this->createRealImageUpload('jpeg', 'dual-in.jpg'),
        ])
            ->assertCreated()
            ->assertJsonPath('data.office_name', 'Kantor Pusat Jakarta')
            ->assertJsonPath('data.distance_in_meters', 0);

        // Single-location employee CANNOT clock in at Location 2 (Bekasi)
        $this->actingAs($singleEmployee)->postJson(route('employee.attendance.clock-in'), [
            'latitude' => -6.23827000,
            'longitude' => 106.97557300,
            'accuracy' => 8.0,
            'client_stamped' => 1,
            'photo' => $this->createRealImageUpload('jpeg', 'single-reject.jpg'),
        ])->assertUnprocessable()->assertJsonValidationErrors(['location']);

        // Dual-location employee CANNOT clock out at a random 3rd coordinate outside BOTH Location 1 and Location 2
        Carbon::setTestNow(Carbon::create(2026, 12, 8, 17, 5, 0, 'Asia/Jakarta'));
        $this->actingAs($dualEmployee)->postJson(route('employee.attendance.clock-out'), [
            'latitude' => -6.30000000,
            'longitude' => 106.70000000,
            'accuracy' => 8.0,
            'client_stamped' => 1,
            'photo' => $this->createRealImageUpload('jpeg', 'dual-far.jpg'),
        ])->assertUnprocessable()->assertJsonValidationErrors(['location']);

        // Dual-location employee CAN clock out at Location 2 (Bekasi)!
        $this->actingAs($dualEmployee)->postJson(route('employee.attendance.clock-out'), [
            'latitude' => -6.23827000,
            'longitude' => 106.97557300,
            'accuracy' => 9.0,
            'client_stamped' => 1,
            'photo' => $this->createRealImageUpload('jpeg', 'dual-out.jpg'),
        ])
            ->assertOk()
            ->assertJsonPath('data.clock_in_office_name', 'Kantor Pusat Jakarta')
            ->assertJsonPath('data.clock_out_office_name', 'Kantor Cabang Bekasi')
            ->assertJsonPath('data.distance_out_meters', 0);

        $attendance = Attendance::query()->with(['office', 'clockOutOffice', 'shift', 'user', 'penalties'])
            ->where('user_id', $dualEmployee->id)
            ->firstOrFail();

        $this->assertSame($office1->id, $attendance->office_id);
        $this->assertSame($office2->id, $attendance->clock_out_office_id);
        $this->assertSame(0, $attendance->distance_out_meters);

        // Telegram clock-out notification reports both Lokasi Pulang (Bekasi) and Lokasi Masuk (Jakarta)
        Http::assertSent(function (HttpClientRequest $req): bool {
            $caption = (string) $this->multipartField($req, 'caption');

            return str_contains($req->url(), '/sendPhoto')
                && str_contains($caption, 'ABSEN PULANG (CLOCK-OUT)')
                && str_contains($caption, 'Lokasi Pulang:</b> Kantor Cabang Bekasi (0m)')
                && str_contains($caption, 'Lokasi Masuk:</b> Kantor Pusat Jakarta');
        });

        // Excel detail row records Lokasi Pulang cleanly
        $reportService = app(AttendanceReportService::class);
        $sheet = new AttendanceDailyDetailSheet(
            $reportService->detailQuery(
                CarbonImmutable::parse('2026-12-08', 'Asia/Jakarta'),
                CarbonImmutable::parse('2026-12-08', 'Asia/Jakarta')
            )
        );
        $mappedRow = $sheet->map($attendance);
        $this->assertContains('Lokasi Pulang', $sheet->headings());
        $this->assertSame('Kantor Cabang Bekasi', $mappedRow[11]);

        Carbon::setTestNow();
    }

    private function createRealImageUpload(string $format, string $filename): UploadedFile
    {
        $img = imagecreatetruecolor(160, 120);
        $bg = imagecolorallocate($img, 45, 54, 82);
        imagefilledrectangle($img, 0, 0, 160, 120, $bg);

        ob_start();
        if ($format === 'webp') {
            imagewebp($img, null, 80);
            $mime = 'image/webp';
        } else {
            imagejpeg($img, null, 85);
            $mime = 'image/jpeg';
        }
        $bytes = (string) ob_get_clean();
        imagedestroy($img);

        return UploadedFile::fake()->createWithContent($filename, $bytes)->mimeType($mime);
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
