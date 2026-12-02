<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\OfficeLocation;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class UserSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $hq = OfficeLocation::query()->where('name', 'Kantor Pusat Jakarta')->first();
        $defaultPassword = Hash::make('password');

        $users = [
            [
                'employee_code' => 'ADM-001',
                'name' => 'Budi Santoso',
                'email' => 'admin@absensi.test',
                'role' => UserRole::Admin,
                'division' => 'IT & Sistem',
                'default_office_id' => $hq?->id,
                'is_flexible_location' => false,
                'is_active' => true,
            ],
            [
                'employee_code' => 'HRD-001',
                'name' => 'Siti Rahmawati',
                'email' => 'hrd@absensi.test',
                'role' => UserRole::Hrd,
                'division' => 'Human Resources',
                'default_office_id' => $hq?->id,
                'is_flexible_location' => false,
                'is_active' => true,
            ],
            [
                'employee_code' => 'EMP-001',
                'name' => 'Andi Pratama',
                'email' => 'andi@absensi.test',
                'role' => UserRole::Employee,
                'division' => 'Engineering',
                'default_office_id' => $hq?->id,
                'is_flexible_location' => false,
                'is_active' => true,
            ],
            [
                'employee_code' => 'EMP-002',
                'name' => 'Dewi Lestari',
                'email' => 'dewi@absensi.test',
                'role' => UserRole::Employee,
                'division' => 'Finance',
                'default_office_id' => $hq?->id,
                'is_flexible_location' => false,
                'is_active' => true,
            ],
            [
                'employee_code' => 'EMP-003',
                'name' => 'Rizky Fauzan',
                'email' => 'rizky@absensi.test',
                'role' => UserRole::Employee,
                'division' => 'NOC & Operasional',
                'default_office_id' => $hq?->id,
                'is_flexible_location' => false,
                'is_active' => true,
            ],
            [
                'employee_code' => 'EMP-004',
                'name' => 'Hendra Wijaya',
                'email' => 'hendra@absensi.test',
                'role' => UserRole::Employee,
                'division' => 'Sales & Field Ops',
                'default_office_id' => $hq?->id,
                'is_flexible_location' => true,
                'is_active' => true,
            ],
            [
                'employee_code' => 'PKL-001',
                'name' => 'Nadia Putri',
                'email' => 'magang@absensi.test',
                'role' => UserRole::Intern,
                'division' => 'Engineering (Magang)',
                'default_office_id' => $hq?->id,
                'is_flexible_location' => false,
                'is_active' => true,
            ],
        ];

        foreach ($users as $userData) {
            User::query()->updateOrCreate(
                ['employee_code' => $userData['employee_code']],
                [
                    ...$userData,
                    'password' => $defaultPassword,
                    'email_verified_at' => now(),
                ]
            );
        }
    }
}
