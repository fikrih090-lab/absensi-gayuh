<?php

namespace Tests\Feature;

use App\Enums\AttendanceStatus;
use App\Enums\PenaltyRuleType;
use App\Enums\UserRole;
use App\Exports\AttendanceDailyDetailSheet;
use App\Models\Attendance;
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

class MidnightCheckpointTest extends TestCase
{
    use RefreshDatabase;

    public function test_noc_night_shift_full_4_step_cycle_records_checkpoints_sends_telegram_photos_and_renders_media_and_reports(): void
    {
        Storage::fake('local');
        ['office' => $office, 'malam' => $malam] = $this->seedOfficeAndShifts();

        $nocGroup = TelegramGroup::query()->create([
            'name' => 'Grup NOC Shift Malam',
            'telegram_chat_id' => '-1009998887771',
            'telegram_message_thread_id' => '12',
            'is_active' => true,
        ]);
        $nocGroup->syncDivisions(['NOC']);

        $nocUser = User::factory()->create([
            'name' => 'Raka NOC',
            'employee_code' => 'NOC-201',
            'division' => 'NOC',
            'default_office_id' => $office->id,
        ]);

        $otherEmployee = User::factory()->create([
            'name' => 'Budi Lain',
            'employee_code' => 'ENG-202',
            'division' => 'Engineering',
            'default_office_id' => $office->id,
        ]);

        $hrd = User::factory()->hrd()->create([
            'name' => 'Siti HRD',
            'employee_code' => 'HRD-001',
            'default_office_id' => $office->id,
        ]);

        config()->set('services.telegram.enabled', true);
        config()->set('services.telegram.bot_token', '999000:NIGHT_TOKEN');
        config()->set('services.telegram.chat_id', '');
        config()->set('services.telegram.use_queue', false);

        Http::fake([
            'https://api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 10]], 200),
        ]);

        // Step 1: Clock-In Shift Malam at 22:00 WIB
        Carbon::setTestNow(Carbon::create(2026, 12, 8, 22, 0, 0, 'Asia/Jakarta'));
        $clockInResponse = $this->actingAs($nocUser)->postJson(route('employee.attendance.clock-in'), [
            'latitude' => -6.18648600,
            'longitude' => 106.82299500,
            'accuracy' => 8.0,
            'shift_id' => $malam->id,
            'client_stamped' => 1,
            'photo' => $this->createRealImageUpload('jpeg', 'noc-in.jpg'),
        ])->assertCreated();

        $clockInResponse
            ->assertJsonPath('data.midnight_checkpoints.eligible', true)
            ->assertJsonPath('data.midnight_checkpoints.slots.1.target_time', '03:00')
            ->assertJsonPath('data.midnight_checkpoints.slots.2.target_time', '06:00');

        // Verify attendance UI renders midnight checkpoint cards for NOC Night Shift
        $this->actingAs($nocUser)->get(route('employee.attendance.index'))
            ->assertOk()
            ->assertSee('Absen Tengah Malam 1')
            ->assertSee('Absen Tengah Malam 2')
            ->assertSee('03:00')
            ->assertSee('06:00');

        // Step 2: Absen Tengah Malam 1 at 03:00 WIB (next day)
        Carbon::setTestNow(Carbon::create(2026, 12, 9, 3, 0, 0, 'Asia/Jakarta'));
        $this->actingAs($nocUser)->postJson(route('employee.attendance.midnight-check'), [
            'slot' => 1,
            'latitude' => -6.18648600,
            'longitude' => 106.82299500,
            'accuracy' => 9.0,
            'client_stamped' => 1,
            'photo' => $this->createRealImageUpload('jpeg', 'noc-tm1.jpg'),
        ])
            ->assertCreated()
            ->assertJsonPath('data.slot', 1)
            ->assertJsonPath('data.target_time', '03:00')
            ->assertJsonPath('data.late_minutes', 0)
            ->assertJsonPath('data.penalty_amount', 0);

        // Step 3: Absen Tengah Malam 2 at 06:00 WIB
        Carbon::setTestNow(Carbon::create(2026, 12, 9, 6, 0, 0, 'Asia/Jakarta'));
        $this->actingAs($nocUser)->postJson(route('employee.attendance.midnight-check'), [
            'slot' => 2,
            'latitude' => -6.18648600,
            'longitude' => 106.82299500,
            'accuracy' => 9.0,
            'client_stamped' => 1,
            'photo' => $this->createRealImageUpload('jpeg', 'noc-tm2.jpg'),
        ])
            ->assertCreated()
            ->assertJsonPath('data.slot', 2)
            ->assertJsonPath('data.target_time', '06:00')
            ->assertJsonPath('data.late_minutes', 0)
            ->assertJsonPath('data.penalty_amount', 0);

        // Step 4: Clock-Out at 06:05 WIB
        Carbon::setTestNow(Carbon::create(2026, 12, 9, 6, 5, 0, 'Asia/Jakarta'));
        $this->actingAs($nocUser)->postJson(route('employee.attendance.clock-out'), [
            'latitude' => -6.18648600,
            'longitude' => 106.82299500,
            'accuracy' => 8.5,
            'client_stamped' => 1,
            'photo' => $this->createRealImageUpload('jpeg', 'noc-out.jpg'),
        ])->assertOk();

        $attendance = Attendance::query()->with(['user', 'shift', 'office', 'penalties'])->where('user_id', $nocUser->id)->firstOrFail();

        $this->assertSame('22:00:00', $attendance->clock_in_at->format('H:i:s'));
        $this->assertSame('03:00:00', $attendance->midnight_check_1_at->format('H:i:s'));
        $this->assertSame('06:00:00', $attendance->midnight_check_2_at->format('H:i:s'));
        $this->assertSame('06:05:00', $attendance->clock_out_at->format('H:i:s'));
        $this->assertSame(1, $attendance->clock_in_count);
        $this->assertSame(4, $attendance->completedNightStepsCount());
        $this->assertSame('4/4 Lengkap', $attendance->midnightCompletionLabel());
        $this->assertSame(0, AttendancePenalty::query()->where('user_id', $nocUser->id)->count());

        // Telegram sendPhoto was dispatched for all 4 events with clear checkpoint labels
        Http::assertSentCount(4);
        Http::assertSent(function (HttpClientRequest $req): bool {
            $caption = (string) $this->multipartField($req, 'caption');

            return str_contains($req->url(), '/sendPhoto')
                && $this->multipartField($req, 'chat_id') === '-1009998887771'
                && $this->multipartField($req, 'message_thread_id') === '12'
                && str_contains($caption, 'ABSEN TENGAH MALAM 1 (03:00 WIB)')
                && str_contains($caption, 'Tercatat (Shift Malam, Bebas Telat & Denda)');
        });
        Http::assertSent(function (HttpClientRequest $req): bool {
            $caption = (string) $this->multipartField($req, 'caption');

            return str_contains($req->url(), '/sendPhoto')
                && str_contains($caption, 'ABSEN TENGAH MALAM 2 (06:00 WIB)')
                && str_contains($caption, 'Tercatat (Shift Malam, Bebas Telat & Denda)');
        });

        // Authenticated MediaController serves midnight checkpoint photos to owner and HRD, blocks other users
        $this->actingAs($nocUser)->get(route('media.attendance', ['attendance' => $attendance, 'type' => 'midnight_1']))->assertOk();
        $this->actingAs($hrd)->get(route('media.attendance', ['attendance' => $attendance, 'type' => 'midnight_2']))->assertOk();
        $this->actingAs($otherEmployee)->get(route('media.attendance', ['attendance' => $attendance, 'type' => 'midnight_1']))->assertForbidden();

        // Admin Dashboard, Employee History, Admin Reports, Excel detail row, and PDF view display checkpoint details
        $this->actingAs($hrd)->get(route('admin.dashboard', ['date' => '2026-12-08']))
            ->assertOk()
            ->assertSee('TM1: 03:00')
            ->assertSee('TM2: 06:00')
            ->assertSee('4/4 Lengkap');

        $this->actingAs($nocUser)->get(route('employee.attendance.history', ['month' => '2026-12']))
            ->assertOk()
            ->assertSee('TM1: 03:00')
            ->assertSee('TM2: 06:00')
            ->assertSee('4/4 Lengkap');

        $this->actingAs($hrd)->get(route('admin.reports.index', ['start_date' => '2026-12-08', 'end_date' => '2026-12-08']))
            ->assertOk()
            ->assertSee('Tengah Malam 1')
            ->assertSee('Tengah Malam 2')
            ->assertSee('03:00')
            ->assertSee('06:00')
            ->assertSee('4/4 Lengkap');

        $reportService = app(AttendanceReportService::class);
        $detailQuery = $reportService->detailQuery(
            CarbonImmutable::parse('2026-12-08', 'Asia/Jakarta'),
            CarbonImmutable::parse('2026-12-08', 'Asia/Jakarta')
        );
        $sheet = new AttendanceDailyDetailSheet($detailQuery);
        $mappedRow = $sheet->map($attendance);

        $this->assertContains('Tengah Malam 1 (WIB)', $sheet->headings());
        $this->assertContains('Tengah Malam 2 (WIB)', $sheet->headings());
        $this->assertContains('Kelengkapan Shift Malam', $sheet->headings());
        $this->assertStringContainsString('03:00:00 (Tercatat, Bebas Telat)', (string) $mappedRow[7]);
        $this->assertStringContainsString('06:00:00 (Tercatat, Bebas Telat)', (string) $mappedRow[8]);
        $this->assertSame('4/4 Lengkap', $mappedRow[9]);

        Carbon::setTestNow();
    }

