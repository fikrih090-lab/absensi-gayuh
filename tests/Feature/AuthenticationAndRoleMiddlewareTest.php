<?php

namespace Tests\Feature;

use App\Models\OfficeLocation;
use App\Models\Shift;
use App\Models\ShiftSchedule;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthenticationAndRoleMiddlewareTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_page_renders_with_consistent_layout(): void
    {
        $response = $this->get(route('login'));

        $response->assertOk();
        $response->assertSee('Masuk ke Dashboard');
        $response->assertSee('Waktu Server (WIB)');
    }

    public function test_guests_are_redirected_to_login_from_protected_routes(): void
    {
        $this->get(route('admin.dashboard'))->assertRedirect(route('login'));
        $this->get(route('employee.dashboard'))->assertRedirect(route('login'));
    }

    public function test_admin_and_hrd_can_login_and_access_admin_dashboard(): void
    {
        $office = OfficeLocation::factory()->create();
        $admin = User::factory()->admin()->create([
            'email' => 'admin@absensi.test',
            'default_office_id' => $office->id,
        ]);
        $hrd = User::factory()->hrd()->create([
            'email' => 'hrd@absensi.test',
            'default_office_id' => $office->id,
        ]);

        $this->post(route('login.store'), [
            'email' => 'admin@absensi.test',
            'password' => 'password',
        ])->assertRedirect(route('admin.dashboard'));

        $this->assertAuthenticatedAs($admin);

        $this->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Kalender Absensi')
            ->assertSee('Monitoring Kehadiran Real-Time');

        $this->post(route('logout'))->assertRedirect(route('login'));
        $this->assertGuest();

        $this->post(route('login.store'), [
            'email' => 'hrd@absensi.test',
            'password' => 'password',
        ])->assertRedirect(route('admin.dashboard'));

        $this->assertAuthenticatedAs($hrd);
        $this->get(route('admin.dashboard'))->assertOk();
    }

    public function test_employee_can_login_with_employee_code_and_access_employee_portal(): void
    {
        $office = OfficeLocation::factory()->create(['name' => 'Kantor Pusat Jakarta']);
        $shift = Shift::factory()->create(['name' => 'Reguler']);
        $employee = User::factory()->create([
            'employee_code' => 'EMP-001',
            'email' => 'andi@absensi.test',
            'default_office_id' => $office->id,
        ]);

        ShiftSchedule::factory()->create([
            'user_id' => $employee->id,
            'shift_id' => $shift->id,
            'work_date' => now()->toDateString(),
        ]);

        $this->post(route('login.store'), [
            'email' => 'emp-001',
            'password' => 'password',
        ])->assertRedirect(route('employee.dashboard'));

        $this->assertAuthenticatedAs($employee);

        $this->get(route('employee.dashboard'))
            ->assertOk()
            ->assertSee('Buka Halaman Absen Masuk')
            ->assertSee('Kantor Pusat Jakarta')
            ->assertSee('Reguler');
    }

    public function test_role_middleware_blocks_cross_role_access_with_403(): void
    {
        $office = OfficeLocation::factory()->create();
        $admin = User::factory()->admin()->create(['default_office_id' => $office->id]);
        $employee = User::factory()->create(['default_office_id' => $office->id]);

        $this->actingAs($employee)
            ->get(route('admin.dashboard'))
            ->assertForbidden();

        $this->actingAs($admin)
            ->get(route('employee.dashboard'))
            ->assertForbidden();
    }

    public function test_inactive_users_cannot_login_and_active_sessions_are_revoked(): void
    {
        $office = OfficeLocation::factory()->create();
        $inactive = User::factory()->inactive()->create([
            'email' => 'nonaktif@absensi.test',
            'default_office_id' => $office->id,
        ]);

        $this->post(route('login.store'), [
            'email' => 'nonaktif@absensi.test',
            'password' => 'password',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();

        $this->actingAs($inactive)
            ->get(route('employee.dashboard'))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_login_is_rate_limited_after_five_failed_attempts(): void
    {
        $office = OfficeLocation::factory()->create();
        User::factory()->create([
            'email' => 'ratelimit@absensi.test',
            'default_office_id' => $office->id,
        ]);

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->post(route('login.store'), [
                'email' => 'ratelimit@absensi.test',
                'password' => 'salah-terus',
            ])->assertSessionHasErrors('email');
        }

        $response = $this->post(route('login.store'), [
            'email' => 'ratelimit@absensi.test',
            'password' => 'password',
        ]);

        $response->assertSessionHasErrors('email');
        $this->assertStringContainsString('Terlalu banyak percobaan masuk', session('errors')->first('email'));
        $this->assertGuest();
    }
}
