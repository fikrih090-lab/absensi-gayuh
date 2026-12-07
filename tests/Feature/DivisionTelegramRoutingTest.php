<?php

namespace Tests\Feature;

use App\Models\OfficeLocation;
use App\Models\Shift;
use App\Models\ShiftSchedule;
use App\Models\TelegramGroup;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DivisionTelegramRoutingTest extends TestCase
{
    use RefreshDatabase;

    private function createRealJpegUpload(string $filename = 'selfie.jpg'): UploadedFile
    {
        $tmpPath = tempnam(sys_get_temp_dir(), 'jpg_');
        $image = imagecreatetruecolor(160, 120);
        $bg = imagecolorallocate($image, 74, 85, 120);
        imagefill($image, 0, 0, $bg);
        imagejpeg($image, $tmpPath, 82);
        imagedestroy($image);

        return new UploadedFile($tmpPath, $filename, 'image/jpeg', null, true);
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

    public function test_admin_can_crud_telegram_groups_with_multiple_employee_divisions_and_prevent_duplicate_mapping(): void
    {
        $office = OfficeLocation::factory()->create();
        $admin = User::factory()->admin()->create(['default_office_id' => $office->id]);
        $hrd = User::factory()->hrd()->create(['default_office_id' => $office->id]);

        $nocEmp = User::factory()->create(['division' => 'NOC', 'default_office_id' => $office->id]);
        User::factory()->create(['division' => 'Helpdesk', 'default_office_id' => $office->id]);
        User::factory()->create(['division' => 'Engineering', 'default_office_id' => $office->id]);
        User::factory()->intern()->create(['division' => 'Engineering (Magang)', 'default_office_id' => $office->id]);

        // Regular employee is forbidden
        $this->actingAs($nocEmp)->get(route('admin.telegram.index'))->assertForbidden();
        $this->actingAs($nocEmp)->post(route('admin.telegram.store'), [
            'name' => 'Grup Ilegal',
            'telegram_chat_id' => '-1001234567890',
            'divisions' => ['NOC'],
        ])->assertForbidden();

        // Admin views page and sees employee divisions from users table
        $this->actingAs($admin)
            ->get(route('admin.telegram.index'))
            ->assertOk()
            ->assertSee('Manajemen Grup Telegram per Divisi')
            ->assertSee('NOC')
            ->assertSee('Helpdesk')
            ->assertSee('Engineering')
            ->assertSee('Engineering (Magang)');

        // Create Group 1 with 2 divisions (NOC + Helpdesk)
        $this->actingAs($admin)
            ->post(route('admin.telegram.store'), [
                'name' => 'Grup Operasional NOC & Helpdesk',
                'telegram_chat_id' => '-1001111111111',
                'telegram_message_thread_id' => '42',
                'is_active' => 1,
                'divisions' => ['NOC', 'Helpdesk'],
            ])
            ->assertRedirect(route('admin.telegram.index'))
            ->assertSessionHas('success');

        $opsGroup = TelegramGroup::query()->with('divisions')->where('name', 'Grup Operasional NOC & Helpdesk')->firstOrFail();
        $this->assertSame('-1001111111111', $opsGroup->telegram_chat_id);
        $this->assertSame('42', $opsGroup->telegram_message_thread_id);
        $this->assertTrue($opsGroup->is_active);
        $this->assertEqualsCanonicalizing(['NOC', 'Helpdesk'], $opsGroup->divisionNames());

        // Attempting to map already-taken division ('NOC') to another group is rejected cleanly
        $this->actingAs($hrd)
            ->post(route('admin.telegram.store'), [
                'name' => 'Grup Konflik',
                'telegram_chat_id' => '-1009990001112',
                'is_active' => 1,
                'divisions' => ['NOC', 'Engineering'],
            ])
            ->assertSessionHasErrors('divisions');

        // Validation requires at least 1 division and valid chat_id
        $this->actingAs($admin)
            ->post(route('admin.telegram.store'), [
                'name' => 'Grup Invalid',
                'telegram_chat_id' => 'bukan chat id!!',
                'divisions' => [],
            ])
            ->assertSessionHasErrors(['telegram_chat_id', 'divisions']);

        // Create Group 2 for Engineering + Engineering (Magang)
        $this->actingAs($hrd)
            ->post(route('admin.telegram.store'), [
                'name' => 'Grup Engineering',
                'telegram_chat_id' => '-1002222222222',
                'is_active' => 1,
                'divisions' => ['Engineering', 'Engineering (Magang)'],
            ])
            ->assertRedirect(route('admin.telegram.index'))
            ->assertSessionHas('success');

        $engGroup = TelegramGroup::query()->with('divisions')->where('name', 'Grup Engineering')->firstOrFail();
        $this->assertEqualsCanonicalizing(['Engineering', 'Engineering (Magang)'], $engGroup->divisionNames());

        // Update Group 1: rename, update chat_id & keep NOC only (freeing Helpdesk)
        $this->actingAs($admin)
            ->put(route('admin.telegram.update', $opsGroup), [
                'name' => 'Grup Khusus NOC',
                'telegram_chat_id' => '-1001111119999',
                'telegram_message_thread_id' => '',
                'is_active' => 1,
                'divisions' => ['NOC'],
            ])
            ->assertRedirect(route('admin.telegram.index'))
            ->assertSessionHas('success');

        $opsGroup->refresh()->load('divisions');
        $this->assertSame('Grup Khusus NOC', $opsGroup->name);
        $this->assertSame('-1001111119999', $opsGroup->telegram_chat_id);
        $this->assertNull($opsGroup->telegram_message_thread_id);
        $this->assertSame(['NOC'], $opsGroup->divisionNames());

        // Test Kirim on Group 1
        config()->set('services.telegram.enabled', true);
        config()->set('services.telegram.bot_token', '123456:ADMIN_TEST_TOKEN');
        Http::fake([
            'https://api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 99]], 200),
        ]);

        $this->actingAs($admin)
            ->post(route('admin.telegram.test', $opsGroup))
            ->assertRedirect(route('admin.telegram.index'))
            ->assertSessionHas('success');

        Http::assertSent(function (HttpClientRequest $req): bool {
            return str_contains($req->url(), 'bot123456:ADMIN_TEST_TOKEN/sendMessage')
                && $req['chat_id'] === '-1001111119999'
                && str_contains((string) $req['text'], 'UJI KONEKSI GRUP TELEGRAM ABSENSI')
                && str_contains((string) $req['text'], 'Grup Khusus NOC');
        });

        // Delete Group 2 cascades telegram_group_divisions cleanly
        $this->actingAs($admin)
            ->delete(route('admin.telegram.destroy', $engGroup))
            ->assertRedirect(route('admin.telegram.index'))
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('telegram_groups', ['id' => $engGroup->id]);
        $this->assertDatabaseMissing('telegram_group_divisions', ['telegram_group_id' => $engGroup->id]);
    }

    public function test_clock_in_and_clock_out_route_to_matching_multi_division_telegram_group(): void
    {
        Storage::fake('local');
        ['office' => $office, 'reguler' => $reguler, 'pagi' => $pagi] = $this->seedOfficeAndShifts();

        $opsGroup = TelegramGroup::query()->create([
            'name' => 'Grup Operasional NOC & Helpdesk',
            'telegram_chat_id' => '-1001111111111',
            'telegram_message_thread_id' => '42',
            'is_active' => true,
        ]);
        $opsGroup->syncDivisions(['NOC', 'Helpdesk']);

        $engGroup = TelegramGroup::query()->create([
            'name' => 'Grup Engineering',
            'telegram_chat_id' => '-1002222222222',
            'telegram_message_thread_id' => null,
            'is_active' => true,
        ]);
        $engGroup->syncDivisions(['Engineering']);

        $nocUser = User::factory()->create([
            'name' => 'Rizky NOC',
            'division' => 'NOC',
            'default_office_id' => $office->id,
        ]);
        $helpdeskUser = User::factory()->create([
            'name' => 'Sari Helpdesk',
            'division' => 'Helpdesk',
            'default_office_id' => $office->id,
        ]);
        $engUser = User::factory()->create([
            'name' => 'Andi Engineer',
            'division' => 'Engineering',
            'default_office_id' => $office->id,
        ]);
        ShiftSchedule::factory()->create([
            'user_id' => $engUser->id,
            'shift_id' => $reguler->id,
            'work_date' => '2026-12-08',
        ]);

        // Even with empty default TELEGRAM_CHAT_ID, active multi-division groups deliver cleanly
        config()->set('services.telegram.enabled', true);
        config()->set('services.telegram.bot_token', '111222:BOT_TOKEN');
        config()->set('services.telegram.chat_id', '');
        config()->set('services.telegram.use_queue', false);

        Http::fake([
            'https://api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 10]], 200),
        ]);

        Carbon::setTestNow(Carbon::create(2026, 12, 8, 7, 5, 0, 'Asia/Jakarta'));
        $this->actingAs($nocUser)->postJson(route('employee.attendance.clock-in'), [
            'latitude' => -6.18648600,
            'longitude' => 106.82299500,
            'accuracy' => 10.0,
            'shift_id' => $pagi->id,
            'photo' => $this->createRealJpegUpload('noc-in.jpg'),
        ])->assertCreated();

        $this->actingAs($helpdeskUser)->postJson(route('employee.attendance.clock-in'), [
            'latitude' => -6.18648600,
            'longitude' => 106.82299500,
            'accuracy' => 10.0,
            'shift_id' => $pagi->id,
            'photo' => $this->createRealJpegUpload('hlp-in.jpg'),
        ])->assertCreated();

        $this->actingAs($engUser)->postJson(route('employee.attendance.clock-in'), [
            'latitude' => -6.18648600,
            'longitude' => 106.82299500,
            'accuracy' => 10.0,
            'photo' => $this->createRealJpegUpload('eng-in.jpg'),
        ])->assertCreated();

        Carbon::setTestNow(Carbon::create(2026, 12, 8, 15, 5, 0, 'Asia/Jakarta'));
        $this->actingAs($nocUser)->postJson(route('employee.attendance.clock-out'), [
            'latitude' => -6.18648600,
            'longitude' => 106.82299500,
            'accuracy' => 10.0,
            'photo' => $this->createRealJpegUpload('noc-out.jpg'),
        ])->assertOk();

        Http::assertSentCount(4);
        Http::assertSent(fn (HttpClientRequest $req): bool => str_contains($req->url(), '/sendPhoto')
            && $req->isMultipart()
            && $this->multipartField($req, 'chat_id') === '-1001111111111'
            && $this->multipartField($req, 'message_thread_id') === '42'
            && str_contains((string) $this->multipartField($req, 'caption'), 'Rizky NOC')
            && str_contains((string) $this->multipartField($req, 'caption'), 'ABSEN MASUK'));
        Http::assertSent(fn (HttpClientRequest $req): bool => str_contains($req->url(), '/sendPhoto')
            && $req->isMultipart()
            && $this->multipartField($req, 'chat_id') === '-1001111111111'
            && $this->multipartField($req, 'message_thread_id') === '42'
            && str_contains((string) $this->multipartField($req, 'caption'), 'Sari Helpdesk'));
        Http::assertSent(fn (HttpClientRequest $req): bool => str_contains($req->url(), '/sendPhoto')
            && $req->isMultipart()
            && $this->multipartField($req, 'chat_id') === '-1002222222222'
            && $this->multipartField($req, 'message_thread_id') === null
            && str_contains((string) $this->multipartField($req, 'caption'), 'Andi Engineer'));
        Http::assertSent(fn (HttpClientRequest $req): bool => str_contains($req->url(), '/sendPhoto')
            && $req->isMultipart()
            && $this->multipartField($req, 'chat_id') === '-1001111111111'
            && $this->multipartField($req, 'message_thread_id') === '42'
            && str_contains((string) $this->multipartField($req, 'caption'), 'Rizky NOC')
            && str_contains((string) $this->multipartField($req, 'caption'), 'ABSEN PULANG'));

        Carbon::setTestNow();
    }

    public function test_unmapped_or_inactive_group_falls_back_safely_to_default_and_skips_when_disabled(): void
    {
        Storage::fake('local');
        ['office' => $office, 'reguler' => $reguler] = $this->seedOfficeAndShifts();

        $inactiveGroup = TelegramGroup::query()->create([
            'name' => 'Grup Finance Nonaktif',
            'telegram_chat_id' => '-1003333333333',
            'is_active' => false,
        ]);
        $inactiveGroup->syncDivisions(['Finance']);

        $finance = User::factory()->create([
            'name' => 'Dewi Finance',
            'division' => 'Finance',
            'default_office_id' => $office->id,
        ]);
        $sales = User::factory()->create([
            'name' => 'Hendra Sales',
            'division' => 'Sales',
            'default_office_id' => $office->id,
        ]);

        foreach ([$finance, $sales] as $u) {
            ShiftSchedule::factory()->create([
                'user_id' => $u->id,
                'shift_id' => $reguler->id,
                'work_date' => '2026-12-08',
            ]);
        }

        config()->set('services.telegram.enabled', true);
        config()->set('services.telegram.bot_token', '111222:BOT_TOKEN');
        config()->set('services.telegram.chat_id', '-1009999999999');
        config()->set('services.telegram.use_queue', false);

        Http::fake([
            'https://api.telegram.org/*' => Http::response(['ok' => true], 200),
        ]);

        Carbon::setTestNow(Carbon::create(2026, 12, 8, 8, 0, 0, 'Asia/Jakarta'));

        // Inactive group (Finance) -> fallback to default -1009999999999
        $this->actingAs($finance)->postJson(route('employee.attendance.clock-in'), [
            'latitude' => -6.18648600,
            'longitude' => 106.82299500,
            'accuracy' => 10.0,
            'photo' => $this->createRealJpegUpload('fin.jpg'),
        ])->assertCreated();

        // Unmapped division (Sales) -> fallback to default -1009999999999
        $this->actingAs($sales)->postJson(route('employee.attendance.clock-in'), [
            'latitude' => -6.18648600,
            'longitude' => 106.82299500,
            'accuracy' => 10.0,
            'photo' => $this->createRealJpegUpload('sales.jpg'),
        ])->assertCreated();

        Http::assertSentCount(2);
        Http::assertSent(fn (HttpClientRequest $req): bool => str_contains($req->url(), '/sendPhoto')
            && $this->multipartField($req, 'chat_id') === '-1009999999999'
            && str_contains((string) $this->multipartField($req, 'caption'), 'Dewi Finance'));
        Http::assertSent(fn (HttpClientRequest $req): bool => str_contains($req->url(), '/sendPhoto')
            && $this->multipartField($req, 'chat_id') === '-1009999999999'
            && str_contains((string) $this->multipartField($req, 'caption'), 'Hendra Sales'));

        // When bot is disabled (TELEGRAM_ENABLED=false) -> attendance succeeds with zero HTTP calls
        config()->set('services.telegram.enabled', false);
        Http::fake([
            'https://api.telegram.org/*' => Http::response(['ok' => true], 200),
        ]);

        $marketing = User::factory()->create([
            'name' => 'Budi Marketing',
            'division' => 'Marketing',
            'default_office_id' => $office->id,
        ]);
        ShiftSchedule::factory()->create([
            'user_id' => $marketing->id,
            'shift_id' => $reguler->id,
            'work_date' => '2026-12-08',
        ]);

        $this->actingAs($marketing)->postJson(route('employee.attendance.clock-in'), [
            'latitude' => -6.18648600,
            'longitude' => 106.82299500,
            'accuracy' => 10.0,
            'photo' => $this->createRealJpegUpload('mkt.jpg'),
        ])->assertCreated();

        Http::assertNothingSent();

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
