<?php

namespace Tests\Feature;

use App\Enums\AttendanceStatus;
use App\Models\Attendance;
use App\Models\AttendanceClockInLog;
use App\Models\AttendancePenalty;
use App\Models\OfficeLocation;
use App\Models\PenaltyRule;
use App\Models\Shift;
use App\Models\User;
use App\Services\AttendanceReportService;
use App\Services\AttendanceService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class NightShiftMidnightStartAndReclockInCorrectionTest extends TestCase
{
    use RefreshDatabase;

    private function createRealWebpUpload(string $filename = 'selfie.webp'): UploadedFile
    {
        $tmpPath = tempnam(sys_get_temp_dir(), 'ns00_');
        $image = imagecreatetruecolor(160, 120);
        $bg = imagecolorallocate($image, 58, 72, 110);
        imagefill($image, 0, 0, $bg);
        imagewebp($image, $tmpPath, 75);
        imagedestroy($image);

        return new UploadedFile($tmpPath, $filename, 'image/webp', null, true);
    }

    public function test_noc_and_helpdesk_night_shift_00_00_to_08_00_before_or_after_midnight_is_never_marked_late_across_all_accounts(): void
    {
        Storage::fake('local');

        PenaltyRule::factory()->lateTiered(1, 1440, 50000)->create(['is_active' => true]);

        $office = OfficeLocation::factory()->create([
            'latitude' => -6.18648600,
            'longitude' => 106.82299500,
            'radius_meters' => 150,
        ]);

        Shift::factory()->create([
            'name' => 'Pagi',
            'start_time' => '08:00:00',
            'end_time' => '16:00:00',
            'is_overnight' => false,
        ]);
        Shift::factory()->create([
            'name' => 'Siang',
            'start_time' => '16:00:00',
            'end_time' => '23:59:00',
            'is_overnight' => false,
        ]);
        $malamShift = Shift::factory()->create([
            'name' => 'Malam',
            'start_time' => '00:00:00',
            'end_time' => '08:00:00',
            'late_tolerance_minutes' => 15,
            'is_overnight' => false,
        ]);

        $noc1 = User::factory()->create(['name' => 'NOC Satu', 'division' => 'NOC', 'default_office_id' => $office->id]);
        $noc2 = User::factory()->create(['name' => 'NOC Dua', 'division' => ' noc ', 'default_office_id' => $office->id]);
        $hlp1 = User::factory()->create(['name' => 'Helpdesk Satu', 'division' => 'Helpdesk', 'default_office_id' => $office->id]);
        $hlp2 = User::factory()->create(['name' => 'Helpdesk Dua', 'division' => 'HelpDesk', 'default_office_id' => $office->id]);

        // At 23:30 WIB on Dec 9, Shift Malam 00:00-08:00 is automatically recommended (not Shift Siang).
        $options = app(AttendanceService::class)->getDynamicShiftOptionsForMoment(
            CarbonImmutable::create(2026, 12, 9, 23, 30, 0, 'Asia/Jakarta')
        );
        $recommended = collect($options)->firstWhere('recommended', true);
        $this->assertSame($malamShift->id, $recommended['id']);

        // 1. NOC 1 & Helpdesk 1 clock in EARLY at 23:45 WIB (below 00:00 start!) -> work_date Dec 10, Present, 0 late, 0 penalty.
        Carbon::setTestNow(Carbon::create(2026, 12, 9, 23, 45, 0, 'Asia/Jakarta'));

        foreach ([$noc1, $hlp1] as $earlyUser) {
            $this->actingAs($earlyUser)
                ->postJson(route('employee.attendance.clock-in'), [
                    'latitude' => -6.18649000,
                    'longitude' => 106.82299800,
                    'accuracy' => 10.0,
                    'shift_id' => $malamShift->id,
                    'photo' => $this->createRealWebpUpload("early-{$earlyUser->id}.webp"),
                ])
                ->assertCreated()
                ->assertJsonPath('data.work_date', '2026-12-10')
                ->assertJsonPath('data.shift_id', $malamShift->id)
                ->assertJsonPath('data.status', AttendanceStatus::Present->value)
                ->assertJsonPath('data.late_minutes', 0)
                ->assertJsonPath('data.is_night', true)
                ->assertJsonPath('data.midnight_checkpoints.eligible', true);
        }

        // 2. NOC 2 & HelpDesk 2 clock in at 00:10 WIB on Dec 10 -> work_date Dec 10, Present, 0 late, 0 penalty.
        Carbon::setTestNow(Carbon::create(2026, 12, 10, 0, 10, 0, 'Asia/Jakarta'));

        foreach ([$noc2, $hlp2] as $afterMidnightUser) {
            $this->actingAs($afterMidnightUser)
                ->postJson(route('employee.attendance.clock-in'), [
                    'latitude' => -6.18649000,
                    'longitude' => 106.82299800,
                    'accuracy' => 10.0,
                    'shift_id' => $malamShift->id,
                    'photo' => $this->createRealWebpUpload("after-{$afterMidnightUser->id}.webp"),
                ])
                ->assertCreated()
                ->assertJsonPath('data.work_date', '2026-12-10')
                ->assertJsonPath('data.shift_id', $malamShift->id)
                ->assertJsonPath('data.status', AttendanceStatus::Present->value)
                ->assertJsonPath('data.late_minutes', 0)
                ->assertJsonPath('data.midnight_checkpoints.eligible', true);
        }

        // Zero late penalties across all 4 NOC & Helpdesk accounts!
        $this->assertSame(0, AttendancePenalty::query()->count());

        // Verify checkpoints & clock-out work seamlessly for NOC 1 on Dec 10 (03:00, 06:00, 08:05)
        Carbon::setTestNow(Carbon::create(2026, 12, 10, 3, 5, 0, 'Asia/Jakarta'));
        $this->actingAs($noc1)->postJson(route('employee.attendance.midnight-check'), [
            'slot' => 1,
            'latitude' => -6.18649000,
            'longitude' => 106.82299800,
            'accuracy' => 10.0,
            'photo' => $this->createRealWebpUpload('tm1.webp'),
        ])->assertCreated()->assertJsonPath('data.late_minutes', 0);

        Carbon::setTestNow(Carbon::create(2026, 12, 10, 8, 5, 0, 'Asia/Jakarta'));
        $this->actingAs($noc1)->postJson(route('employee.attendance.clock-out'), [
            'latitude' => -6.18649000,
            'longitude' => 106.82299800,
            'accuracy' => 10.0,
            'photo' => $this->createRealWebpUpload('out.webp'),
        ])->assertOk()->assertJsonPath('data.is_late', false)->assertJsonPath('data.late_minutes', 0);

        $this->assertSame(0, AttendancePenalty::query()->count());

        Carbon::setTestNow();
    }

    public function test_noc_and_helpdesk_reclock_in_replaces_wrong_afternoon_shift_with_night_shift_without_getting_stuck(): void
    {
        Storage::fake('local');

        PenaltyRule::factory()->lateTiered(1, 1440, 50000)->create(['is_active' => true]);

        $office = OfficeLocation::factory()->create([
            'latitude' => -6.18648600,
            'longitude' => 106.82299500,
            'radius_meters' => 150,
        ]);

        Shift::factory()->create([
            'name' => 'Pagi',
            'start_time' => '08:00:00',
            'end_time' => '16:00:00',
            'is_overnight' => false,
        ]);
        $siangShift = Shift::factory()->create([
            'name' => 'Siang',
            'start_time' => '14:00:00',
            'end_time' => '22:00:00',
            'late_tolerance_minutes' => 15,
            'is_overnight' => false,
        ]);
        $malamShift = Shift::factory()->create([
            'name' => 'Malam',
            'start_time' => '00:00:00',
            'end_time' => '08:00:00',
            'late_tolerance_minutes' => 15,
            'is_overnight' => false,
        ]);

        $nocUser = User::factory()->create(['name' => 'Reza NOC Koreksi', 'division' => 'NOC', 'default_office_id' => $office->id]);
        $helpdeskUser = User::factory()->create(['name' => 'Nadia HelpDesk Koreksi', 'division' => 'HelpDesk', 'default_office_id' => $office->id]);

        // CASE A (Cross-midnight shift correction):
        // NOC accidentally clocks in at 23:50 on Dec 9 picking Shift Siang -> marked heavily late + Rp 50.000 penalty!
        Carbon::setTestNow(Carbon::create(2026, 12, 9, 23, 50, 0, 'Asia/Jakarta'));

        $this->actingAs($nocUser)
            ->postJson(route('employee.attendance.clock-in'), [
                'latitude' => -6.18649000,
                'longitude' => 106.82299800,
                'accuracy' => 10.0,
                'shift_id' => $siangShift->id,
                'photo' => $this->createRealWebpUpload('noc-wrong-siang.webp'),
            ])
            ->assertCreated()
            ->assertJsonPath('data.shift_id', $siangShift->id)
            ->assertJsonPath('data.status', AttendanceStatus::Late->value);

        $this->assertSame(1, AttendancePenalty::query()->where('user_id', $nocUser->id)->count());

        // 13 minutes later (00:03 on Dec 10), NOC re-clocks in picking Shift Malam 00:00-08:00.
        // Must NOT get stuck on Dec 9 Shift Siang; must cleanly update shift, work_date, zero late, and clear mistaken penalty!
        Carbon::setTestNow(Carbon::create(2026, 12, 10, 0, 3, 0, 'Asia/Jakarta'));

        $this->actingAs($nocUser)
            ->postJson(route('employee.attendance.clock-in'), [
                'latitude' => -6.18649000,
                'longitude' => 106.82299800,
                'accuracy' => 10.0,
                'shift_id' => $malamShift->id,
                'photo' => $this->createRealWebpUpload('noc-correct-malam.webp'),
            ])
            ->assertCreated()
            ->assertJsonPath('data.is_reclock_in', true)
            ->assertJsonPath('data.clock_in_count', 2)
            ->assertJsonPath('data.work_date', '2026-12-10')
            ->assertJsonPath('data.shift_id', $malamShift->id)
            ->assertJsonPath('data.shift_name', 'Malam')
            ->assertJsonPath('data.status', AttendanceStatus::Present->value)
            ->assertJsonPath('data.late_minutes', 0)
            ->assertJsonPath('data.midnight_checkpoints.eligible', true)
            ->assertJsonPath('data.midnight_checkpoints.slots.1.target_time', '03:00');

        $nocAtt = Attendance::query()->where('user_id', $nocUser->id)->firstOrFail();
        $this->assertSame($malamShift->id, $nocAtt->shift_id);
        $this->assertSame('2026-12-10', $nocAtt->work_date->toDateString());
        $this->assertSame(0, $nocAtt->late_minutes);
        $this->assertSame(AttendanceStatus::Present, $nocAtt->status);
        $this->assertSame(0, AttendancePenalty::query()->where('user_id', $nocUser->id)->count());
        $this->assertSame(2, AttendanceClockInLog::query()->where('attendance_id', $nocAtt->id)->count());

        // CASE B (Same-date shift correction):
        // HelpDesk accidentally clocks in at 00:04 on Dec 10 picking Shift Siang, then corrects to Shift Malam at 00:07.
        Carbon::setTestNow(Carbon::create(2026, 12, 10, 0, 4, 0, 'Asia/Jakarta'));
        $this->actingAs($helpdeskUser)
            ->postJson(route('employee.attendance.clock-in'), [
                'latitude' => -6.18649000,
                'longitude' => 106.82299800,
                'accuracy' => 10.0,
                'shift_id' => $siangShift->id,
                'photo' => $this->createRealWebpUpload('hlp-wrong-siang.webp'),
            ])
            ->assertCreated()
            ->assertJsonPath('data.shift_id', $siangShift->id);

        Carbon::setTestNow(Carbon::create(2026, 12, 10, 0, 7, 0, 'Asia/Jakarta'));
        $this->actingAs($helpdeskUser)
            ->postJson(route('employee.attendance.clock-in'), [
                'latitude' => -6.18649000,
                'longitude' => 106.82299800,
                'accuracy' => 10.0,
                'shift_id' => $malamShift->id,
                'photo' => $this->createRealWebpUpload('hlp-correct-malam.webp'),
            ])
            ->assertCreated()
            ->assertJsonPath('data.is_reclock_in', true)
            ->assertJsonPath('data.shift_id', $malamShift->id)
            ->assertJsonPath('data.status', AttendanceStatus::Present->value)
            ->assertJsonPath('data.late_minutes', 0)
            ->assertJsonPath('data.midnight_checkpoints.eligible', true)
            ->assertJsonPath('data.midnight_checkpoints.slots.1.target_time', '04:00')
            ->assertJsonPath('data.midnight_checkpoints.slots.2.target_time', '07:00');

        // Attendance UI & Rekap Laporan reflect the corrected Night Shift (NOT old Shift Siang)
        $this->actingAs($nocUser)
            ->get(route('employee.attendance.index'))
            ->assertOk()
            ->assertViewHas('shift', fn (?Shift $s): bool => $s?->id === $malamShift->id)
            ->assertViewHas('midnightCheckpoints', fn (?array $mc): bool => ($mc['eligible'] ?? false) === true);

        $report = app(AttendanceReportService::class)->generate(
            CarbonImmutable::parse('2026-12-09', 'Asia/Jakarta'),
            CarbonImmutable::parse('2026-12-10', 'Asia/Jakarta'),
            null,
            $nocUser->id
        );
        $this->assertSame(0, $report['totals']['late']);
        $this->assertSame(0.0, (float) $report['totals']['penalty_amount']);
        $this->assertSame($malamShift->id, $report['detail_rows']->first()->shift_id);

        Carbon::setTestNow();
    }

    public function test_production_scenario_noc_005_at_23_55_and_hd_001_at_23_53_never_get_1436_late_or_premature_lupa_pulang(): void
    {
        Storage::fake('local');

        PenaltyRule::factory()->lateTiered(1, 2000, 50000)->create(['is_active' => true]);
        PenaltyRule::factory()->create([
            'code' => PenaltyRule::CODE_NO_CLOCK_OUT,
            'name' => 'Tidak Absen Pulang',
            'amount' => 50000.00,
            'is_active' => true,
        ]);

        $office = OfficeLocation::factory()->create([
            'latitude' => -6.18648600,
            'longitude' => 106.82299500,
            'radius_meters' => 150,
        ]);

        $siangShift = Shift::factory()->create([
            'name' => 'Siang',
            'start_time' => '14:00:00',
            'end_time' => '22:00:00',
            'is_overnight' => false,
        ]);

        // Even when is_overnight=true is ticked on 00:00-08:00, it must still treat 23:53/23:55 as early for next-day 00:00-08:00.
        $malamShift = Shift::factory()->create([
            'name' => 'Malam',
            'start_time' => '00:00:00',
            'end_time' => '08:00:00',
            'late_tolerance_minutes' => 15,
            'is_overnight' => true,
        ]);

        $hrd = User::factory()->hrd()->create(['default_office_id' => $office->id]);
        $noc005 = User::factory()->create([
            'employee_code' => 'NOC-005',
            'name' => 'NOC Lima',
            'division' => 'NOC',
            'default_office_id' => $office->id,
        ]);
        $hd001 = User::factory()->create([
            'employee_code' => 'HD-001',
            'name' => 'Helpdesk Satu',
            'division' => 'Helpdesk',
            'default_office_id' => $office->id,
        ]);

        // 1. HD-001 clocks in at 2026-12-09 23:53 for Shift Malam 00:00 - 08:00 -> Present, 0 late, Rp 0 penalty.
        Carbon::setTestNow(Carbon::create(2026, 12, 9, 23, 53, 0, 'Asia/Jakarta'));

        $this->actingAs($hd001)
            ->postJson(route('employee.attendance.clock-in'), [
                'latitude' => -6.18649000,
                'longitude' => 106.82299800,
                'accuracy' => 10.0,
                'shift_id' => $malamShift->id,
                'photo' => $this->createRealWebpUpload('hd001-2353.webp'),
            ])
            ->assertCreated()
            ->assertJsonPath('data.work_date', '2026-12-10')
            ->assertJsonPath('data.status', AttendanceStatus::Present->value)
            ->assertJsonPath('data.late_minutes', 0)
            ->assertJsonPath('data.midnight_checkpoints.slots.1.target_time', '04:00')
            ->assertJsonPath('data.midnight_checkpoints.slots.2.target_time', '07:00');

        // 2. NOC-005 accidentally clocks in Shift Siang at 23:53, then corrects to Shift Malam 00:00 - 08:00 at 23:55 (same night!).
        $this->actingAs($noc005)
            ->postJson(route('employee.attendance.clock-in'), [
                'latitude' => -6.18649000,
                'longitude' => 106.82299800,
                'accuracy' => 10.0,
                'shift_id' => $siangShift->id,
                'photo' => $this->createRealWebpUpload('noc005-wrong-siang.webp'),
            ])
            ->assertCreated()
            ->assertJsonPath('data.status', AttendanceStatus::Late->value);

        $this->assertSame(1, AttendancePenalty::query()->where('user_id', $noc005->id)->count());

        Carbon::setTestNow(Carbon::create(2026, 12, 9, 23, 55, 0, 'Asia/Jakarta'));

        $this->actingAs($noc005)
            ->postJson(route('employee.attendance.clock-in'), [
                'latitude' => -6.18649000,
                'longitude' => 106.82299800,
                'accuracy' => 10.0,
                'shift_id' => $malamShift->id,
                'photo' => $this->createRealWebpUpload('noc005-correct-2355.webp'),
            ])
            ->assertCreated()
            ->assertJsonPath('data.work_date', '2026-12-10')
            ->assertJsonPath('data.shift_id', $malamShift->id)
            ->assertJsonPath('data.status', AttendanceStatus::Present->value)
            ->assertJsonPath('data.late_minutes', 0)
            ->assertJsonPath('data.midnight_checkpoints.slots.1.target_time', '03:00')
            ->assertJsonPath('data.midnight_checkpoints.slots.2.target_time', '06:00');

        $this->assertSame(0, AttendancePenalty::query()->count());

        // 3. Also seed a legacy pre-fix row (work_date=2026-12-09, clock_in_at=2026-12-09 23:55, shift=00:00-08:00)
        //    to prove MissingClockOutService AND real-time UI never show "Lupa Pulang" at 00:05 or 02:30 while shift is active!
        $legacyNoc = User::factory()->create([
            'employee_code' => 'NOC-006',
            'name' => 'NOC Legacy Row',
            'division' => 'NOC',
            'default_office_id' => $office->id,
        ]);
        $legacyAtt = Attendance::factory()->openSession()->create([
            'user_id' => $legacyNoc->id,
            'office_id' => $office->id,
            'shift_id' => $malamShift->id,
            'work_date' => '2026-12-09',
            'clock_in_at' => Carbon::create(2026, 12, 9, 23, 55, 0, 'Asia/Jakarta'),
            'status' => AttendanceStatus::Present,
            'late_minutes' => 0,
        ]);

        // At 00:05 WIB on Dec 10, scheduler must NOT mark NOC-005, HD-001, OR legacy NOC-006 as missing clock-out!
        Carbon::setTestNow(Carbon::create(2026, 12, 10, 0, 5, 0, 'Asia/Jakarta'));
        $this->artisan('attendance:check-missing-clockout')->assertSuccessful();

        $this->assertFalse($legacyAtt->fresh()->is_missing_clock_out);
        $this->assertSame(0, AttendancePenalty::query()->count());

        // Even if legacyAtt had is_missing_clock_out=true from an old cron, real-time Dashboard & Rekap show Aktif/Sedang Berlangsung at 02:30!
        $legacyAtt->update(['is_missing_clock_out' => true]);
        Carbon::setTestNow(Carbon::create(2026, 12, 10, 2, 30, 0, 'Asia/Jakarta'));

        $this->assertFalse($legacyAtt->fresh(['shift', 'checkout'])->isEffectivelyMissingClockOut());

        $this->actingAs($hrd)
            ->get(route('admin.dashboard', ['date' => '2026-12-09']))
            ->assertOk()
            ->assertSee('NOC Legacy Row')
            ->assertSee('Aktif')
            ->assertDontSee('Lupa Pulang');

        $this->actingAs($hrd)
            ->get(route('admin.reports.index', ['start_date' => '2026-12-09', 'end_date' => '2026-12-10', 'tab' => 'detail']))
            ->assertOk()
            ->assertSee('NOC Lima')
            ->assertSee('Helpdesk Satu')
            ->assertSee('Sedang Berlangsung')
            ->assertViewHas('report', fn (array $r): bool => $r['totals']['missing_clock_out'] === 0);

        // After shift end (08:00) + 4h tolerance = 12:00 -> at 12:05 it IS effectively missing clock-out.
        Carbon::setTestNow(Carbon::create(2026, 12, 10, 12, 5, 0, 'Asia/Jakarta'));
        $this->assertTrue($legacyAtt->fresh(['shift', 'checkout'])->isEffectivelyMissingClockOut());

        Carbon::setTestNow();
    }
}
