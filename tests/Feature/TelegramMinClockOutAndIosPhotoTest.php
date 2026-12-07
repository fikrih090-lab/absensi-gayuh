<?php

namespace Tests\Feature;

use App\Enums\AttendanceStatus;
use App\Jobs\SendAttendanceTelegramNotificationJob;
use App\Models\Attendance;
use App\Models\OfficeLocation;
use App\Models\Shift;
use App\Models\ShiftSchedule;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class TelegramMinClockOutAndIosPhotoTest extends TestCase
{
    use RefreshDatabase;

    private function createRealImageUpload(string $format, string $filename): UploadedFile
    {
        $tmpPath = tempnam(sys_get_temp_dir(), 'img_');
        $image = imagecreatetruecolor(160, 120);
        $bg = imagecolorallocate($image, 74, 85, 120);
        imagefill($image, 0, 0, $bg);

        $mime = match ($format) {
            'webp' => (function () use ($image, $tmpPath): string {
                imagewebp($image, $tmpPath, 75);

                return 'image/webp';
            })(),
            'jpeg' => (function () use ($image, $tmpPath): string {
                imagejpeg($image, $tmpPath, 82);

                return 'image/jpeg';
            })(),
            'png' => (function () use ($image, $tmpPath): string {
                imagepng($image, $tmpPath, 6);

                return 'image/png';
            })(),
            default => throw new \InvalidArgumentException("Unsupported format {$format}"),
        };

        imagedestroy($image);

        return new UploadedFile($tmpPath, $filename, $mime, null, true);
    }

    private function createSyntheticHeicUpload(string $filename = 'iphone-selfie.heic'): UploadedFile
    {
        $tmpPath = tempnam(sys_get_temp_dir(), 'heic_');
        // Minimal valid ISO BMFF ftyp box with 'heic' major brand
        $bytes = "\x00\x00\x00\x18ftypheic\x00\x00\x00\x00heicmif1".str_repeat("\x00", 32);
        file_put_contents($tmpPath, $bytes);

        return new UploadedFile($tmpPath, $filename, 'image/heic', null, true);
    }

    /**
     * @return array{office: OfficeLocation, reguler: Shift, pagi: Shift, siang: Shift, malam: Shift}
     */
    private function seedOfficeAndShifts(): array
    {
        $office = OfficeLocation::factory()->create([
            'name' => 'Kantor Pusat Jakarta',
            'latitude' => -6.18648600,
            'longitude' => 106.82299500,
            'radius_meters' => 100,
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

        $malam = Shift::factory()->overnight()->create([
            'name' => 'Malam',
            'start_time' => '22:00:00',
            'end_time' => '06:00:00',
            'late_tolerance_minutes' => 15,
            'is_overnight' => true,
        ]);

        return compact('office', 'reguler', 'pagi', 'siang', 'malam');
    }

    public function test_clock_out_is_blocked_before_shift_end_and_succeeds_at_shift_end_for_regular_and_overnight(): void
    {
        Storage::fake('local');
        ['office' => $office, 'reguler' => $reguler, 'malam' => $malam] = $this->seedOfficeAndShifts();

        $regularUser = User::factory()->create([
            'division' => 'Engineering',
            'default_office_id' => $office->id,
        ]);
        ShiftSchedule::factory()->create([
            'user_id' => $regularUser->id,
            'shift_id' => $reguler->id,
            'work_date' => '2026-12-01',
        ]);

        // Same-day shift (08:00 - 17:00)
        Carbon::setTestNow(Carbon::create(2026, 12, 1, 8, 0, 0, 'Asia/Jakarta'));
        $this->actingAs($regularUser)->postJson(route('employee.attendance.clock-in'), [
            'latitude' => -6.18648600,
            'longitude' => 106.82299500,
            'accuracy' => 10.0,
            'photo' => $this->createRealImageUpload('webp', 'in.webp'),
        ])->assertCreated();

        // 16:59 WIB -> 1 minute too early -> rejected with clear Indonesian message
        Carbon::setTestNow(Carbon::create(2026, 12, 1, 16, 59, 0, 'Asia/Jakarta'));
        $earlyRegular = $this->actingAs($regularUser)->postJson(route('employee.attendance.clock-out'), [
            'latitude' => -6.18648600,
            'longitude' => 106.82299500,
            'accuracy' => 10.0,
            'photo' => $this->createRealImageUpload('webp', 'early.webp'),
        ]);
        $earlyRegular->assertUnprocessable()->assertJsonValidationErrors('attendance');
        $this->assertStringContainsString('Belum waktunya absen pulang', (string) $earlyRegular->json('errors.attendance.0'));
        $this->assertStringContainsString('17:00 WIB', (string) $earlyRegular->json('errors.attendance.0'));

        // Exact 17:00 WIB -> allowed!
        Carbon::setTestNow(Carbon::create(2026, 12, 1, 17, 0, 0, 'Asia/Jakarta'));
        $this->actingAs($regularUser)->postJson(route('employee.attendance.clock-out'), [
            'latitude' => -6.18648600,
            'longitude' => 106.82299500,
            'accuracy' => 10.0,
            'photo' => $this->createRealImageUpload('webp', 'ok-out.webp'),
        ])
            ->assertOk()
            ->assertJsonPath('data.work_duration', '9j 0m');

        // Overnight shift (NOC chooses Malam 22:00 - 06:00 next day)
        $nocUser = User::factory()->create([
            'division' => 'NOC & Operasional',
            'default_office_id' => $office->id,
        ]);

        Carbon::setTestNow(Carbon::create(2026, 12, 1, 21, 50, 0, 'Asia/Jakarta'));
        $this->actingAs($nocUser)->postJson(route('employee.attendance.clock-in'), [
            'latitude' => -6.18648600,
            'longitude' => 106.82299500,
            'accuracy' => 10.0,
            'shift_id' => $malam->id,
            'photo' => $this->createRealImageUpload('jpeg', 'night-in.jpg'),
        ])
            ->assertCreated()
            ->assertJsonPath('data.shift_id', $malam->id);

        // Before midnight (23:30) -> rejected, mentions next day 06:00 WIB
        Carbon::setTestNow(Carbon::create(2026, 12, 1, 23, 30, 0, 'Asia/Jakarta'));
        $earlyBeforeMidnight = $this->actingAs($nocUser)->postJson(route('employee.attendance.clock-out'), [
            'latitude' => -6.18648600,
            'longitude' => 106.82299500,
            'accuracy' => 10.0,
            'photo' => $this->createRealImageUpload('jpeg', 'early-night-1.jpg'),
        ]);
        $earlyBeforeMidnight->assertUnprocessable()->assertJsonValidationErrors('attendance');
        $this->assertStringContainsString('06:00 WIB', (string) $earlyBeforeMidnight->json('errors.attendance.0'));

        // Next morning 05:59 -> still 1 minute before 06:00 -> rejected
        Carbon::setTestNow(Carbon::create(2026, 12, 2, 5, 59, 0, 'Asia/Jakarta'));
        $this->actingAs($nocUser)->postJson(route('employee.attendance.clock-out'), [
            'latitude' => -6.18648600,
            'longitude' => 106.82299500,
            'accuracy' => 10.0,
            'photo' => $this->createRealImageUpload('jpeg', 'early-night-2.jpg'),
        ])->assertUnprocessable()->assertJsonValidationErrors('attendance');

        // Next morning exact 06:00 -> allowed!
        Carbon::setTestNow(Carbon::create(2026, 12, 2, 6, 0, 0, 'Asia/Jakarta'));
        $this->actingAs($nocUser)->postJson(route('employee.attendance.clock-out'), [
            'latitude' => -6.18648600,
            'longitude' => 106.82299500,
            'accuracy' => 10.0,
            'photo' => $this->createRealImageUpload('jpeg', 'night-out.jpg'),
        ])
            ->assertOk()
            ->assertJsonPath('data.work_date', '2026-12-01')
            ->assertJsonPath('data.work_duration', '8j 10m');

        Carbon::setTestNow();
    }

    public function test_noc_and_helpdesk_freely_choose_shift_and_minimum_clock_out_follows_chosen_shift(): void
    {
        Storage::fake('local');
        ['office' => $office, 'pagi' => $pagi, 'siang' => $siang] = $this->seedOfficeAndShifts();

        $helpdesk = User::factory()->create([
            'division' => 'Helpdesk',
            'default_office_id' => $office->id,
        ]);

        // Helpdesk user clocks in at 11:00 and explicitly picks Shift Siang (14:00 - 22:00)
        Carbon::setTestNow(Carbon::create(2026, 12, 5, 11, 0, 0, 'Asia/Jakarta'));
        $this->actingAs($helpdesk)->postJson(route('employee.attendance.clock-in'), [
            'latitude' => -6.18648600,
            'longitude' => 106.82299500,
            'accuracy' => 10.0,
            'shift_id' => $siang->id,
            'photo' => $this->createRealImageUpload('webp', 'siang-in.webp'),
        ])
            ->assertCreated()
            ->assertJsonPath('data.shift_id', $siang->id)
            ->assertJsonPath('data.late_minutes', 0);

        // Even though Pagi ended at 15:00, chosen shift is Siang (ends 22:00) -> 15:05 clock-out MUST be rejected!
        Carbon::setTestNow(Carbon::create(2026, 12, 5, 15, 5, 0, 'Asia/Jakarta'));
        $this->actingAs($helpdesk)->postJson(route('employee.attendance.clock-out'), [
            'latitude' => -6.18648600,
            'longitude' => 106.82299500,
            'accuracy' => 10.0,
            'photo' => $this->createRealImageUpload('webp', 'too-early.webp'),
        ])->assertUnprocessable()->assertJsonValidationErrors('attendance');

        // At 22:00 WIB -> succeeds!
        Carbon::setTestNow(Carbon::create(2026, 12, 5, 22, 0, 0, 'Asia/Jakarta'));
        $this->actingAs($helpdesk)->postJson(route('employee.attendance.clock-out'), [
            'latitude' => -6.18648600,
            'longitude' => 106.82299500,
            'accuracy' => 10.0,
            'photo' => $this->createRealImageUpload('webp', 'siang-out.webp'),
        ])->assertOk();

        // Next day: Helpdesk picks Shift Pagi (07:00 - 15:00) at 07:25 -> 10m late, clock-out allowed at 15:00
        Carbon::setTestNow(Carbon::create(2026, 12, 6, 7, 25, 0, 'Asia/Jakarta'));
        $this->actingAs($helpdesk)->postJson(route('employee.attendance.clock-in'), [
            'latitude' => -6.18648600,
            'longitude' => 106.82299500,
            'accuracy' => 10.0,
            'shift_id' => $pagi->id,
            'photo' => $this->createRealImageUpload('webp', 'pagi-in.webp'),
        ])
            ->assertCreated()
            ->assertJsonPath('data.shift_id', $pagi->id)
            ->assertJsonPath('data.status', AttendanceStatus::Late->value)
            ->assertJsonPath('data.late_minutes', 10);

        Carbon::setTestNow(Carbon::create(2026, 12, 6, 15, 0, 0, 'Asia/Jakarta'));
        $this->actingAs($helpdesk)->postJson(route('employee.attendance.clock-out'), [
            'latitude' => -6.18648600,
            'longitude' => 106.82299500,
            'accuracy' => 10.0,
            'photo' => $this->createRealImageUpload('webp', 'pagi-out.webp'),
        ])->assertOk();

        Carbon::setTestNow();
    }

    public function test_telegram_notifications_fire_on_clock_in_and_clock_out_and_never_break_attendance_on_failure(): void
    {
        Storage::fake('local');
        ['office' => $office, 'pagi' => $pagi] = $this->seedOfficeAndShifts();

        $nocUser = User::factory()->create([
            'employee_code' => 'NOC-777',
            'name' => 'Rizky & Team',
            'division' => 'NOC & Operasional',
            'default_office_id' => $office->id,
        ]);

        config()->set('services.telegram.enabled', true);
        config()->set('services.telegram.bot_token', '999999:TEST_BOT_TOKEN');
        config()->set('services.telegram.chat_id', '-1001234567890');
        config()->set('services.telegram.use_queue', false);

        Http::fake([
            'https://api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 1]], 200),
        ]);

        Carbon::setTestNow(Carbon::create(2026, 12, 1, 7, 25, 0, 'Asia/Jakarta'));
        $this->actingAs($nocUser)->postJson(route('employee.attendance.clock-in'), [
            'latitude' => -6.18648600,
            'longitude' => 106.82299500,
            'accuracy' => 10.0,
            'shift_id' => $pagi->id,
            'photo' => $this->createRealImageUpload('webp', 'tg-in.webp'),
        ])->assertCreated();

        Carbon::setTestNow(Carbon::create(2026, 12, 1, 15, 5, 0, 'Asia/Jakarta'));
        $this->actingAs($nocUser)->postJson(route('employee.attendance.clock-out'), [
            'latitude' => -6.18648600,
            'longitude' => 106.82299500,
            'accuracy' => 10.0,
            'photo' => $this->createRealImageUpload('webp', 'tg-out.webp'),
        ])->assertOk();

        Http::assertSentCount(2);
        Http::assertSent(function (HttpClientRequest $request): bool {
            return str_contains($request->url(), 'api.telegram.org/bot999999:TEST_BOT_TOKEN/sendPhoto')
                && $request->isMultipart()
                && $this->multipartField($request, 'chat_id') === '-1001234567890'
                && $this->multipartField($request, 'parse_mode') === 'HTML'
                && str_contains((string) $this->multipartField($request, 'caption'), 'ABSEN MASUK (CLOCK-IN)')
                && str_contains((string) $this->multipartField($request, 'caption'), 'NOC &amp; Operasional')
                && str_contains((string) $this->multipartField($request, 'caption'), '+10 menit');
        });
        Http::assertSent(function (HttpClientRequest $request): bool {
            return str_contains($request->url(), 'api.telegram.org/bot999999:TEST_BOT_TOKEN/sendPhoto')
                && $request->isMultipart()
                && str_contains((string) $this->multipartField($request, 'caption'), 'ABSEN PULANG (CLOCK-OUT)')
                && str_contains((string) $this->multipartField($request, 'caption'), '7j 40m');
        });

        // Telegram API outage (HTTP 500) must NOT fail attendance creation!
        Http::fake([
            'https://api.telegram.org/*' => Http::response(['ok' => false, 'description' => 'Service Unavailable'], 500),
        ]);

        Carbon::setTestNow(Carbon::create(2026, 12, 2, 7, 5, 0, 'Asia/Jakarta'));
        $this->actingAs($nocUser)->postJson(route('employee.attendance.clock-in'), [
            'latitude' => -6.18648600,
            'longitude' => 106.82299500,
            'accuracy' => 10.0,
            'shift_id' => $pagi->id,
            'photo' => $this->createRealImageUpload('webp', 'tg-fail-safe.webp'),
        ])->assertCreated();

        $this->assertDatabaseHas('attendances', [
            'user_id' => $nocUser->id,
            'work_date' => '2026-12-02',
        ]);

        // Queue mode pushes SendAttendanceTelegramNotificationJob cleanly
        config()->set('services.telegram.use_queue', true);
        Queue::fake();

        Carbon::setTestNow(Carbon::create(2026, 12, 2, 15, 0, 0, 'Asia/Jakarta'));
        $this->actingAs($nocUser)->postJson(route('employee.attendance.clock-out'), [
            'latitude' => -6.18648600,
            'longitude' => 106.82299500,
            'accuracy' => 10.0,
            'photo' => $this->createRealImageUpload('webp', 'tg-queued-out.webp'),
        ])->assertOk();

        Queue::assertPushed(SendAttendanceTelegramNotificationJob::class, function (SendAttendanceTelegramNotificationJob $job): bool {
            return $job->eventType === 'clock_out';
        });

        Carbon::setTestNow();
    }

    public function test_ios_iphone_photo_formats_jpeg_png_heic_and_webp_upload_and_stream_without_webp_errors(): void
    {
        Storage::fake('local');
        ['office' => $office, 'reguler' => $reguler] = $this->seedOfficeAndShifts();

        $cases = [
            ['day' => 1, 'upload' => $this->createRealImageUpload('jpeg', 'iphone-safari.jpg'), 'expected_ext' => 'jpg', 'expected_mime' => 'image/jpeg'],
            ['day' => 2, 'upload' => $this->createRealImageUpload('png', 'iphone-canvas.png'), 'expected_ext' => 'jpg', 'expected_mime' => 'image/jpeg'],
            ['day' => 3, 'upload' => $this->createSyntheticHeicUpload('iphone-camera.heic'), 'expected_ext' => extension_loaded('imagick') ? 'jpg' : 'heic', 'expected_mime' => extension_loaded('imagick') ? 'image/jpeg' : 'image/heic'],
            ['day' => 4, 'upload' => $this->createRealImageUpload('webp', 'android-chrome.webp'), 'expected_ext' => 'webp', 'expected_mime' => 'image/webp'],
        ];

        $employee = User::factory()->create([
            'division' => 'Engineering',
            'default_office_id' => $office->id,
        ]);

        foreach ($cases as $case) {
            $workDate = sprintf('2026-12-%02d', $case['day']);
            ShiftSchedule::factory()->create([
                'user_id' => $employee->id,
                'shift_id' => $reguler->id,
                'work_date' => $workDate,
            ]);

            Carbon::setTestNow(Carbon::create(2026, 12, $case['day'], 8, 0, 0, 'Asia/Jakarta'));

            $res = $this->actingAs($employee)->postJson(route('employee.attendance.clock-in'), [
                'latitude' => -6.18648600,
                'longitude' => 106.82299500,
                'accuracy' => 12.0,
                'photo' => $case['upload'],
            ]);

            $res->assertCreated();
            $attendance = Attendance::query()->findOrFail($res->json('data.id'));

            $this->assertStringEndsWith('.'.$case['expected_ext'], (string) $attendance->photo_in_path);
            Storage::disk('local')->assertExists($attendance->photo_in_path);

            $streamRes = $this->actingAs($employee)
                ->get(route('media.attendance', ['attendance' => $attendance->id, 'type' => 'in']));

            $streamRes->assertOk();
            $this->assertStringStartsWith($case['expected_mime'], (string) $streamRes->headers->get('Content-Type'));

            // Close session at 17:00 so next day test can clock in cleanly
            Carbon::setTestNow(Carbon::create(2026, 12, $case['day'], 17, 0, 0, 'Asia/Jakarta'));
            $this->actingAs($employee)->postJson(route('employee.attendance.clock-out'), [
                'latitude' => -6.18648600,
                'longitude' => 106.82299500,
                'accuracy' => 12.0,
                'photo' => $this->createRealImageUpload('jpeg', 'out-ios.jpg'),
            ])->assertOk();
        }

        // Spoofed fake image (plain text renamed .jpg) MUST still be rejected
        $spoofedPath = tempnam(sys_get_temp_dir(), 'spoof_');
        file_put_contents($spoofedPath, '<?php echo "not an image";');
        $spoofedUpload = new UploadedFile($spoofedPath, 'fake-selfie.jpg', 'image/jpeg', null, true);

        Carbon::setTestNow(Carbon::create(2026, 12, 10, 8, 0, 0, 'Asia/Jakarta'));
        $this->actingAs($employee)->postJson(route('employee.attendance.clock-in'), [
            'latitude' => -6.18648600,
            'longitude' => 106.82299500,
            'accuracy' => 10.0,
            'photo' => $spoofedUpload,
        ])->assertUnprocessable()->assertJsonValidationErrors('photo');

        Carbon::setTestNow();
    }

    private function multipartField(HttpClientRequest $request, string $name): ?string
    {
        foreach ($request->data() as $part) {
            if (is_array($part) && ($part['name'] ?? null) === $name) {
                return isset($part['contents']) ? (string) $part['contents'] : null;
            }
        }

        return null;
    }
}