    public function test_helpdesk_case_insensitive_late_checkpoints_incur_zero_penalty_while_late_clock_in_still_triggers_penalty(): void
    {
        Storage::fake('local');
        ['office' => $office, 'malam' => $malam] = $this->seedOfficeAndShifts();

        PenaltyRule::query()->create([
            'code' => 'late_night_tier',
            'name' => 'Telat Masuk 1-60 Menit',
            'rule_type' => PenaltyRuleType::LateTiered,
            'min_late_minutes' => 1,
            'max_late_minutes' => 60,
            'amount' => 25000,
            'leave_deduction_days' => 0,
            'is_active' => true,
        ]);

        $helpdeskGroup = TelegramGroup::query()->create([
            'name' => 'Grup Helpdesk',
            'telegram_chat_id' => '-1007776665552',
            'is_active' => true,
        ]);
        $helpdeskGroup->syncDivisions(['Helpdesk']);

        // Intentionally mixed case "HelpDesk" to verify case-insensitive matching
        $helpdeskUser = User::factory()->create([
            'name' => 'Dina Helpdesk',
            'employee_code' => 'HLP-301',
            'division' => 'HelpDesk',
            'default_office_id' => $office->id,
        ]);

        config()->set('services.telegram.enabled', true);
        config()->set('services.telegram.bot_token', '999000:HLP_TOKEN');
        config()->set('services.telegram.chat_id', '');
        config()->set('services.telegram.use_queue', false);

        Http::fake([
            'https://api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 20]], 200),
        ]);

        // Late Clock-In at 22:30 WIB (shift starts 22:00 + 15m tolerance => 15m late => Rp 25.000 penalty)
        Carbon::setTestNow(Carbon::create(2026, 12, 8, 22, 30, 0, 'Asia/Jakarta'));
        $this->actingAs($helpdeskUser)->postJson(route('employee.attendance.clock-in'), [
            'latitude' => -6.18648600,
            'longitude' => 106.82299500,
            'accuracy' => 10.0,
            'shift_id' => $malam->id,
            'client_stamped' => 1,
            'photo' => $this->createRealImageUpload('jpeg', 'hlp-in.jpg'),
        ])
            ->assertCreated()
            ->assertJsonPath('data.status', AttendanceStatus::Late->value)
            ->assertJsonPath('data.late_minutes', 15)
            ->assertJsonPath('data.midnight_checkpoints.slots.1.target_time', '04:00')
            ->assertJsonPath('data.midnight_checkpoints.slots.2.target_time', '07:00');

        $this->assertSame(1, AttendancePenalty::query()->where('user_id', $helpdeskUser->id)->count());
        $this->assertSame(25000.0, (float) AttendancePenalty::query()->where('user_id', $helpdeskUser->id)->sum('amount'));

        // Checkpoint 1 at 04:18 WIB (< 12:00 Night Shift => NO late label, late_minutes = 0, ZERO penalty)
        Carbon::setTestNow(Carbon::create(2026, 12, 9, 4, 18, 0, 'Asia/Jakarta'));
        $this->actingAs($helpdeskUser)->postJson(route('employee.attendance.midnight-check'), [
            'slot' => 1,
            'latitude' => -6.18648600,
            'longitude' => 106.82299500,
            'accuracy' => 10.0,
            'client_stamped' => 1,
            'photo' => $this->createRealImageUpload('jpeg', 'hlp-tm1.jpg'),
        ])
            ->assertCreated()
            ->assertJsonPath('data.slot', 1)
            ->assertJsonPath('data.target_time', '04:00')
            ->assertJsonPath('data.is_late', false)
            ->assertJsonPath('data.late_minutes', 0)
            ->assertJsonPath('data.penalty_amount', 0);

        // Checkpoint 2 at 07:12 WIB (< 12:00 Night Shift => NO late label, late_minutes = 0, ZERO penalty)
        Carbon::setTestNow(Carbon::create(2026, 12, 9, 7, 12, 0, 'Asia/Jakarta'));
        $this->actingAs($helpdeskUser)->postJson(route('employee.attendance.midnight-check'), [
            'slot' => 2,
            'latitude' => -6.18648600,
            'longitude' => 106.82299500,
            'accuracy' => 10.0,
            'client_stamped' => 1,
            'photo' => $this->createRealImageUpload('jpeg', 'hlp-tm2.jpg'),
        ])
            ->assertCreated()
            ->assertJsonPath('data.slot', 2)
            ->assertJsonPath('data.target_time', '07:00')
            ->assertJsonPath('data.is_late', false)
            ->assertJsonPath('data.late_minutes', 0)
            ->assertJsonPath('data.penalty_amount', 0);

        $attendance = Attendance::query()->where('user_id', $helpdeskUser->id)->firstOrFail();

        // Primary clock-in record and penalty remain untouched; NO additional penalties created
        $this->assertSame('22:30:00', $attendance->clock_in_at->format('H:i:s'));
        $this->assertSame(15, $attendance->late_minutes);
        $this->assertSame(1, $attendance->clock_in_count);
        $this->assertSame($malam->id, $attendance->shift_id);
        $this->assertSame(0, $attendance->midnight_check_1_late_minutes);
        $this->assertSame(0, $attendance->midnight_check_2_late_minutes);
        $this->assertSame(1, AttendancePenalty::query()->where('user_id', $helpdeskUser->id)->count());
        $this->assertSame(25000.0, (float) AttendancePenalty::query()->where('user_id', $helpdeskUser->id)->sum('amount'));

        Http::assertSent(function (HttpClientRequest $req): bool {
            $caption = (string) $this->multipartField($req, 'caption');

            return str_contains($req->url(), '/sendPhoto')
                && str_contains($caption, 'ABSEN TENGAH MALAM 1 (04:00 WIB)')
                && str_contains($caption, 'Tercatat (Shift Malam, Bebas Telat & Denda)')
                && ! str_contains($caption, 'Terlambat');
        });
        Http::assertSent(function (HttpClientRequest $req): bool {
            $caption = (string) $this->multipartField($req, 'caption');

            return str_contains($req->url(), '/sendPhoto')
                && str_contains($caption, 'ABSEN TENGAH MALAM 2 (07:00 WIB)')
                && str_contains($caption, 'Tercatat (Shift Malam, Bebas Telat & Denda)')
                && ! str_contains($caption, 'Terlambat');
        });

        Carbon::setTestNow();
    }

