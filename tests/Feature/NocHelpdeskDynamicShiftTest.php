<?php

namespace Tests\Feature;

use App\Enums\AttendanceStatus;
use App\Enums\LeaveStatus;
use App\Enums\LeaveType;
use App\Enums\PenaltyRuleType;
use App\Models\Attendance;
use App\Models\LeaveBalance;
use App\Models\LeaveRequest;
use App\Models\OfficeLocation;
use App\Models\PenaltyRule;
use App\Models\Shift;
use App\Models\ShiftSchedule;
use App\Models\User;
use App\Services\LeaveRequestService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class NocHelpdeskDynamicShiftTest extends TestCase
{
    use RefreshDatabase;

    private function createRealWebpUpload(string $filename = 'selfie.webp'): UploadedFile
    {
        $tmpPath = tempnam(sys_get_temp_dir(), 'webp_');
        $image = imagecreatetruecolor(160, 120);
        $bg = imagecolorallocate($image, 74, 85, 120);
        imagefill($image, 0, 0, $bg);
        imagewebp($image, $tmpPath, 75);
        imagedestroy($image);

        return new UploadedFile($tmpPath, $filename, 'image/webp', null, true);
    }

    /**
     * @return array{office: OfficeLocation, reguler: Shift, pagi: Shift, siang: Shift, malam: Shift}
     */
    private function seedOfficeAndShifts(): array
    {
        $office = OfficeLocation::factory()->create([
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

    public function test_noc_and_helpdesk_auto_detect_pagi_siang_malam_without_fixed_schedule(): void
    {
        Storage::fake('local');
        ['office' => $office, 'reguler' => $reguler, 'pagi' => $pagi, 'siang' => $siang, 'malam' => $malam] = $this->seedOfficeAndShifts();

        $nocUser = User::factory()->create([
            'employee_code' => 'NOC-001',
            'division' => 'Team NOC',
            'default_office_id' => $office->id,
        ]);

        $helpdeskUser = User::factory()->create([
            'employee_code' => 'HLP-001',
            'division' => 'Helpdesk',
            'default_office_id' => $office->id,
        ]);

        // Even if an old static Reguler schedule exists, NOC & Helpdesk bypass it.
        ShiftSchedule::factory()->create([
            'user_id' => $nocUser->id,
            'shift_id' => $reguler->id,
            'work_date' => '2026-12-01',
        ]);

        // 1. Shift Pagi (07:10 clock-in -> 0 late minutes, Present)
        Carbon::setTestNow(Carbon::create(2026, 12, 1, 7, 10, 0, 'Asia/Jakarta'));
        $pagiIn = $this->actingAs($nocUser)->postJson(route('employee.attendance.clock-in'), [
            'latitude' => -6.18648600,
            'longitude' => 106.82299500,
            'accuracy' => 10.0,
            'photo' => $this->createRealWebpUpload('pagi-in.webp'),
        ]);
        $pagiIn->assertCreated()
            ->assertJsonPath('data.shift_id', $pagi->id)
            ->assertJsonPath('data.shift_name', 'Pagi')
            ->assertJsonPath('data.status', AttendanceStatus::Present->value)
            ->assertJsonPath('data.late_minutes', 0);

        Carbon::setTestNow(Carbon::create(2026, 12, 1, 15, 5, 0, 'Asia/Jakarta'));
        $this->actingAs($nocUser)->postJson(route('employee.attendance.clock-out'), [
            'latitude' => -6.18648600,
            'longitude' => 106.82299500,
            'accuracy' => 10.0,
            'photo' => $this->createRealWebpUpload('pagi-out.webp'),
        ])
            ->assertOk()
            ->assertJsonPath('data.shift_id', $pagi->id)
            ->assertJsonPath('data.work_duration', '7j 55m');

        // 2. Shift Siang on Helpdesk user (14:25 clock-in -> 10 mins late)
        Carbon::setTestNow(Carbon::create(2026, 12, 2, 14, 25, 0, 'Asia/Jakarta'));
        $siangIn = $this->actingAs($helpdeskUser)->postJson(route('employee.attendance.clock-in'), [
            'latitude' => -6.18648600,
            'longitude' => 106.82299500,
            'accuracy' => 10.0,
            'photo' => $this->createRealWebpUpload('siang-in.webp'),
        ]);
        $siangIn->assertCreated()
            ->assertJsonPath('data.shift_id', $siang->id)
            ->assertJsonPath('data.shift_name', 'Siang')
            ->assertJsonPath('data.status', AttendanceStatus::Late->value)
            ->assertJsonPath('data.late_minutes', 10);

        Carbon::setTestNow(Carbon::create(2026, 12, 2, 22, 5, 0, 'Asia/Jakarta'));
        $this->actingAs($helpdeskUser)->postJson(route('employee.attendance.clock-out'), [
            'latitude' => -6.18648600,
            'longitude' => 106.82299500,
            'accuracy' => 10.0,
            'photo' => $this->createRealWebpUpload('siang-out.webp'),
        ])
            ->assertOk()
            ->assertJsonPath('data.shift_id', $siang->id)
            ->assertJsonPath('data.work_duration', '7j 40m');

        // 3. Shift Malam on NOC user (21:55 clock-in, clock-out next morning 06:05)
        Carbon::setTestNow(Carbon::create(2026, 12, 3, 21, 55, 0, 'Asia/Jakarta'));
        $malamIn = $this->actingAs($nocUser)->postJson(route('employee.attendance.clock-in'), [
            'latitude' => -6.18648600,
            'longitude' => 106.82299500,
            'accuracy' => 10.0,
            'photo' => $this->createRealWebpUpload('malam-in.webp'),
        ]);
        $malamIn->assertCreated()
            ->assertJsonPath('data.work_date', '2026-12-03')
            ->assertJsonPath('data.shift_id', $malam->id)
            ->assertJsonPath('data.shift_name', 'Malam')
            ->assertJsonPath('data.is_overnight', true)
            ->assertJsonPath('data.status', AttendanceStatus::Present->value)
            ->assertJsonPath('data.late_minutes', 0);

        Carbon::setTestNow(Carbon::create(2026, 12, 4, 6, 5, 0, 'Asia/Jakarta'));
        $malamOut = $this->actingAs($nocUser)->postJson(route('employee.attendance.clock-out'), [
            'latitude' => -6.18648600,
            'longitude' => 106.82299500,
            'accuracy' => 10.0,
            'photo' => $this->createRealWebpUpload('malam-out.webp'),
        ]);
        $malamOut->assertOk()
            ->assertJsonPath('data.work_date', '2026-12-03')
            ->assertJsonPath('data.shift_id', $malam->id)
            ->assertJsonPath('data.shift_name', 'Malam')
            ->assertJsonPath('data.work_duration', '8j 10m');

        // NOC user can then seamlessly rotate to Shift Siang on the very next workday afternoon (2026-12-04 13:50)
        Carbon::setTestNow(Carbon::create(2026, 12, 4, 13, 50, 0, 'Asia/Jakarta'));
        $this->actingAs($nocUser)->postJson(route('employee.attendance.clock-in'), [
            'latitude' => -6.18648600,
            'longitude' => 106.82299500,
            'accuracy' => 10.0,
            'photo' => $this->createRealWebpUpload('next-siang.webp'),
        ])
            ->assertCreated()
            ->assertJsonPath('data.work_date', '2026-12-04')
            ->assertJsonPath('data.shift_id', $siang->id)
            ->assertJsonPath('data.late_minutes', 0);

        Carbon::setTestNow();
    }

    public function test_noc_late_after_midnight_clock_in_maps_to_previous_work_date_and_missing_clockout_uses_saved_shift(): void
    {
        Storage::fake('local');
        ['office' => $office, 'reguler' => $reguler, 'malam' => $malam] = $this->seedOfficeAndShifts();

        PenaltyRule::factory()->create([
            'code' => PenaltyRule::CODE_NO_CLOCK_OUT,
            'amount' => 50000,
            'is_active' => true,
        ]);

        $nocUser = User::factory()->create([
            'employee_code' => 'NOC-002',
            'division' => 'NOC & Operasional',
            'default_office_id' => $office->id,
        ]);

        // Even if a stale Reguler schedule exists on 2026-12-01, saved attendance shift (Malam) governs MissingClockOutService.
        ShiftSchedule::factory()->create([
            'user_id' => $nocUser->id,
            'shift_id' => $reguler->id,
            'work_date' => '2026-12-01',
        ]);

        // Clock in late after midnight (2026-12-02 00:30) belongs to 2026-12-01 Malam shift (22:00 start + 15m tolerance = 135m late).
        Carbon::setTestNow(Carbon::create(2026, 12, 2, 0, 30, 0, 'Asia/Jakarta'));
        $response = $this->actingAs($nocUser)->postJson(route('employee.attendance.clock-in'), [
            'latitude' => -6.18648600,
            'longitude' => 106.82299500,
            'accuracy' => 10.0,
            'photo' => $this->createRealWebpUpload('midnight-in.webp'),
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.work_date', '2026-12-01')
            ->assertJsonPath('data.shift_id', $malam->id)
            ->assertJsonPath('data.status', AttendanceStatus::Late->value)
            ->assertJsonPath('data.late_minutes', 135);

        $attendance = Attendance::query()->firstOrFail();

        // At 09:50 WIB (within 06:00 + 4h grace window), MissingClockOutService must skip because saved shift is Malam (overnight).
        Carbon::setTestNow(Carbon::create(2026, 12, 2, 9, 50, 0, 'Asia/Jakarta'));
        $this->artisan('attendance:check-missing-clockout')->assertSuccessful();
        $this->assertFalse($attendance->fresh()->is_missing_clock_out);
        $this->assertDatabaseCount('attendance_penalties', 0);

        // At 10:05 WIB (past 06:00 + 4h grace window), MissingClockOutService marks missing clock-out.
        Carbon::setTestNow(Carbon::create(2026, 12, 2, 10, 5, 0, 'Asia/Jakarta'));
        $this->artisan('attendance:check-missing-clockout')->assertSuccessful();
        $this->assertTrue($attendance->fresh()->is_missing_clock_out);
        $this->assertDatabaseCount('attendance_penalties', 1);

        Carbon::setTestNow();
    }

    public function test_helpdesk_manual_shift_selection_validates_reasonable_window_and_rejects_reguler(): void
    {
        Storage::fake('local');
        ['office' => $office, 'reguler' => $reguler, 'pagi' => $pagi, 'siang' => $siang, 'malam' => $malam] = $this->seedOfficeAndShifts();

        $helpdeskA = User::factory()->create([
            'employee_code' => 'HLP-002',
            'division' => 'IT Helpdesk',
            'default_office_id' => $office->id,
        ]);
        $helpdeskB = User::factory()->create([
            'employee_code' => 'HLP-003',
            'division' => 'Help Desk',
            'default_office_id' => $office->id,
        ]);

        $helpdeskC = User::factory()->create([
            'employee_code' => 'HLP-004',
            'division' => 'Helpdesk',
            'default_office_id' => $office->id,
        ]);

        // At 13:30 WIB: Helpdesk users can freely choose Pagi, Siang, or Malam, while Reguler stays rejected
        Carbon::setTestNow(Carbon::create(2026, 12, 1, 13, 30, 0, 'Asia/Jakarta'));

        // Reguler is not an operational rotational shift for Helpdesk -> 422
        $this->actingAs($helpdeskA)->postJson(route('employee.attendance.clock-in'), [
            'latitude' => -6.18648600,
            'longitude' => 106.82299500,
            'accuracy' => 10.0,
            'shift_id' => $reguler->id,
            'photo' => $this->createRealWebpUpload('bad-reguler.webp'),
        ])->assertUnprocessable()->assertJsonValidationErrors('shift_id');

        // Explicitly picking Malam is allowed freely for Helpdesk (work_date = today, on time before 22:00)
        $this->actingAs($helpdeskC)->postJson(route('employee.attendance.clock-in'), [
            'latitude' => -6.18648600,
            'longitude' => 106.82299500,
            'accuracy' => 10.0,
            'shift_id' => $malam->id,
            'photo' => $this->createRealWebpUpload('ok-malam.webp'),
        ])
            ->assertCreated()
            ->assertJsonPath('data.work_date', '2026-12-01')
            ->assertJsonPath('data.shift_id', $malam->id)
            ->assertJsonPath('data.late_minutes', 0);

        // Explicitly picking Siang at 13:30 succeeds (within 2h early window, on time)
        $this->actingAs($helpdeskA)->postJson(route('employee.attendance.clock-in'), [
            'latitude' => -6.18648600,
            'longitude' => 106.82299500,
            'accuracy' => 10.0,
            'shift_id' => $siang->id,
            'photo' => $this->createRealWebpUpload('ok-siang.webp'),
        ])
            ->assertCreated()
            ->assertJsonPath('data.shift_id', $siang->id)
            ->assertJsonPath('data.late_minutes', 0);

        // Explicitly picking Pagi at 13:30 also succeeds (still before 15:00 end_time), recording late minutes against 07:15
        $this->actingAs($helpdeskB)->postJson(route('employee.attendance.clock-in'), [
            'latitude' => -6.18648600,
            'longitude' => 106.82299500,
            'accuracy' => 10.0,
            'shift_id' => $pagi->id,
            'photo' => $this->createRealWebpUpload('ok-pagi.webp'),
        ])
            ->assertCreated()
            ->assertJsonPath('data.shift_id', $pagi->id)
            ->assertJsonPath('data.late_minutes', 375);

        Carbon::setTestNow();
    }

    public function test_other_divisions_keep_strict_scheduled_shift_rules_without_regression(): void
    {
        Storage::fake('local');
        ['office' => $office, 'reguler' => $reguler, 'siang' => $siang] = $this->seedOfficeAndShifts();

        $engineer = User::factory()->create([
            'employee_code' => 'ENG-001',
            'division' => 'Engineering',
            'default_office_id' => $office->id,
        ]);

        // Ensure substring "noc" inside "Technology" does NOT falsely match NOC word boundary.
        $techUser = User::factory()->create([
            'employee_code' => 'TEC-001',
            'division' => 'Technology',
            'default_office_id' => $office->id,
        ]);

        $this->assertFalse($engineer->hasDynamicShiftRotation());
        $this->assertFalse($techUser->hasDynamicShiftRotation());

        ShiftSchedule::factory()->create([
            'user_id' => $engineer->id,
            'shift_id' => $reguler->id,
            'work_date' => '2026-12-01',
        ]);

        Carbon::setTestNow(Carbon::create(2026, 12, 1, 14, 5, 0, 'Asia/Jakarta'));

        // Cannot override static schedule with Siang
        $this->actingAs($engineer)->postJson(route('employee.attendance.clock-in'), [
            'latitude' => -6.18648600,
            'longitude' => 106.82299500,
            'accuracy' => 10.0,
            'shift_id' => $siang->id,
            'photo' => $this->createRealWebpUpload('eng-tamper.webp'),
        ])->assertUnprocessable()->assertJsonValidationErrors('shift_id');

        // Normal clock-in still uses scheduled Reguler (08:15 -> 14:05 = 350 mins late)
        $this->actingAs($engineer)->postJson(route('employee.attendance.clock-in'), [
            'latitude' => -6.18648600,
            'longitude' => 106.82299500,
            'accuracy' => 10.0,
            'photo' => $this->createRealWebpUpload('eng-normal.webp'),
        ])
            ->assertCreated()
            ->assertJsonPath('data.shift_id', $reguler->id)
            ->assertJsonPath('data.late_minutes', 350);

        $this->actingAs($techUser)
            ->get(route('employee.dashboard'))
            ->assertOk()
            ->assertDontSee('Rotasi Dinamis (3 Shift)');

        $this->actingAs($techUser)
            ->get(route('employee.attendance.index'))
            ->assertOk()
            ->assertDontSee('Pilih Shift Masuk (Otomatis / Manual)');

        Carbon::setTestNow();
    }

    public function test_noc_and_helpdesk_dashboard_and_attendance_views_display_dynamic_shift_info(): void
    {
        ['office' => $office] = $this->seedOfficeAndShifts();

        $nocUser = User::factory()->create([
            'employee_code' => 'NOC-009',
            'division' => 'NOC',
            'default_office_id' => $office->id,
        ]);

        Carbon::setTestNow(Carbon::create(2026, 12, 1, 21, 50, 0, 'Asia/Jakarta'));

        $this->actingAs($nocUser)
            ->get(route('employee.dashboard'))
            ->assertOk()
            ->assertSee('Rotasi Dinamis (3 Shift)')
            ->assertSee('Rekomendasi Shift Saat Ini')
            ->assertSee('Malam (22:00 - 06:00 (+1 hari))')
            ->assertSee('Pagi')
            ->assertSee('Siang');

        $this->actingAs($nocUser)
            ->get(route('employee.attendance.index'))
            ->assertOk()
            ->assertSee('Rotasi NOC, Admin &amp; Helpdesk', false)
            ->assertSee('Pilih Shift Masuk (Otomatis / Manual)')
            ->assertSee('Shift Lintas Hari');

        Carbon::setTestNow();
    }

    public function test_admin_and_hrd_can_update_dynamic_three_shift_hours_and_penalties_and_leave_still_apply(): void
    {
        Storage::fake('local');
        ['office' => $office, 'reguler' => $reguler, 'pagi' => $pagi, 'siang' => $siang, 'malam' => $malam] = $this->seedOfficeAndShifts();

        $admin = User::factory()->admin()->create(['default_office_id' => $office->id]);
        $hrd = User::factory()->hrd()->create(['default_office_id' => $office->id]);

        $adminDivisionEmployee = User::factory()->create([
            'employee_code' => 'ADM-EMP-01',
            'division' => 'Admin',
            'default_office_id' => $office->id,
        ]);

        $nocEmployee = User::factory()->create([
            'employee_code' => 'NOC-010',
            'division' => 'NOC',
            'default_office_id' => $office->id,
        ]);

        $this->assertTrue($adminDivisionEmployee->hasDynamicShiftRotation());

        PenaltyRule::factory()->create([
            'code' => 'late_fixed_1000',
            'name' => 'Denda Telat Tetap',
            'rule_type' => PenaltyRuleType::LateTiered,
            'min_late_minutes' => 1,
            'max_late_minutes' => null,
            'amount' => 25000,
            'is_active' => true,
        ]);

        // Employee cannot call updateDynamic (403)
        $this->actingAs($adminDivisionEmployee)
            ->put(route('admin.shifts.update-dynamic'), [])
            ->assertForbidden();

        // Admin views Master Shift page and updates all 3 rotational shift hours (including tampering Reguler which must stay untouched)
        $this->actingAs($admin)
            ->get(route('admin.shifts.index'))
            ->assertOk()
            ->assertSee('Pengaturan Jam 3 Shift Dinamis')
            ->assertSee('Divisi NOC, Admin &amp; Helpdesk', false);

        $this->actingAs($admin)
            ->put(route('admin.shifts.update-dynamic'), [
                'shifts' => [
                    $pagi->id => [
                        'start_time' => '08:00',
                        'end_time' => '16:00',
                        'late_tolerance_minutes' => 10,
                        'is_overnight' => 0,
                    ],
                    $siang->id => [
                        'start_time' => '15:00',
                        'end_time' => '23:00',
                        'late_tolerance_minutes' => 10,
                        'is_overnight' => 0,
                    ],
                    $malam->id => [
                        'start_time' => '23:00',
                        'end_time' => '07:00',
                        'late_tolerance_minutes' => 10,
                        'is_overnight' => 1,
                    ],
                    $reguler->id => [
                        'start_time' => '05:00',
                        'end_time' => '12:00',
                        'late_tolerance_minutes' => 0,
                        'is_overnight' => 0,
                    ],
                ],
            ])
            ->assertRedirect(route('admin.shifts.index'))
            ->assertSessionHas('success');

        $pagi->refresh();
        $siang->refresh();
        $malam->refresh();
        $reguler->refresh();

        $this->assertSame('08:00:00', $pagi->start_time);
        $this->assertSame('16:00:00', $pagi->end_time);
        $this->assertSame(10, $pagi->late_tolerance_minutes);
        $this->assertSame('15:00:00', $siang->start_time);
        $this->assertSame('23:00:00', $siang->end_time);
        $this->assertSame('23:00:00', $malam->start_time);
        $this->assertSame('07:00:00', $malam->end_time);
        $this->assertTrue($malam->is_overnight);
        // Reguler must remain untouched by updateDynamic
        $this->assertSame('08:00:00', $reguler->start_time);
        $this->assertSame('17:00:00', $reguler->end_time);

        // HRD can also update shift hours (change Pagi tolerance to 5 mins)
        $this->actingAs($hrd)
            ->put(route('admin.shifts.update-dynamic'), [
                'shifts' => [
                    $pagi->id => [
                        'start_time' => '08:00',
                        'end_time' => '16:00',
                        'late_tolerance_minutes' => 5,
                        'is_overnight' => 0,
                    ],
                ],
            ])
            ->assertRedirect(route('admin.shifts.index'));

        // Admin-division employee checks Beranda -> sees updated shift hours (08:00 - 16:00)
        Carbon::setTestNow(Carbon::create(2026, 12, 1, 8, 20, 0, 'Asia/Jakarta'));
        $this->actingAs($adminDivisionEmployee)
            ->get(route('employee.dashboard'))
            ->assertOk()
            ->assertSee('Rotasi Dinamis (3 Shift)')
            ->assertSee('Pagi (08:00 - 16:00)');

        // Admin-division employee clocks in at 08:20 -> with 08:00 start + 5m tolerance = 15 mins late -> penalty automatically recorded
        $this->actingAs($adminDivisionEmployee)->postJson(route('employee.attendance.clock-in'), [
            'latitude' => -6.18648600,
            'longitude' => 106.82299500,
            'accuracy' => 10.0,
            'photo' => $this->createRealWebpUpload('admin-div-late.webp'),
        ])
            ->assertCreated()
            ->assertJsonPath('data.shift_id', $pagi->id)
            ->assertJsonPath('data.status', AttendanceStatus::Late->value)
            ->assertJsonPath('data.late_minutes', 15);

        $this->assertDatabaseHas('attendance_penalties', [
            'user_id' => $adminDivisionEmployee->id,
            'late_minutes' => 15,
            'amount' => 25000,
        ]);

        // NOC & Admin-division employees keep full annual leave (cuti) quota & approval flow
        LeaveBalance::factory()->create([
            'user_id' => $nocEmployee->id,
            'year' => 2026,
            'total_quota' => 12,
            'used_days' => 0,
            'remaining_days' => 12,
        ]);

        $leaveRequest = LeaveRequest::factory()->create([
            'user_id' => $nocEmployee->id,
            'type' => LeaveType::Cuti,
            'start_date' => '2026-12-10',
            'end_date' => '2026-12-11',
            'total_days' => 2,
            'status' => LeaveStatus::Pending,
        ]);

        app(LeaveRequestService::class)->approve($leaveRequest, $hrd);

        $balance = LeaveBalance::query()->where('user_id', $nocEmployee->id)->where('year', 2026)->firstOrFail();
        $this->assertSame(2, $balance->used_days);
        $this->assertSame(10, $balance->remaining_days);

        // Approved leave blocks clock-in on that leave date with Absent attendance row
        $this->assertDatabaseHas('attendances', [
            'user_id' => $nocEmployee->id,
            'work_date' => '2026-12-10',
            'status' => AttendanceStatus::Absent->value,
        ]);

        Carbon::setTestNow();
    }
}
