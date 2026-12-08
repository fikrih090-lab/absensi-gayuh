<?php

namespace Tests\Feature;

use App\Enums\AttendanceStatus;
use App\Enums\PenaltyRuleType;
use App\Enums\UserRole;
use App\Models\Attendance;
use App\Models\AttendanceClockInLog;
use App\Models\AttendancePenalty;
use App\Models\LeaveBalance;
use App\Models\OfficeLocation;
use App\Models\PenaltyRule;
use App\Models\Shift;
use App\Models\ShiftSchedule;
use App\Models\TelegramGroup;
use App\Models\User;
use App\Services\AttendanceReportService;
use App\Services\MissingClockOutService;
use App\Services\TelegramNotificationService;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class TelegramPhotoAndRepeatableClockInTest extends TestCase
{
    use RefreshDatabase;

    public function test_telegram_sends_photo_with_caption_and_falls_back_to_send_message_when_photo_unavailable_or_send_photo_fails(): void
    {
        Storage::fake('local');
        ['office' => $office, 'pagi' => $pagi] = $this->seedOfficeAndShifts();

        $nocGroup = TelegramGroup::query()->create([
            'name' => 'Grup Operasional NOC',
            'telegram_chat_id' => '-1005556667777',
            'telegram_message_thread_id' => '9',
            'is_active' => true,
        ]);
        $nocGroup->syncDivisions(['NOC']);

        $nocUser = User::factory()->create([
            'name' => 'Arif NOC',
            'employee_code' => 'NOC-101',
            'division' => 'NOC',
            'default_office_id' => $office->id,
        ]);

        config()->set('services.telegram.enabled', true);
        config()->set('services.telegram.bot_token', '777888:PHOTO_TOKEN');
        config()->set('services.telegram.chat_id', '');
        config()->set('services.telegram.use_queue', false);

        Http::fake([
            'https://api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 1]], 200),
        ]);

        Carbon::setTestNow(Carbon::create(2026, 12, 8, 7, 5, 0, 'Asia/Jakarta'));
        $this->actingAs($nocUser)->postJson(route('employee.attendance.clock-in'), [
            'latitude' => -6.18648600,
            'longitude' => 106.82299500,
            'accuracy' => 9.5,
            'shift_id' => $pagi->id,
            'photo' => $this->createRealImageUpload('webp', 'noc-in.webp'),
        ])->assertCreated();

        Carbon::setTestNow(Carbon::create(2026, 12, 8, 15, 5, 0, 'Asia/Jakarta'));
        $this->actingAs($nocUser)->postJson(route('employee.attendance.clock-out'), [
            'latitude' => -6.18648600,
            'longitude' => 106.82299500,
            'accuracy' => 9.5,
            'photo' => $this->createRealImageUpload('jpeg', 'noc-out.jpg'),
        ])->assertOk();

        Http::assertSentCount(2);
        Http::assertSent(function (HttpClientRequest $req): bool {
            $photoPart = $this->multipartPart($req, 'photo');
            $caption = (string) $this->multipartField($req, 'caption');

            return str_contains($req->url(), 'bot777888:PHOTO_TOKEN/sendPhoto')
                && $req->isMultipart()
                && $photoPart !== null
                && ($photoPart['filename'] ?? null) === 'selfie-clock_in.jpg'
                && strlen((string) ($photoPart['contents'] ?? '')) > 0
                && $this->multipartField($req, 'chat_id') === '-1005556667777'
                && $this->multipartField($req, 'message_thread_id') === '9'
                && str_contains($caption, 'ABSEN MASUK (CLOCK-IN)')
                && str_contains($caption, 'Arif NOC')
                && str_contains($caption, '-6.186486, 106.822995');
        });
        Http::assertSent(function (HttpClientRequest $req): bool {
            $photoPart = $this->multipartPart($req, 'photo');
            $caption = (string) $this->multipartField($req, 'caption');

            return str_contains($req->url(), 'bot777888:PHOTO_TOKEN/sendPhoto')
                && $req->isMultipart()
                && $photoPart !== null
                && ($photoPart['filename'] ?? null) === 'selfie-clock_out.jpg'
                && str_contains($caption, 'ABSEN PULANG (CLOCK-OUT)')
                && str_contains($caption, '8j 0m');
        });

        Carbon::setTestNow();
    }

    public function test_telegram_falls_back_to_send_message_when_send_photo_fails_or_photo_file_is_missing(): void
    {
        Storage::fake('local');
        ['office' => $office, 'pagi' => $pagi] = $this->seedOfficeAndShifts();

        $nocGroup = TelegramGroup::query()->create([
            'name' => 'Grup Operasional NOC',
            'telegram_chat_id' => '-1005556667777',
            'telegram_message_thread_id' => '9',
            'is_active' => true,
        ]);
        $nocGroup->syncDivisions(['NOC']);

        $nocUser = User::factory()->create([
            'name' => 'Arif NOC',
            'employee_code' => 'NOC-101',
            'division' => 'NOC',
            'default_office_id' => $office->id,
        ]);

        // Seed attendance with a real stored JPEG photo while Telegram is disabled
        config()->set('services.telegram.enabled', false);
        Carbon::setTestNow(Carbon::create(2026, 12, 8, 7, 5, 0, 'Asia/Jakarta'));
        $this->actingAs($nocUser)->postJson(route('employee.attendance.clock-in'), [
            'latitude' => -6.18648600,
            'longitude' => 106.82299500,
            'accuracy' => 9.5,
            'shift_id' => $pagi->id,
            'photo' => $this->createRealImageUpload('jpeg', 'noc-fallback.jpg'),
        ])->assertCreated();

        $attendance = Attendance::query()->where('user_id', $nocUser->id)->firstOrFail();

        config()->set('services.telegram.enabled', true);
        config()->set('services.telegram.bot_token', '777888:FALLBACK_TOKEN');
        config()->set('services.telegram.chat_id', '');

        // Fallback #1: when sendPhoto fails (HTTP 400), service automatically falls back to sendMessage
        Http::fake([
            'https://api.telegram.org/*/sendPhoto' => Http::response(['ok' => false, 'description' => 'Bad Request: wrong file'], 400),
            'https://api.telegram.org/*/sendMessage' => Http::response(['ok' => true, 'result' => ['message_id' => 2]], 200),
        ]);

        $sentAfterFallback = app(TelegramNotificationService::class)->sendAttendanceNotification($attendance, 'clock_in');
        $this->assertTrue($sentAfterFallback);

        Http::assertSentCount(2);
        Http::assertSent(fn (HttpClientRequest $req): bool => str_contains($req->url(), '/sendPhoto'));
        Http::assertSent(fn (HttpClientRequest $req): bool => str_contains($req->url(), '/sendMessage')
            && $req['chat_id'] === '-1005556667777'
            && ($req['message_thread_id'] ?? null) === 9
            && str_contains((string) $req['text'], 'Arif NOC'));

        // Fallback #2: when stored photo file is missing, service directly falls back to sendMessage without calling sendPhoto
        Storage::disk('local')->delete($attendance->photo_in_path);

        $sentWithoutPhoto = app(TelegramNotificationService::class)->sendAttendanceNotification($attendance, 'clock_in');
        $this->assertTrue($sentWithoutPhoto);

        // Only 1 additional request (sendMessage), total 3 (1 sendPhoto + 2 sendMessage)
        Http::assertSentCount(3);
        $recorded = Http::recorded();
        $lastRequest = $recorded[2][0];
        $this->assertStringContainsString('/sendMessage', $lastRequest->url());
        $this->assertSame('-1005556667777', $lastRequest['chat_id']);

        Carbon::setTestNow();
    }

    public function test_repeatable_clock_in_uses_latest_attempt_for_status_penalty_leave_quota_clock_out_and_reports(): void
    {
        Storage::fake('local');
        ['office' => $office, 'pagi' => $pagi, 'siang' => $siang] = $this->seedOfficeAndShifts();

        PenaltyRule::query()->create([
            'code' => 'late_tier_15_60',
            'name' => 'Telat 15-60 Menit',
            'rule_type' => PenaltyRuleType::LateTiered,
            'min_late_minutes' => 15,
            'max_late_minutes' => 60,
            'amount' => 25000,
            'leave_deduction_days' => 1,
            'is_active' => true,
        ]);

        $nocGroup = TelegramGroup::query()->create([
            'name' => 'Grup NOC',
            'telegram_chat_id' => '-1008889990001',
            'is_active' => true,
        ]);
        $nocGroup->syncDivisions(['NOC']);

        $nocUser = User::factory()->create([
            'name' => 'Dika NOC',
            'role' => UserRole::Employee,
            'division' => 'NOC',
            'default_office_id' => $office->id,
        ]);

        $balance = LeaveBalance::query()->create([
            'user_id' => $nocUser->id,
            'year' => 2026,
            'total_quota' => 12,
            'used_days' => 0,
            'remaining_days' => 12,
        ]);

        config()->set('services.telegram.enabled', true);
        config()->set('services.telegram.bot_token', '777888:RECLOCK_TOKEN');
        config()->set('services.telegram.use_queue', false);

        Http::fake([
            'https://api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 1]], 200),
        ]);

        // Attempt #1: 07:35 on Shift Pagi (07:00 + 15m tolerance -> 20 mins late, penalty Rp 25.000 + 1 day leave deducted)
        Carbon::setTestNow(Carbon::create(2026, 12, 8, 7, 35, 0, 'Asia/Jakarta'));
        $firstResponse = $this->actingAs($nocUser)->postJson(route('employee.attendance.clock-in'), [
            'latitude' => -6.18648600,
            'longitude' => 106.82299500,
            'accuracy' => 8.0,
            'shift_id' => $pagi->id,
            'photo' => $this->createRealImageUpload('jpeg', 'attempt-1.jpg'),
        ])->assertCreated();

        $firstResponse->assertJsonPath('data.clock_in_count', 1)
            ->assertJsonPath('data.late_minutes', 20)
            ->assertJsonPath('data.status', AttendanceStatus::Late->value);

        $this->assertSame(1, AttendancePenalty::query()->where('user_id', $nocUser->id)->count());
        $this->assertSame(11, $balance->fresh()->remaining_days);

        // Attempt #2: 13:55 on Shift Siang (14:00 - 22:00 -> early/on-time, 0 late, supersedes attempt #1!)
        Carbon::setTestNow(Carbon::create(2026, 12, 8, 13, 55, 0, 'Asia/Jakarta'));
        $secondResponse = $this->actingAs($nocUser)->postJson(route('employee.attendance.clock-in'), [
            'latitude' => -6.18648600,
            'longitude' => 106.82299500,
            'accuracy' => 8.0,
            'shift_id' => $siang->id,
            'photo' => $this->createRealImageUpload('jpeg', 'attempt-2.jpg'),
        ])->assertCreated();

        $secondResponse->assertJsonPath('data.clock_in_count', 2)
            ->assertJsonPath('data.is_reclock_in', true)
            ->assertJsonPath('data.shift_id', $siang->id)
            ->assertJsonPath('data.late_minutes', 0)
            ->assertJsonPath('data.status', AttendanceStatus::Present->value);

        // Only 1 official attendance record exists for the day, updated to attempt #2
        $this->assertSame(1, Attendance::query()->where('user_id', $nocUser->id)->count());
        $official = Attendance::query()->where('user_id', $nocUser->id)->firstOrFail();
        $this->assertSame($siang->id, $official->shift_id);
        $this->assertSame(2, $official->clock_in_count);
        $this->assertSame(0, $official->late_minutes);
        $this->assertSame(AttendanceStatus::Present, $official->status);
        $this->assertSame('13:55:00', $official->clock_in_at->format('H:i:s'));

        // Audit logs preserve both attempts with accurate is_latest / superseded_at markers
        $logs = AttendanceClockInLog::query()
            ->where('attendance_id', $official->id)
            ->orderBy('attempt_number')
            ->get();
        $this->assertCount(2, $logs);
        $this->assertFalse($logs[0]->is_latest);
        $this->assertNotNull($logs[0]->superseded_at);
        $this->assertSame($pagi->id, $logs[0]->shift_id);
        $this->assertSame(20, $logs[0]->late_minutes);
        $this->assertTrue($logs[1]->is_latest);
        $this->assertNull($logs[1]->superseded_at);
        $this->assertSame($siang->id, $logs[1]->shift_id);
        $this->assertSame(0, $logs[1]->late_minutes);

        // Previous late penalty is removed and leave quota deduction is restored
        $this->assertSame(0, AttendancePenalty::query()->where('user_id', $nocUser->id)->count());
        $this->assertSame(12, $balance->fresh()->remaining_days);
        $this->assertSame(0, $balance->fresh()->used_days);

        // Clock-out minimum time now follows Shift Siang (22:00), NOT Shift Pagi (15:00)
        Carbon::setTestNow(Carbon::create(2026, 12, 8, 15, 5, 0, 'Asia/Jakarta'));
        $this->actingAs($nocUser)->postJson(route('employee.attendance.clock-out'), [
            'latitude' => -6.18648600,
            'longitude' => 106.82299500,
            'accuracy' => 8.0,
            'photo' => $this->createRealImageUpload('jpeg', 'early-out.jpg'),
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('attendance');

        Carbon::setTestNow(Carbon::create(2026, 12, 8, 22, 5, 0, 'Asia/Jakarta'));
        $this->actingAs($nocUser)->postJson(route('employee.attendance.clock-out'), [
            'latitude' => -6.18648600,
            'longitude' => 106.82299500,
            'accuracy' => 8.0,
            'photo' => $this->createRealImageUpload('jpeg', 'valid-out.jpg'),
        ])->assertOk();

        // Report counts strictly 1 attended day, 0 late, Rp 0 penalty, 8j 10m duration (13:55 -> 22:05)
        $report = app(AttendanceReportService::class)->generate(
            CarbonImmutable::parse('2026-12-08', 'Asia/Jakarta'),
            CarbonImmutable::parse('2026-12-08', 'Asia/Jakarta'),
            userId: $nocUser->id,
        );
        $row = $report['summary_rows']->first();
        $this->assertSame(1, $row['total_attended']);
        $this->assertSame(1, $row['present']);
        $this->assertSame(0, $row['late']);
        $this->assertSame(0, $row['total_late_minutes']);
        $this->assertSame(0.0, (float) $row['total_penalty_amount']);
        $this->assertSame('8j 10m', $row['formatted_work_hours']);

        // Telegram received 3 sendPhoto notifications (Attempt #1, Re-Clock-In #2 with label, Clock-Out)
        Http::assertSentCount(3);
        Http::assertSent(fn (HttpClientRequest $req): bool => str_contains($req->url(), '/sendPhoto')
            && str_contains((string) $this->multipartField($req, 'caption'), 'Absen Ulang #2')
            && str_contains((string) $this->multipartField($req, 'caption'), 'Shift:</b> Siang'));

        Carbon::setTestNow();
    }

    public function test_regular_employee_reclock_in_recalculates_late_penalty_without_duplicates_or_missing_clock_out_duplication(): void
    {
        Storage::fake('local');
        ['office' => $office, 'reguler' => $reguler] = $this->seedOfficeAndShifts();

        PenaltyRule::query()->create([
            'code' => 'late_per_min',
            'name' => 'Telat per Menit',
            'rule_type' => PenaltyRuleType::LatePerMinute,
            'min_late_minutes' => 1,
            'amount' => 1000,
            'is_active' => true,
        ]);
        PenaltyRule::query()->create([
            'code' => PenaltyRule::CODE_NO_CLOCK_OUT,
            'name' => 'Tidak Absen Pulang',
            'rule_type' => PenaltyRuleType::NoClockOut,
            'amount' => 50000,
            'is_active' => true,
        ]);

        $engineer = User::factory()->create([
            'name' => 'Fajar Engineer',
            'division' => 'Engineering',
            'default_office_id' => $office->id,
        ]);

        ShiftSchedule::factory()->create([
            'user_id' => $engineer->id,
            'shift_id' => $reguler->id,
            'work_date' => '2026-12-08',
        ]);

        // Attempt #1 at 07:55 (on-time, 0 penalty)
        Carbon::setTestNow(Carbon::create(2026, 12, 8, 7, 55, 0, 'Asia/Jakarta'));
        $this->actingAs($engineer)->postJson(route('employee.attendance.clock-in'), [
            'latitude' => -6.18648600,
            'longitude' => 106.82299500,
            'accuracy' => 10.0,
            'photo' => $this->createRealImageUpload('jpeg', 'eng-1.jpg'),
        ])->assertCreated();

        $this->assertSame(0, AttendancePenalty::query()->where('user_id', $engineer->id)->count());

        // Attempt #2 at 08:35 (20 mins late -> Rp 20.000 penalty)
        Carbon::setTestNow(Carbon::create(2026, 12, 8, 8, 35, 0, 'Asia/Jakarta'));
        $this->actingAs($engineer)->postJson(route('employee.attendance.clock-in'), [
            'latitude' => -6.18648600,
            'longitude' => 106.82299500,
            'accuracy' => 10.0,
            'photo' => $this->createRealImageUpload('jpeg', 'eng-2.jpg'),
        ])->assertCreated();

        // Attempt #3 at 08:45 (30 mins late -> replaces Rp 20.000 with Rp 30.000, strictly 1 late penalty!)
        Carbon::setTestNow(Carbon::create(2026, 12, 8, 8, 45, 0, 'Asia/Jakarta'));
        $this->actingAs($engineer)->postJson(route('employee.attendance.clock-in'), [
            'latitude' => -6.18648600,
            'longitude' => 106.82299500,
            'accuracy' => 10.0,
            'photo' => $this->createRealImageUpload('jpeg', 'eng-3.jpg'),
        ])->assertCreated();

        $official = Attendance::query()->where('user_id', $engineer->id)->firstOrFail();
        $this->assertSame(3, $official->clock_in_count);
        $this->assertSame(30, $official->late_minutes);
        $this->assertSame(AttendanceStatus::Late, $official->status);

        $latePenalties = AttendancePenalty::query()
            ->where('attendance_id', $official->id)
            ->where('penalty_type', PenaltyRuleType::LatePerMinute)
            ->get();
        $this->assertCount(1, $latePenalties);
        $this->assertSame(30000.0, (float) $latePenalties->first()->amount);
        $this->assertSame(30, $latePenalties->first()->late_minutes);

        // MissingClockOutService at 00:10 WIB skips (still inside 18h overtime window from 08:45); at 03:05 WIB marks strictly 1 official record.
        $midnightSummary = app(MissingClockOutService::class)->process(
            CarbonImmutable::create(2026, 12, 9, 0, 10, 0, 'Asia/Jakarta')
        );
        $this->assertSame(0, $midnightSummary['marked']);

        $summary = app(MissingClockOutService::class)->process(
            CarbonImmutable::create(2026, 12, 9, 3, 5, 0, 'Asia/Jakarta')
        );
        $this->assertSame(1, $summary['marked']);
        $this->assertSame(1, $summary['penalties_recorded']);

        Carbon::setTestNow();
    }

    /**
     * @return array{office: OfficeLocation, reguler: Shift, pagi: Shift, siang: Shift, malam: Shift}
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

        $reguler = Shift::factory()->create([
            'name' => 'Reguler',
            'start_time' => '08:00:00',
            'end_time' => '17:00:00',
            'late_tolerance_minutes' => 15,
            'is_overnight' => false,
        ]);

        $pagi = Shift::factory()->create([
            'name' => 'Pagi',
            'start_time' => '07:00:00',
            'end_time' => '15:00:00',
            'late_tolerance_minutes' => 15,
            'is_overnight' => false,
        ]);

        $siang = Shift::factory()->create([
            'name' => 'Siang',
            'start_time' => '14:00:00',
            'end_time' => '22:00:00',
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

        return compact('office', 'reguler', 'pagi', 'siang', 'malam');
    }

    private function createRealImageUpload(string $format, string $filename): UploadedFile
    {
        $image = imagecreatetruecolor(24, 24);
        $bg = imagecolorallocate($image, 74, 85, 120);
        imagefill($image, 0, 0, $bg);

        ob_start();
        if ($format === 'webp') {
            imagewebp($image, null, 80);
        } elseif ($format === 'png') {
            imagepng($image);
        } else {
            imagejpeg($image, null, 85);
        }
        $bytes = ob_get_clean();
        imagedestroy($image);

        return UploadedFile::fake()->createWithContent($filename, (string) $bytes);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function multipartPart(HttpClientRequest $request, string $name): ?array
    {
        foreach ($request->data() as $part) {
            if (is_array($part) && ($part['name'] ?? null) === $name) {
                return $part;
            }
        }

        return null;
    }

    private function multipartField(HttpClientRequest $request, string $name): ?string
    {
        $part = $this->multipartPart($request, $name);

        return $part !== null && isset($part['contents']) ? (string) $part['contents'] : null;
    }
}
