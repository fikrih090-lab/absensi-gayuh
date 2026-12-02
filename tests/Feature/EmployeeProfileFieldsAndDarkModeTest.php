<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\OfficeLocation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EmployeeProfileFieldsAndDarkModeTest extends TestCase
{
    use RefreshDatabase;

    public function test_hrd_can_create_employee_with_nik_phone_and_base_salary(): void
    {
        $office = OfficeLocation::factory()->create();
        $hrd = User::factory()->hrd()->create(['default_office_id' => $office->id]);

        $response = $this->actingAs($hrd)->post(route('admin.employees.store'), [
            'employee_code' => 'EMP-901',
            'nik' => '3171041205960011',
            'name' => 'Raka Pratama',
            'email' => 'raka.pratama@gayuh.test',
            'phone' => '0812-9988-7766',
            'password' => 'password123',
            'role' => UserRole::Employee->value,
            'division' => 'Team NOC',
            'base_salary' => 6250000,
            'default_office_id' => $office->id,
            'is_active' => 1,
        ]);

        $response->assertRedirect(route('admin.employees.index'));
        $response->assertSessionHas('success');

        $created = User::query()->where('employee_code', 'EMP-901')->firstOrFail();
        $this->assertSame('3171041205960011', $created->nik);
        $this->assertSame('0812-9988-7766', $created->phone);
        $this->assertSame('6250000.00', (string) $created->base_salary);
        $this->assertSame('Rp 6.250.000', $created->formattedBaseSalary());

        $this->actingAs($hrd)
            ->get(route('admin.employees.index'))
            ->assertOk()
            ->assertSee('NIK: 3171041205960011')
            ->assertSee('0812-9988-7766')
            ->assertSee('Rp 6.250.000');
    }

    public function test_hrd_can_update_employee_nik_phone_and_base_salary_and_handle_empty_nik(): void
    {
        $office = OfficeLocation::factory()->create();
        $hrd = User::factory()->hrd()->create(['default_office_id' => $office->id]);
        $employee = User::factory()->create([
            'employee_code' => 'EMP-902',
            'nik' => '3171041205960022',
            'phone' => '081100001111',
            'base_salary' => 5000000,
            'default_office_id' => $office->id,
        ]);

        $response = $this->actingAs($hrd)->put(route('admin.employees.update', $employee), [
            'employee_code' => 'EMP-902',
            'nik' => '3171041205960022',
            'name' => $employee->name,
            'email' => $employee->email,
            'phone' => '+62 813-5544-3322',
            'role' => UserRole::Employee->value,
            'division' => 'Engineering',
            'base_salary' => 7450000,
            'default_office_id' => $office->id,
            'is_active' => 1,
        ]);

        $response->assertRedirect(route('admin.employees.index'));
        $employee->refresh();

        $this->assertSame('3171041205960022', $employee->nik);
        $this->assertSame('+62 813-5544-3322', $employee->phone);
        $this->assertSame('7450000.00', (string) $employee->base_salary);

        $firstNoNik = $this->actingAs($hrd)->post(route('admin.employees.store'), [
            'employee_code' => 'PKL-910',
            'nik' => '',
            'name' => 'Magang Pertama',
            'email' => 'magang1@gayuh.test',
            'phone' => '',
            'password' => 'password123',
            'role' => UserRole::Intern->value,
            'division' => 'Team NOC',
            'base_salary' => 1500000,
            'is_active' => 1,
        ]);
        $firstNoNik->assertRedirect(route('admin.employees.index'));

        $secondNoNik = $this->actingAs($hrd)->post(route('admin.employees.store'), [
            'employee_code' => 'PKL-911',
            'nik' => '',
            'name' => 'Magang Kedua',
            'email' => 'magang2@gayuh.test',
            'phone' => '',
            'password' => 'password123',
            'role' => UserRole::Intern->value,
            'division' => 'Team NOC',
            'base_salary' => 1500000,
            'is_active' => 1,
        ]);
        $secondNoNik->assertRedirect(route('admin.employees.index'));

        $this->assertNull(User::query()->where('employee_code', 'PKL-910')->value('nik'));
        $this->assertNull(User::query()->where('employee_code', 'PKL-911')->value('nik'));
    }

    public function test_employee_nik_phone_and_salary_validation_rejects_invalid_and_duplicate_inputs(): void
    {
        $hrd = User::factory()->hrd()->create();
        User::factory()->create(['nik' => '3171041205960099']);

        $this->actingAs($hrd)
            ->post(route('admin.employees.store'), [
                'employee_code' => 'EMP-903',
                'nik' => '3171-INVALID',
                'name' => 'Test Invalid',
                'email' => 'invalid@gayuh.test',
                'phone' => 'bukan-nomor@hp',
                'password' => 'password123',
                'role' => UserRole::Employee->value,
                'division' => 'Finance',
                'base_salary' => -100000,
            ])
            ->assertSessionHasErrors(['nik', 'phone', 'base_salary']);

        $this->actingAs($hrd)
            ->post(route('admin.employees.store'), [
                'employee_code' => 'EMP-904',
                'nik' => '3171041205960099',
                'name' => 'Test Duplicate NIK',
                'email' => 'dupnik@gayuh.test',
                'phone' => '081234567890',
                'password' => 'password123',
                'role' => UserRole::Employee->value,
                'division' => 'Finance',
                'base_salary' => 5000000,
            ])
            ->assertSessionHasErrors(['nik']);
    }

    public function test_employees_can_be_searched_by_nik_and_phone(): void
    {
        $hrd = User::factory()->hrd()->create();
        $target = User::factory()->create([
            'name' => 'Nadia Kusuma',
            'nik' => '3171999900001234',
            'phone' => '085788991122',
            'base_salary' => 6100000,
        ]);
        $other = User::factory()->create([
            'name' => 'Bagus Santoso',
            'nik' => '3171888800009999',
            'phone' => '081900002233',
            'base_salary' => 5200000,
        ]);

        $this->actingAs($hrd)
            ->get(route('admin.employees.index', ['q' => '3171999900001234']))
            ->assertOk()
            ->assertSee($target->name)
            ->assertDontSee($other->name);

        $this->actingAs($hrd)
            ->get(route('admin.employees.index', ['q' => '085788991122']))
            ->assertOk()
            ->assertSee($target->name)
            ->assertDontSee($other->name);
    }

    public function test_dark_mode_bootstrap_and_theme_toggle_render_on_guest_and_authenticated_pages(): void
    {
        $hrd = User::factory()->hrd()->create();
        $employee = User::factory()->create();

        $this->get(route('login'))
            ->assertOk()
            ->assertSee('absensi_theme', false)
            ->assertSee('$store.theme.toggle()', false)
            ->assertSee('dark:bg-[#1B2234]', false);

        $this->actingAs($hrd)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('absensi_theme', false)
            ->assertSee('$store.theme.toggle()', false);

        $this->actingAs($employee)
            ->get(route('employee.dashboard'))
            ->assertOk()
            ->assertSee('absensi_theme', false)
            ->assertSee('$store.theme.toggle()', false);
    }
}
