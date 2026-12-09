<?php

namespace Tests\Feature;

use App\Jobs\SendAttendanceTelegramNotificationJob;
use App\Models\Attendance;
use App\Models\AttendanceCheckout;
use App\Models\OfficeLocation;
use App\Models\Shift;
use App\Models\ShiftSchedule;
use App\Models\TelegramGroup;
use App\Models\User;
use App\Services\TelegramNotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ClockOutTelegramPhotoAndFaceDetectorTest extends TestCase
{
    use RefreshDatabase;

    private function createRealImageUpload(string $format, string $filename): UploadedFile
    {
        $tmpPath = tempnam(sys_get_temp_dir(), 'tg_out_');
        $image = imagecreatetruecolor(180, 140);
        $bg = imagecolorallocate($image, 58, 72, 110);
        imagefill($image, 0, 0, $bg);

        if ($format === 'webp') {
            imagewebp($image, $tmpPath, 80);
            $mime = 'image/webp';
        } elseif ($format === 'png') {
            imagepng($image, $tmpPath);
            $mime = 'image/png';
        } else {
            imagejpeg($image, $tmpPath, 85);
            $mime = 'image/jpeg';
        }

        imagedestroy($image);

        return new UploadedFile($tmpPath, $filename, $mime, null, true);
    }

    public function test_clock_out_sends_telegram_send_photo_with_attachment_for_hrd_noc_helpdesk_and_regular_staff(): void
    {
        Storage::fake('local');
        Http::fake([
            'https://api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 901]], 200),
        ]);

        config()->set('services.telegram.enabled', true);
        config()->set('services.telegram.bot_token', '999999:TEST_SECRET_TOKEN_ABC');
        config()->set('services.telegram.chat_id', '-100999000111');
        config()->set('services.telegram.use_queue', false);

        $office = OfficeLocation::factory()->create([
            'name' => 'Kantor Pusat GayuhNet',
            'latitude' => -6.18648600,
            'longitude' => 106.82299500,
            'radius_meters' => 150,
            'is_active' => true,
        ]);

        $regulerShift = Shift::factory()->create([
            'name' => 'Reguler',
            'start_time' => '08:00:00',
            'end_time' => '17:00:00',
            'is_overnight' => false,
        ]);

        $pagiShift = Shift::factory()->create([
            'name' => 'Pagi',
            'start_time' => '07:00:00',
            'end_time' => '15:00:00',
            'is_overnight' => false,
        ]);

        $hrdGroup = TelegramGroup::query()->create([
            'name' => 'Grup Manajemen HRD',
            'telegram_chat_id' => '-100111222333',
            'is_active' => true,
        ]);
        $hrdGroup->syncDivisions(['HRD']);

        $nocGroup = TelegramGroup::query()->create([
            'name' => 'Grup NOC & Helpdesk',
            'telegram_chat_id' => '-100444555666',
            'telegram_message_thread_id' => '42',
            'is_active' => true,
        ]);
        $nocGroup->syncDivisions(['NOC', 'Helpdesk']);

        // 4 distinct accounts covering HRD role fallback, NOC, HelpDesk casing, and default-chat regular staff
        $hrdUser = User::factory()->hrd()->create([
            'name' => 'Siti HRD',
            'division' => 'HRD & GA',
            'default_office_id' => $office->id,
        ]);
        $nocUser = User::factory()->create([
            'name' => 'Raka NOC',
            'division' => 'NOC',
            'default_office_id' => $office->id,
        ]);
        $helpdeskUser = User::factory()->create([
            'name' => 'Tia HelpDesk',
            'division' => 'HelpDesk',
            'default_office_id' => $office->id,
        ]);
        $staffUser = User::factory()->create([
            'name' => 'Doni Finance',
            'division' => 'Finance',
            'default_office_id' => $office->id,
        ]);

        foreach ([$hrdUser, $staffUser] as $user) {
            ShiftSchedule::factory()->create([
                'user_id' => $user->id,
                'shift_id' => $regulerShift->id,
                'work_date' => '2026-12-09',
            ]);
        }

        // Seed open attendances at 08:00 WIB
        Carbon::setTestNow(Carbon::create(2026, 12, 9, 8, 0, 0, 'Asia/Jakarta'));

        $accounts = [
            ['user' => $hrdUser, 'shift' => $regulerShift, 'route' => route('admin.attendance.clock-out'), 'expected_chat' => '-100111222333', 'format' => 'webp'],
            ['user' => $nocUser, 'shift' => $pagiShift, 'route' => route('employee.attendance.clock-out'), 'expected_chat' => '-100444555666', 'format' => 'jpeg'],
            ['user' => $helpdeskUser, 'shift' => $pagiShift, 'route' => route('employee.attendance.clock-out'), 'expected_chat' => '-100444555666', 'format' => 'png'],
            ['user' => $staffUser, 'shift' => $regulerShift, 'route' => route('employee.attendance.clock-out'), 'expected_chat' => '-100999000111', 'format' => 'webp'],
        ];

        $attendances = [];
        foreach ($accounts as $item) {
            $attendances[$item['user']->id] = Attendance::factory()->openSession()->create([
                'user_id' => $item['user']->id,
                'office_id' => $office->id,
                'shift_id' => $item['shift']->id,
                'work_date' => '2026-12-09',
                'clock_in_at' => Carbon::create(2026, 12, 9, 8, 0, 0, 'Asia/Jakarta'),
            ]);
        }

        // Clock-out all 4 accounts at 17:15 WIB and run job handler explicitly to assert sendPhoto payloads
        Carbon::setTestNow(Carbon::create(2026, 12, 9, 17, 15, 0, 'Asia/Jakarta'));
        $telegramService = app(TelegramNotificationService::class);

        foreach ($accounts as $item) {
            $user = $item['user'];
            $this->actingAs($user)
                ->postJson($item['route'], [
                    'latitude' => -6.18649000,
                    'longitude' => 106.82299800,
                    'accuracy' => 10.0,
                    'client_stamped' => 1,
                    'photo' => $this->createRealImageUpload($item['format'], "out-{$user->id}.{$item['format']}"),
                ])
                ->assertOk()
                ->assertJsonPath('data.is_late', false)
                ->assertJsonPath('data.late_minutes', 0);

            $att = $attendances[$user->id];
            $checkout = AttendanceCheckout::query()->where('attendance_id', $att->id)->first();
            $this->assertNotNull($checkout);
            $this->assertNotEmpty($checkout->photo_out_path);

            // Execute job directly (same path used by terminating callback & queue worker)
            (new SendAttendanceTelegramNotificationJob($att->id, 'clock_out', null))->handle($telegramService);
        }

        foreach ($accounts as $item) {
            $userName = $item['user']->name;
            $expectedChat = $item['expected_chat'];

            Http::assertSent(function (HttpClientRequest $request) use ($userName, $expectedChat): bool {
                if (! str_contains($request->url(), '/sendPhoto')) {
                    return false;
                }

                $body = $request->body();

                return str_contains($body, 'name="photo"')
                    && str_contains($body, $expectedChat)
                    && str_contains($body, 'ABSEN PULANG (CLOCK-OUT)')
                    && str_contains($body, $userName);
            });
        }

        Carbon::setTestNow();
    }

    public function test_clock_out_falls_back_to_send_message_when_send_photo_fails_without_breaking_clock_out(): void
    {
        Storage::fake('local');
        Http::fake([
            'https://api.telegram.org/*/sendPhoto' => Http::response(['ok' => false, 'description' => 'Bad Request: PHOTO_INVALID_DIMENSIONS'], 400),
            'https://api.telegram.org/*/sendMessage' => Http::response(['ok' => true, 'result' => ['message_id' => 902]], 200),
        ]);

        config()->set('services.telegram.enabled', true);
        config()->set('services.telegram.bot_token', '888888:SECRET_FALLBACK_TOKEN');
        config()->set('services.telegram.chat_id', '-100777888999');
        config()->set('services.telegram.use_queue', false);

        $office = OfficeLocation::factory()->create([
            'latitude' => -6.18648600,
            'longitude' => 106.82299500,
            'radius_meters' => 150,
        ]);
        $shift = Shift::factory()->create([
            'name' => 'Reguler',
            'start_time' => '08:00:00',
            'end_time' => '17:00:00',
        ]);
        $employee = User::factory()->create([
            'name' => 'Andi Fallback Telegram',
            'division' => 'Operasional',
            'default_office_id' => $office->id,
        ]);

        $attendance = Attendance::factory()->openSession()->create([
            'user_id' => $employee->id,
            'office_id' => $office->id,
            'shift_id' => $shift->id,
            'work_date' => '2026-12-09',
            'clock_in_at' => Carbon::create(2026, 12, 9, 8, 0, 0, 'Asia/Jakarta'),
        ]);

        Carbon::setTestNow(Carbon::create(2026, 12, 9, 17, 5, 0, 'Asia/Jakarta'));

        $this->actingAs($employee)
            ->postJson(route('employee.attendance.clock-out'), [
                'latitude' => -6.18649000,
                'longitude' => 106.82299800,
                'accuracy' => 12.0,
                'photo' => $this->createRealImageUpload('jpeg', 'fallback-out.jpg'),
            ])
            ->assertOk();

        $sent = app(TelegramNotificationService::class)->sendAttendanceNotification($attendance, 'clock_out');
        $this->assertTrue($sent);

        Http::assertSent(fn (HttpClientRequest $req): bool => str_contains($req->url(), '/sendPhoto'));
        Http::assertSent(fn (HttpClientRequest $req): bool => str_contains($req->url(), '/sendMessage')
            && str_contains((string) ($req['text'] ?? ''), 'ABSEN PULANG (CLOCK-OUT)')
            && str_contains((string) ($req['text'] ?? ''), 'Andi Fallback Telegram'));

        Carbon::setTestNow();
    }

    public function test_camera_page_and_local_face_detector_assets_are_present_without_external_cdn(): void
    {
        $office = OfficeLocation::factory()->create();
        $employee = User::factory()->create(['default_office_id' => $office->id]);
        $hrd = User::factory()->hrd()->create(['default_office_id' => $office->id]);

        // Local TinyFaceDetector weights exist in public/models/face-api (zero external CDN dependency)
        $this->assertFileExists(public_path('models/face-api/tiny_face_detector_model-weights_manifest.json'));
        $this->assertFileExists(public_path('models/face-api/tiny_face_detector_model.bin'));

        $detectorJs = (string) file_get_contents(resource_path('js/face-detector.js'));
        $this->assertStringContainsString('FaceDetector', $detectorJs);
        $this->assertStringContainsString('@vladmandic/face-api', $detectorJs);
        $this->assertStringNotContainsString('https://cdn.', $detectorJs);
        $this->assertStringNotContainsString('unpkg.com', $detectorJs);

        $captureJs = (string) file_get_contents(resource_path('js/attendance-capture.js'));
        $this->assertStringContainsString('Wajah terdeteksi', $captureJs);
        $this->assertStringContainsString('Arahkan wajah ke kamera', $captureJs);
        $this->assertStringContainsString('stopFaceDetection', $captureJs);

        $this->actingAs($employee)
            ->get(route('employee.attendance.index'))
            ->assertOk()
            ->assertSee('faceOverlayEl', false)
            ->assertSee('faceModelUrl', false)
            ->assertSee('face-api', false)
            ->assertSee('Arahkan wajah ke kamera');

        $this->actingAs($hrd)
            ->get(route('admin.attendance.self'))
            ->assertOk()
            ->assertSee('faceOverlayEl', false)
            ->assertSee('faceModelUrl', false)
            ->assertSee('face-api', false);
    }
}