    public function test_midnight_checkpoint_enforces_time_window_geofence_duplicate_and_closed_session_guards(): void
    {
        Storage::fake('local');
        ['office' => $office, 'malam' => $malam] = $this->seedOfficeAndShifts();

        $nocUser = User::factory()->create([
            'division' => 'NOC',
            'default_office_id' => $office->id,
        ]);

        // Clock-In at 22:00 WIB
        Carbon::setTestNow(Carbon::create(2026, 12, 8, 22, 0, 0, 'Asia/Jakarta'));
        $this->actingAs($nocUser)->postJson(route('employee.attendance.clock-in'), [
            'latitude' => -6.18648600,
            'longitude' => 106.82299500,
            'accuracy' => 10.0,
            'shift_id' => $malam->id,
            'client_stamped' => 1,
            'photo' => $this->createRealImageUpload('jpeg', 'guard-in.jpg'),
        ])->assertCreated();

        // Too early (22:15 WIB; NOC Checkpoint 1 opens at 02:00 WIB)
        Carbon::setTestNow(Carbon::create(2026, 12, 8, 22, 15, 0, 'Asia/Jakarta'));
        $this->actingAs($nocUser)->postJson(route('employee.attendance.midnight-check'), [
            'slot' => 1,
            'latitude' => -6.18648600,
            'longitude' => 106.82299500,
            'accuracy' => 10.0,
            'client_stamped' => 1,
            'photo' => $this->createRealImageUpload('jpeg', 'guard-early.jpg'),
        ])->assertUnprocessable()->assertJsonValidationErrors(['attendance']);

        // Outside geofence at 03:00 WIB
        Carbon::setTestNow(Carbon::create(2026, 12, 9, 3, 0, 0, 'Asia/Jakarta'));
        $this->actingAs($nocUser)->postJson(route('employee.attendance.midnight-check'), [
            'slot' => 1,
            'latitude' => -6.25000000,
            'longitude' => 106.90000000,
            'accuracy' => 10.0,
            'client_stamped' => 1,
            'photo' => $this->createRealImageUpload('jpeg', 'guard-far.jpg'),
        ])->assertUnprocessable()->assertJsonValidationErrors(['location']);

        // Valid Checkpoint 1 at 03:00 WIB
        $this->actingAs($nocUser)->postJson(route('employee.attendance.midnight-check'), [
            'slot' => 1,
            'latitude' => -6.18648600,
            'longitude' => 106.82299500,
            'accuracy' => 10.0,
            'client_stamped' => 1,
            'photo' => $this->createRealImageUpload('jpeg', 'guard-tm1.jpg'),
        ])->assertCreated();

        // Duplicate Checkpoint 1 rejected
        Carbon::setTestNow(Carbon::create(2026, 12, 9, 3, 5, 0, 'Asia/Jakarta'));
        $this->actingAs($nocUser)->postJson(route('employee.attendance.midnight-check'), [
            'slot' => 1,
            'latitude' => -6.18648600,
            'longitude' => 106.82299500,
            'accuracy' => 10.0,
            'client_stamped' => 1,
            'photo' => $this->createRealImageUpload('jpeg', 'guard-tm1-dup.jpg'),
        ])->assertUnprocessable()->assertJsonValidationErrors(['attendance']);

        // Clock-out at 06:05 WIB, then attempting Checkpoint 2 is rejected
        Carbon::setTestNow(Carbon::create(2026, 12, 9, 6, 5, 0, 'Asia/Jakarta'));
        $this->actingAs($nocUser)->postJson(route('employee.attendance.clock-out'), [
            'latitude' => -6.18648600,
            'longitude' => 106.82299500,
            'accuracy' => 10.0,
            'client_stamped' => 1,
            'photo' => $this->createRealImageUpload('jpeg', 'guard-out.jpg'),
        ])->assertOk();

        $this->actingAs($nocUser)->postJson(route('employee.attendance.midnight-check'), [
            'slot' => 2,
            'latitude' => -6.18648600,
            'longitude' => 106.82299500,
            'accuracy' => 10.0,
            'client_stamped' => 1,
            'photo' => $this->createRealImageUpload('jpeg', 'guard-tm2-closed.jpg'),
        ])->assertUnprocessable()->assertJsonValidationErrors(['attendance']);

        Carbon::setTestNow();
    }

