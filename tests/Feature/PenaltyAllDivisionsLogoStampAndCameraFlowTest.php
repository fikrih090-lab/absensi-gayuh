<?php

namespace Tests\Feature;

use App\Enums\AttendanceStatus;
use App\Enums\PenaltyRuleType;
use App\Enums\UserRole;
use App\Models\Attendance;
use App\Models\AttendancePenalty;
use App\Models\OfficeLocation;
use App\Models\PenaltyRule;
use App\Models\Shift;
use App\Models\ShiftSchedule;
use App\Models\User;
use App\Services\AttendancePhotoService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PenaltyAllDivisionsLogoStampAndCameraFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_late_penalty_applies_uniformly_across_all_divisions_while_early_and_on_time_clock_ins_incur_zero_penalty(): void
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

        $pagi = Shift::factory()->create([
            'name' => 'Pagi',
            'start_time' => '07:00:00',
            'end_time' => '15:00:00',
            'late_tolerance_minutes' => 15,
            'is_overnight' => false,
        ]);

        PenaltyRule::query()->create([
            'code' => 'late_tier_all_div',
            'name' => 'Telat 1-60 Menit Semua Divisi',
            'rule_type' => PenaltyRuleType::LateTiered,
            'min_late_minutes' => 1,
            'max_late_minutes' => 60,
            'amount' => 20000,
            'leave_deduction_days' => 0,
            'is_active' => true,
        ]);

        $divisions = [
            ['division' => 'Engineering', 'role' => UserRole::Employee, 'dynamic' => false, 'flexible' => false],
            ['division' => 'NOC', 'role' => UserRole::Employee, 'dynamic' => true, 'flexible' => false],
            ['division' => 'Helpdesk', 'role' => UserRole::Employee, 'dynamic' => true, 'flexible' => false],
            ['division' => 'Admin', 'role' => UserRole::Employee, 'dynamic' => true, 'flexible' => false],
            ['division' => 'Finance', 'role' => UserRole::Employee, 'dynamic' => false, 'flexible' => false],
            ['division' => 'Sales', 'role' => UserRole::Employee, 'dynamic' => false, 'flexible' => true],
            ['division' => 'Engineering (Magang)', 'role' => UserRole::Intern, 'dynamic' => false, 'flexible' => false],
            ['division' => 'HRD', 'role' => UserRole::Hrd, 'dynamic' => false, 'flexible' => false],
        ];

        foreach ($divisions as $index => $spec) {
            $user = User::factory()->create([
                'name' => "User {$spec['division']}",
                'role' => $spec['role'],
                'division' => $spec['division'],
                'is_flexible_location' => $spec['flexible'],
                'default_office_id' => $office->id,
            ]);

            if (! $spec['dynamic']) {
                ShiftSchedule::factory()->create([
                    'user_id' => $user->id,
                    'shift_id' => $reguler->id,
                    'work_date' => '2026-12-08',
                ]);
            }

            $route = $spec['role'] === UserRole::Hrd
                ? route('admin.attendance.clock-in')
                : route('employee.attendance.clock-in');

            // 1. Early clock-in (<= shift start) incurs ZERO late minutes and ZERO penalty
            $earlyTime = $spec['dynamic']
                ? Carbon::create(2026, 12, 8, 6, 45, 0, 'Asia/Jakarta')
                : Carbon::create(2026, 12, 8, 7, 45, 0, 'Asia/Jakarta');
            Carbon::setTestNow($earlyTime);

            $payload = [
                'latitude' => -6.18648600,
                'longitude' => 106.82299500,
                'accuracy' => 10.0,
                'client_stamped' => 1,
                'photo' => $this->createSolidImageUpload('jpeg', 160, 120, "early-{$index}.jpg"),
            ];
            if ($spec['dynamic']) {
                $payload['shift_id'] = $pagi->id;
            }

            $this->actingAs($user)->postJson($route, $payload)
                ->assertCreated()
                ->assertJsonPath('data.late_minutes', 0)
                ->assertJsonPath('data.status', AttendanceStatus::Present->value);

            $this->assertSame(0, AttendancePenalty::query()->where('user_id', $user->id)->count(), "Early clock-in must not penalize {$spec['division']}");

            // 2. Late re-clock-in (+25 min past tolerance) triggers active penalty for EVERY division
            $lateTime = $spec['dynamic']
                ? Carbon::create(2026, 12, 8, 7, 40, 0, 'Asia/Jakarta')
                : Carbon::create(2026, 12, 8, 8, 40, 0, 'Asia/Jakarta');
            Carbon::setTestNow($lateTime);

            $payload['photo'] = $this->createSolidImageUpload('jpeg', 160, 120, "late-{$index}.jpg");
            $this->actingAs($user)->postJson($route, $payload)
                ->assertCreated()
                ->assertJsonPath('data.late_minutes', 25)
                ->assertJsonPath('data.status', AttendanceStatus::Late->value);

            $penalty = AttendancePenalty::query()->where('user_id', $user->id)->first();
            $this->assertNotNull($penalty, "Late penalty must be recorded for division {$spec['division']}");
            $this->assertSame(20000.0, (float) $penalty->amount);
            $this->assertSame(25, $penalty->late_minutes);
        }

        Carbon::setTestNow();
    }

    public function test_backend_photo_service_stamps_gayuhnet_logo_and_falls_back_safely_if_logo_missing(): void
    {
        Storage::fake('local');

        $photoService = app(AttendancePhotoService::class);
        $this->assertNotNull($photoService->resolveBrandLogoPath());

        // Solid dark blue 320x240 JPEG uploaded WITHOUT client_stamped gets GayuhNet white-badge logo stamp
        $rawUpload = $this->createSolidImageUpload('jpeg', 320, 240, 'unstamped.jpg');
        $storedPath = $photoService->store($rawUpload, Carbon::create(2026, 12, 8, 8, 0, 0, 'Asia/Jakarta'), false);

        Storage::disk('local')->assertExists($storedPath);
        $storedBytes = Storage::disk('local')->get($storedPath);
        $decoded = imagecreatefromstring($storedBytes);
        $this->assertNotFalse($decoded);

        // Bottom-right logo badge area should contain bright white pixels from the logo card (not dark solid blue 37,44,66)
        $rgb = imagecolorat($decoded, 320 - 16, 240 - 14);
        $r = ($rgb >> 16) & 0xFF;
        $g = ($rgb >> 8) & 0xFF;
        $b = $rgb & 0xFF;
        imagedestroy($decoded);
        $this->assertGreaterThan(200, $r);
        $this->assertGreaterThan(200, $g);
        $this->assertGreaterThan(200, $b);

        // Missing logo fallback must NEVER fail attendance photo storage
        $fallbackService = new class extends AttendancePhotoService
        {
            public function resolveBrandLogoPath(): ?string
            {
                return null;
            }
        };

        $fallbackUpload = $this->createSolidImageUpload('jpeg', 320, 240, 'fallback-no-logo.jpg');
        $fallbackPath = $fallbackService->store($fallbackUpload, Carbon::create(2026, 12, 8, 8, 1, 0, 'Asia/Jakarta'), false);
        Storage::disk('local')->assertExists($fallbackPath);
    }

    public function test_attendance_page_requires_action_selection_before_opening_fullscreen_camera_and_exposes_gayuhnet_logo(): void
    {
        $office = OfficeLocation::factory()->create(['is_active' => true]);
        Shift::factory()->create(['name' => 'Pagi', 'start_time' => '07:00:00', 'end_time' => '15:00:00']);
        Shift::factory()->create(['name' => 'Siang', 'start_time' => '14:00:00', 'end_time' => '22:00:00']);
        Shift::factory()->create(['name' => 'Malam', 'start_time' => '22:00:00', 'end_time' => '06:00:00', 'is_overnight' => true]);

        $nocUser = User::factory()->create([
            'division' => 'NOC',
            'default_office_id' => $office->id,
        ]);

        $response = $this->actingAs($nocUser)->get(route('employee.attendance.index'));

        $response->assertOk()
            ->assertSee('Kamera Selfie Langsung')
            ->assertSee('Absen Masuk')
            ->assertSee('Absen Pulang')
            ->assertSee('Pilih Absen Masuk atau Absen Pulang Terlebih Dahulu')
            ->assertSee('Pilih Shift Masuk (Otomatis / Manual)')
            ->assertSee('images/logo-gayuh.png', false)
            ->assertSee('Stamp GayuhNet')
            ->assertSee('w-screen h-dvh', false)
            ->assertSee('object-contain', false)
            ->assertSee('openCameraForSelectedAction()', false)
            ->assertSee('switchCamera()', false)
            ->assertSee('closeCamera()', false)
            ->assertSee('applyZoom($event.target.value)', false)
            ->assertSee('Ganti kamera depan atau belakang');

        // Confirm attendance-capture.js uses natural camera framing, optional zoom, and logo-only right stamp (no map)
        $jsSource = file_get_contents(resource_path('js/attendance-capture.js'));
        $this->assertIsString($jsSource);
        $this->assertStringContainsString('openCameraForSelectedAction()', $jsSource);
        $this->assertStringContainsString('drawBrandLogoStamp', $jsSource);
        $this->assertStringNotContainsString('drawMiniMapStamp', $jsSource);
        $this->assertStringContainsString('syncCameraZoomCapabilities', $jsSource);
        $this->assertStringContainsString('client_stamped', $jsSource);
    }

    private function createSolidImageUpload(string $format, int $width, int $height, string $filename): UploadedFile
    {
        $image = imagecreatetruecolor($width, $height);
        $bg = imagecolorallocate($image, 37, 44, 66);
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
}
