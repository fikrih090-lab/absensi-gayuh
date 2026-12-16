<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\OfficeLocation;
use App\Models\Shift;
use App\Models\User;
use App\Services\AttendanceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class FaceLivenessAntiSpoofingTest extends TestCase
{
    use RefreshDatabase;

    private OfficeLocation $office;

    private Shift $shift;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');

        $this->office = OfficeLocation::factory()->create([
            'name' => 'Kantor Pusat GayuhNet',
            'latitude' => -6.2000000,
            'longitude' => 106.8166667,
            'radius_meters' => 150,
        ]);

        $this->shift = Shift::factory()->create([
            'name' => 'Reguler',
            'start_time' => '08:00:00',
            'end_time' => '17:00:00',
            'is_overnight' => false,
        ]);
    }

    public function test_local_68_landmark_model_and_active_liveness_modules_exist_without_cdn(): void
    {
        $this->assertFileExists(public_path('models/face-api/tiny_face_detector_model-weights_manifest.json'));
        $this->assertFileExists(public_path('models/face-api/tiny_face_detector_model.bin'));
        $this->assertFileExists(public_path('models/face-api/face_landmark_68_tiny_model-weights_manifest.json'));
        $this->assertFileExists(public_path('models/face-api/face_landmark_68_tiny_model.bin'));
        $this->assertFileExists(public_path('models/face-api/face_recognition_model-weights_manifest.json'));
        $this->assertFileExists(public_path('models/face-api/face_recognition_model.bin'));

        $livenessJs = (string) file_get_contents(resource_path('js/attendance/liveness-verifier.js'));
        $this->assertStringContainsString('eyeAspectRatio', $livenessJs);
        $this->assertStringContainsString('turn_left', $livenessJs);
        $this->assertStringContainsString('turn_right', $livenessJs);
        $this->assertStringContainsString('STATIC_FRAME_DIFF_THRESHOLD', $livenessJs);
        $this->assertStringContainsString('MAX_SINGLE_TICK_JUMP_RATIO', $livenessJs);
        $this->assertStringNotContainsString('mouth_open', $livenessJs);

        $captureJs = (string) file_get_contents(resource_path('js/attendance-capture.js'));
        $this->assertStringContainsString('createLivenessSession', $captureJs);
        $this->assertStringContainsString('livenessReadyForCapture', $captureJs);
        $this->assertStringContainsString('liveness_status', $captureJs);
        $this->assertStringNotContainsString('faceWarningAcknowledged', $captureJs);
    }

    public function test_server_rejects_spoof_suspected_or_incomplete_liveness_proofs(): void
    {
        $employee = User::factory()->create([
            'default_office_id' => $this->office->id,
        ]);

        Carbon::setTestNow(Carbon::create(2026, 12, 16, 7, 55, 0, 'Asia/Jakarta'));

        // Spoof suspected (e.g. static photo on 2nd phone) -> 422 rejected
        $this->actingAs($employee)
            ->postJson(route('employee.attendance.clock-in'), [
                'latitude' => -6.2000000,
                'longitude' => 106.8166667,
                'accuracy' => 10,
                'photo' => $this->makeValidJpeg(),
                'liveness_status' => 'spoof_suspected',
                'liveness_score' => 0,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['photo']);

        // Failed liveness -> 422 rejected
        $this->actingAs($employee)
            ->postJson(route('employee.attendance.clock-in'), [
                'latitude' => -6.2000000,
                'longitude' => 106.8166667,
                'accuracy' => 10,
                'photo' => $this->makeValidJpeg(),
                'liveness_status' => 'failed',
                'liveness_score' => 20,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['photo']);

        // Tampered "verified" claim with empty challenge or low score -> 422 rejected
        $this->actingAs($employee)
            ->postJson(route('employee.attendance.clock-in'), [
                'latitude' => -6.2000000,
                'longitude' => 106.8166667,
                'accuracy' => 10,
                'photo' => $this->makeValidJpeg(),
                'liveness_status' => 'verified',
                'liveness_challenges' => '',
                'liveness_score' => 90,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['photo']);

        $this->actingAs($employee)
            ->postJson(route('employee.attendance.clock-in'), [
                'latitude' => -6.2000000,
                'longitude' => 106.8166667,
                'accuracy' => 10,
                'photo' => $this->makeValidJpeg(),
                'liveness_status' => 'verified',
                'liveness_challenges' => 'turn_left',
                'liveness_score' => 30,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['photo']);

        $this->assertDatabaseCount('attendances', 0);

        Carbon::setTestNow();
    }

    public function test_verified_one_step_liveness_succeeds_cleanly_and_fallback_flags_for_hrd_review(): void
    {
        $verifiedUser = User::factory()->create([
            'default_office_id' => $this->office->id,
        ]);
        $legacyUser = User::factory()->create([
            'default_office_id' => $this->office->id,
        ]);

        Carbon::setTestNow(Carbon::create(2026, 12, 16, 7, 58, 0, 'Asia/Jakarta'));

        // Valid 1-step natural 3D liveness passes cleanly with zero flag
        $this->actingAs($verifiedUser)
            ->postJson(route('employee.attendance.clock-in'), [
                'latitude' => -6.2000000,
                'longitude' => 106.8166667,
                'accuracy' => 10,
                'photo' => $this->makeValidJpeg(),
                'liveness_status' => 'verified',
                'liveness_challenges' => 'turn_right',
                'liveness_score' => 90,
            ])
            ->assertCreated();

        $cleanRecord = Attendance::query()->where('user_id', $verifiedUser->id)->firstOrFail();
        $this->assertFalse((bool) $cleanRecord->is_flagged);
        $this->assertNull($cleanRecord->flag_reason);

        // Fallback device (from a distinct IP so shared-device anti-fraud does not overlap) is auto-flagged for HRD review
        $this->actingAs($legacyUser)
            ->withServerVariables(['REMOTE_ADDR' => '10.10.10.22'])
            ->postJson(route('employee.attendance.clock-in'), [
                'latitude' => -6.2000000,
                'longitude' => 106.8166667,
                'accuracy' => 10,
                'photo' => $this->makeValidJpeg(),
                'liveness_status' => 'fallback',
                'liveness_score' => 0,
            ])
            ->assertCreated();

        $flaggedRecord = Attendance::query()->where('user_id', $legacyUser->id)->firstOrFail();
        $this->assertTrue((bool) $flaggedRecord->is_flagged);
        $this->assertSame(AttendanceService::LIVENESS_FALLBACK_REASON, $flaggedRecord->flag_reason);

        Carbon::setTestNow();
    }

    public function test_one_time_face_enrollment_locks_self_overwrite_enforces_1_to_1_matching_and_allows_admin_reset(): void
    {
        $admin = User::factory()->admin()->create(['default_office_id' => $this->office->id]);
        $employee = User::factory()->create(['default_office_id' => $this->office->id]);
        $hrd = User::factory()->hrd()->create(['default_office_id' => $this->office->id]);

        $ownerVectorA = $this->makeDescriptor(0.15);
        $ownerVectorB = $this->makeDescriptor(0.155);
        $ownerVectorC = $this->makeDescriptor(0.148);
        $impostorVector = $this->makeDescriptor(-0.25);

        // 1. Mixed-person inconsistent enrollment is rejected (422)
        $this->actingAs($employee)
            ->postJson(route('employee.attendance.enroll-face'), [
                'descriptors' => [$ownerVectorA, $impostorVector],
                'liveness_status' => 'verified',
                'liveness_challenges' => 'turn_left',
                'liveness_score' => 90,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['descriptors']);

        // 2. Clean 1-time enrollment succeeds (201) and hides raw descriptors in model array serialization
        $this->actingAs($employee)
            ->postJson(route('employee.attendance.enroll-face'), [
                'descriptors' => [$ownerVectorA, $ownerVectorB, $ownerVectorC],
                'liveness_status' => 'verified',
                'liveness_challenges' => 'turn_left',
                'liveness_score' => 90,
            ])
            ->assertCreated()
            ->assertJsonPath('data.face_enrolled', true)
            ->assertJsonPath('data.samples_count', 3);

        $employee->refresh();
        $this->assertTrue($employee->hasFaceEnrolled());
        $this->assertArrayNotHasKey('face_descriptors', $employee->toArray());

        // 3. Employee cannot self-overwrite enrolled face (locked until Admin/HRD resets)
        $this->actingAs($employee)
            ->postJson(route('employee.attendance.enroll-face'), [
                'descriptors' => [$impostorVector],
                'liveness_status' => 'verified',
                'liveness_challenges' => 'blink',
                'liveness_score' => 90,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['descriptors']);

        Carbon::setTestNow(Carbon::create(2026, 12, 16, 7, 55, 0, 'Asia/Jakarta'));

        // 4. Impostor face (distance > 0.65) is strictly rejected on clock-in (422)
        $this->actingAs($employee)
            ->postJson(route('employee.attendance.clock-in'), [
                'latitude' => -6.2000000,
                'longitude' => 106.8166667,
                'accuracy' => 10,
                'photo' => $this->makeValidJpeg(),
                'liveness_status' => 'verified',
                'liveness_challenges' => 'turn_right',
                'liveness_score' => 90,
                'face_descriptor' => json_encode($impostorVector),
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['photo']);

        // 5. Missing face descriptor when enrolled + verified liveness is rejected (422)
        $this->actingAs($employee)
            ->postJson(route('employee.attendance.clock-in'), [
                'latitude' => -6.2000000,
                'longitude' => 106.8166667,
                'accuracy' => 10,
                'photo' => $this->makeValidJpeg(),
                'liveness_status' => 'verified',
                'liveness_challenges' => 'turn_right',
                'liveness_score' => 90,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['photo']);

        // 6. Genuine owner face (distance <= 0.56) passes cleanly with zero flag
        $this->actingAs($employee)
            ->postJson(route('employee.attendance.clock-in'), [
                'latitude' => -6.2000000,
                'longitude' => 106.8166667,
                'accuracy' => 10,
                'photo' => $this->makeValidJpeg(),
                'liveness_status' => 'verified',
                'liveness_challenges' => 'turn_right',
                'liveness_score' => 90,
                'face_descriptor' => json_encode($this->makeDescriptor(0.152)),
            ])
            ->assertCreated();

        $att = Attendance::query()->where('user_id', $employee->id)->firstOrFail();
        $this->assertFalse((bool) $att->is_flagged);

        // 7. Borderline lighting face (0.56 < distance <= 0.65) passes on HRD self-enrollment and auto-flags for HRD review
        $this->actingAs($hrd)
            ->postJson(route('admin.attendance.enroll-face'), [
                'descriptors' => [$this->makeDescriptor(0.10)],
                'liveness_status' => 'verified',
                'liveness_challenges' => 'blink',
                'liveness_score' => 90,
            ])
            ->assertCreated();

        // Distance of sqrt(128 * (0.053)^2) ~= 0.5996 -> strictly between 0.56 and 0.65
        $this->actingAs($hrd)
            ->withServerVariables(['REMOTE_ADDR' => '10.20.30.40'])
            ->postJson(route('admin.attendance.clock-in'), [
                'latitude' => -6.2000000,
                'longitude' => 106.8166667,
                'accuracy' => 10,
                'photo' => $this->makeValidJpeg(),
                'liveness_status' => 'verified',
                'liveness_challenges' => 'blink',
                'liveness_score' => 90,
                'face_descriptor' => json_encode($this->makeDescriptor(0.153)),
            ])
            ->assertCreated();

        $hrdAtt = Attendance::query()->where('user_id', $hrd->id)->firstOrFail();
        $this->assertTrue((bool) $hrdAtt->is_flagged);
        $this->assertStringContainsString('Kemiripan wajah di batas toleransi', (string) $hrdAtt->flag_reason);

        // 8. Non-management employee cannot reset face; Admin resets employee face cleanly
        $this->actingAs($employee)
            ->post(route('admin.employees.reset-face', $employee))
            ->assertForbidden();

        $this->actingAs($admin)
            ->post(route('admin.employees.reset-face', $employee))
            ->assertRedirect(route('admin.employees.index'));

        $employee->refresh();
        $this->assertFalse($employee->hasFaceEnrolled());

        // After Admin reset, employee can enroll again cleanly
        $this->actingAs($employee)
            ->postJson(route('employee.attendance.enroll-face'), [
                'descriptors' => [$this->makeDescriptor(0.20)],
                'liveness_status' => 'verified',
                'liveness_challenges' => 'turn_left',
                'liveness_score' => 90,
            ])
            ->assertCreated();

        Carbon::setTestNow();
    }

    /**
     * @return list<float>
     */
    private function makeDescriptor(float $fill): array
    {
        return array_fill(0, 128, $fill);
    }

    private function makeValidJpeg(): UploadedFile
    {
        $image = imagecreatetruecolor(120, 120);
        $bg = imagecolorallocate($image, 45, 54, 82);
        imagefill($image, 0, 0, $bg);

        ob_start();
        imagejpeg($image, null, 85);
        $bytes = (string) ob_get_clean();
        imagedestroy($image);

        return UploadedFile::fake()->createWithContent('selfie.jpg', $bytes);
    }
}