    public function test_non_noc_helpdesk_divisions_and_non_night_shifts_are_excluded_from_midnight_checkpoints(): void
    {
        Storage::fake('local');
        ['office' => $office, 'pagi' => $pagi, 'malam' => $malam] = $this->seedOfficeAndShifts();

        // 1. Admin division on Shift Malam (even though Admin has dynamic shift rotation, midnight checkpoints are strictly NOC & Helpdesk)
        $adminDivUser = User::factory()->create([
            'role' => UserRole::Employee,
            'division' => 'Admin',
            'default_office_id' => $office->id,
        ]);

        // 2. Engineering division on Shift Malam
        $engineeringUser = User::factory()->create([
            'role' => UserRole::Employee,
            'division' => 'Engineering',
            'default_office_id' => $office->id,
        ]);
        ShiftSchedule::factory()->create([
            'user_id' => $engineeringUser->id,
            'shift_id' => $malam->id,
            'work_date' => '2026-12-08',
        ]);

        Carbon::setTestNow(Carbon::create(2026, 12, 8, 22, 0, 0, 'Asia/Jakarta'));

        $this->actingAs($adminDivUser)->postJson(route('employee.attendance.clock-in'), [
            'latitude' => -6.18648600,
            'longitude' => 106.82299500,
            'accuracy' => 10.0,
            'shift_id' => $malam->id,
            'client_stamped' => 1,
            'photo' => $this->createRealImageUpload('jpeg', 'admin-in.jpg'),
        ])->assertCreated()->assertJsonPath('data.midnight_checkpoints', null);

        $this->actingAs($engineeringUser)->postJson(route('employee.attendance.clock-in'), [
            'latitude' => -6.18648600,
            'longitude' => 106.82299500,
            'accuracy' => 10.0,
            'client_stamped' => 1,
            'photo' => $this->createRealImageUpload('jpeg', 'eng-in.jpg'),
        ])->assertCreated()->assertJsonPath('data.midnight_checkpoints', null);

        Carbon::setTestNow(Carbon::create(2026, 12, 9, 3, 0, 0, 'Asia/Jakarta'));

        $this->actingAs($adminDivUser)->postJson(route('employee.attendance.midnight-check'), [
            'slot' => 1,
            'latitude' => -6.18648600,
            'longitude' => 106.82299500,
            'accuracy' => 10.0,
            'client_stamped' => 1,
            'photo' => $this->createRealImageUpload('jpeg', 'admin-tm1.jpg'),
        ])->assertUnprocessable()->assertJsonValidationErrors(['attendance']);

        $this->actingAs($engineeringUser)->postJson(route('employee.attendance.midnight-check'), [
            'slot' => 1,
            'latitude' => -6.18648600,
            'longitude' => 106.82299500,
            'accuracy' => 10.0,
            'client_stamped' => 1,
            'photo' => $this->createRealImageUpload('jpeg', 'eng-tm1.jpg'),
        ])->assertUnprocessable()->assertJsonValidationErrors(['attendance']);

        // 3. NOC user working Shift Pagi (non-night shift) is also excluded
        $nocPagiUser = User::factory()->create([
            'division' => 'NOC',
            'default_office_id' => $office->id,
        ]);

        Carbon::setTestNow(Carbon::create(2026, 12, 9, 7, 0, 0, 'Asia/Jakarta'));
        $this->actingAs($nocPagiUser)->postJson(route('employee.attendance.clock-in'), [
            'latitude' => -6.18648600,
            'longitude' => 106.82299500,
            'accuracy' => 10.0,
            'shift_id' => $pagi->id,
            'client_stamped' => 1,
            'photo' => $this->createRealImageUpload('jpeg', 'noc-pagi-in.jpg'),
        ])->assertCreated()->assertJsonPath('data.midnight_checkpoints', null);

        Carbon::setTestNow(Carbon::create(2026, 12, 9, 10, 0, 0, 'Asia/Jakarta'));
        $this->actingAs($nocPagiUser)->postJson(route('employee.attendance.midnight-check'), [
            'slot' => 1,
            'latitude' => -6.18648600,
            'longitude' => 106.82299500,
            'accuracy' => 10.0,
            'client_stamped' => 1,
            'photo' => $this->createRealImageUpload('jpeg', 'noc-pagi-tm1.jpg'),
        ])->assertUnprocessable()->assertJsonValidationErrors(['attendance']);

        Carbon::setTestNow();
    }

    public function test_multiple_noc_and_helpdesk_accounts_with_division_variations_all_get_penalty_free_midnight_checkpoints(): void
    {
        Storage::fake('local');
        ['office' => $office1, 'pagi' => $pagi, 'malam' => $malam] = $this->seedOfficeAndShifts();

        $office2 = OfficeLocation::factory()->create([
            'name' => 'Kantor Cabang NOC',
            'latitude' => -6.23827000,
            'longitude' => 106.97557300,
            'radius_meters' => 150,
            'is_active' => true,
        ]);

        PenaltyRule::query()->create([
            'code' => 'late_multi_account',
            'name' => 'Telat Masuk 1-60 Menit',
            'rule_type' => PenaltyRuleType::LateTiered,
            'min_late_minutes' => 1,
            'max_late_minutes' => 60,
            'amount' => 20000,
            'leave_deduction_days' => 0,
            'is_active' => true,
        ]);

        $nocGroup = TelegramGroup::query()->create([
            'name' => 'Grup NOC Multi',
            'telegram_chat_id' => '-1001112223334',
            'is_active' => true,
        ]);
        $nocGroup->syncDivisions(['NOC', 'noc_2', 'NOC & Operasional']);

        $helpdeskGroup = TelegramGroup::query()->create([
            'name' => 'Grup Helpdesk Multi',
            'telegram_chat_id' => '-1005556667778',
            'is_active' => true,
        ]);
        $helpdeskGroup->syncDivisions(['Helpdesk', 'HelpDesk', 'Help-Desk 2']);

        config()->set('services.telegram.enabled', true);
        config()->set('services.telegram.bot_token', '777111:MULTI_TOKEN');
        config()->set('services.telegram.chat_id', '');
        config()->set('services.telegram.use_queue', false);

        Http::fake([
            'https://api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 301]], 200),
        ]);

        $accounts = [
            [
                'user' => User::factory()->create([
                    'employee_code' => 'NOC-A',
                    'name' => 'NOC Pertama',
                    'division' => 'NOC',
                    'default_office_id' => $office1->id,
                    'secondary_office_id' => $office2->id,
                ]),
                'targets' => [1 => '03:00', 2 => '06:00'],
                'tm1_time' => [3, 12],
                'tm2_time' => [6, 9],
                'clock_out_time' => [6, 15],
                'clock_out_coords' => [-6.23827000, 106.97557300], // Clock-out at Office 2!
                'late_clock_in' => false,
            ],
            [
                'user' => User::factory()->intern()->create([
                    'employee_code' => 'NOC-B',
                    'name' => 'NOC Kedua',
                    'division' => '  noc_2  ',
                    'default_office_id' => $office1->id,
                ]),
                'targets' => [1 => '03:00', 2 => '06:00'],
                'tm1_time' => [3, 15],
                'tm2_time' => [6, 5],
                'clock_out_time' => [6, 10],
                'clock_out_coords' => [-6.18648600, 106.82299500],
                'late_clock_in' => true,
            ],
            [
                'user' => User::factory()->create([
                    'employee_code' => 'HLP-A',
                    'name' => 'Helpdesk Pertama',
                    'division' => 'Helpdesk',
                    'default_office_id' => $office1->id,
                ]),
                'targets' => [1 => '04:00', 2 => '07:00'],
                'tm1_time' => [4, 14],
                'tm2_time' => [7, 8],
                'clock_out_time' => [7, 15],
                'clock_out_coords' => [-6.18648600, 106.82299500],
                'late_clock_in' => false,
            ],
            [
                'user' => User::factory()->create([
                    'employee_code' => 'HLP-B',
                    'name' => 'Helpdesk Kedua',
                    'division' => '  Help-Desk 2  ',
                    'default_office_id' => $office1->id,
                ]),
                'targets' => [1 => '04:00', 2 => '07:00'],
                'tm1_time' => [4, 20],
                'tm2_time' => [7, 11],
                'clock_out_time' => [7, 15],
                'clock_out_coords' => [-6.18648600, 106.82299500],
                'late_clock_in' => true,
            ],
        ];

        // Even during afternoon (15:00 WIB), every NOC & Helpdesk account sees the Shift Malam quick-switch / checkpoint metadata
        Carbon::setTestNow(Carbon::create(2026, 12, 8, 15, 0, 0, 'Asia/Jakarta'));
        foreach ($accounts as $spec) {
            $this->actingAs($spec['user'])->get(route('employee.attendance.index'))
                ->assertOk()
                ->assertSee('Pilih Shift Malam')
                ->assertSee($spec['targets'][1])
                ->assertSee($spec['targets'][2]);
        }

        // Run full 4-step Night Shift cycle for ALL 4 accounts (2 NOC + 2 Helpdesk)
        foreach ($accounts as $idx => $spec) {
            /** @var User $accountUser */
            $accountUser = $spec['user'];

            // 1. Clock-In selecting Shift Malam dynamically
            $clockInMoment = $spec['late_clock_in']
                ? Carbon::create(2026, 12, 8, 22, 30, 0, 'Asia/Jakarta')
                : Carbon::create(2026, 12, 8, 22, 0, 0, 'Asia/Jakarta');
            Carbon::setTestNow($clockInMoment);

            $this->actingAs($accountUser)->postJson(route('employee.attendance.clock-in'), [
                'latitude' => -6.18648600,
                'longitude' => 106.82299500,
                'accuracy' => 9.0,
                'shift_id' => $malam->id,
                'client_stamped' => 1,
                'photo' => $this->createRealImageUpload('jpeg', "multi-in-{$idx}.jpg"),
            ])
                ->assertCreated()
                ->assertJsonPath('data.is_night', true)
                ->assertJsonPath('data.midnight_checkpoints.eligible', true)
                ->assertJsonPath('data.midnight_checkpoints.slots.1.target_time', $spec['targets'][1])
                ->assertJsonPath('data.midnight_checkpoints.slots.2.target_time', $spec['targets'][2]);

            $expectedPenaltyCount = $spec['late_clock_in'] ? 1 : 0;
            $this->assertSame($expectedPenaltyCount, AttendancePenalty::query()->where('user_id', $accountUser->id)->count());

            // 2. Checkpoint 1 (< 12:00 Night Shift) -> zero late & penalty-free (Rp 0)
            Carbon::setTestNow(Carbon::create(2026, 12, 9, $spec['tm1_time'][0], $spec['tm1_time'][1], 0, 'Asia/Jakarta'));
            $this->actingAs($accountUser)->postJson(route('employee.attendance.midnight-check'), [
                'slot' => 1,
                'latitude' => -6.18648600,
                'longitude' => 106.82299500,
                'accuracy' => 9.0,
                'client_stamped' => 1,
                'photo' => $this->createRealImageUpload('jpeg', "multi-tm1-{$idx}.jpg"),
            ])
                ->assertCreated()
                ->assertJsonPath('data.slot', 1)
                ->assertJsonPath('data.target_time', $spec['targets'][1])
                ->assertJsonPath('data.is_late', false)
                ->assertJsonPath('data.late_minutes', 0)
                ->assertJsonPath('data.penalty_amount', 0);

            // 3. Checkpoint 2 (< 12:00 Night Shift) -> zero late & penalty-free (Rp 0)
            Carbon::setTestNow(Carbon::create(2026, 12, 9, $spec['tm2_time'][0], $spec['tm2_time'][1], 0, 'Asia/Jakarta'));
            $this->actingAs($accountUser)->postJson(route('employee.attendance.midnight-check'), [
                'slot' => 2,
                'latitude' => -6.18648600,
                'longitude' => 106.82299500,
                'accuracy' => 9.0,
                'client_stamped' => 1,
                'photo' => $this->createRealImageUpload('jpeg', "multi-tm2-{$idx}.jpg"),
            ])
                ->assertCreated()
                ->assertJsonPath('data.slot', 2)
                ->assertJsonPath('data.target_time', $spec['targets'][2])
                ->assertJsonPath('data.is_late', false)
                ->assertJsonPath('data.late_minutes', 0)
                ->assertJsonPath('data.penalty_amount', 0);

            // 4. Clock-Out (including Location 2 for NOC-A)
            Carbon::setTestNow(Carbon::create(2026, 12, 9, $spec['clock_out_time'][0], $spec['clock_out_time'][1], 0, 'Asia/Jakarta'));
            $this->actingAs($accountUser)->postJson(route('employee.attendance.clock-out'), [
                'latitude' => $spec['clock_out_coords'][0],
                'longitude' => $spec['clock_out_coords'][1],
                'accuracy' => 9.0,
                'client_stamped' => 1,
                'photo' => $this->createRealImageUpload('jpeg', "multi-out-{$idx}.jpg"),
            ])->assertOk();

            $att = Attendance::query()->with(['user', 'shift', 'clockOutOffice'])->where('user_id', $accountUser->id)->firstOrFail();
            $this->assertSame(4, $att->completedNightStepsCount());
            $this->assertSame('4/4 Lengkap', $att->midnightCompletionLabel());
            $this->assertSame($expectedPenaltyCount, AttendancePenalty::query()->where('user_id', $accountUser->id)->count());
        }

        // Verify 4 accounts x 4 attendance events = 16 Telegram sendPhoto calls
        Http::assertSentCount(16);

        // Also verify an account that completed Shift Pagi earlier in the day is NOT locked out of Shift Malam recommendation at 21:45 WIB
        $nocShiftSwitch = User::factory()->create([
            'employee_code' => 'NOC-C',
            'division' => 'NOC',
            'default_office_id' => $office1->id,
        ]);
        Attendance::factory()->create([
            'user_id' => $nocShiftSwitch->id,
            'office_id' => $office1->id,
            'shift_id' => $pagi->id,
            'work_date' => '2026-12-10',
            'clock_in_at' => Carbon::create(2026, 12, 10, 7, 0, 0, 'Asia/Jakarta'),
            'clock_out_at' => Carbon::create(2026, 12, 10, 15, 5, 0, 'Asia/Jakarta'),
            'status' => AttendanceStatus::Present,
        ]);

        Carbon::setTestNow(Carbon::create(2026, 12, 10, 21, 45, 0, 'Asia/Jakarta'));
        $this->actingAs($nocShiftSwitch)->get(route('employee.attendance.index'))
            ->assertOk()
            ->assertViewHas('shift', fn (?Shift $shift): bool => $shift?->id === $malam->id);

        Carbon::setTestNow();
    }

    /**
     * @return array{office: OfficeLocation, pagi: Shift, malam: Shift}
     */
    private function seedOfficeAndShifts(): array
    {
        $office = OfficeLocation::factory()->create([
            'name' => 'Kantor Pusat GayuhNet',
            'latitude' => -6.18648600,
            'longitude' => 106.82299500,
            'radius_meters' => 150,
            'is_active' => true,
        ]);

        $pagi = Shift::factory()->create([
            'name' => 'Pagi',
            'start_time' => '07:00:00',
            'end_time' => '15:00:00',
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

        return [
            'office' => $office,
            'pagi' => $pagi,
            'malam' => $malam,
        ];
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
        $part = $this->multipartPart($request, $name);

        return $part !== null ? (string) ($part['contents'] ?? '') : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function multipartPart(HttpClientRequest $request, string $name): ?array
    {
        if (! $request->isMultipart()) {
            return null;
        }

        foreach ($request->data() as $part) {
            if (($part['name'] ?? null) === $name) {
                return $part;
            }
        }

        return null;
    }
}
