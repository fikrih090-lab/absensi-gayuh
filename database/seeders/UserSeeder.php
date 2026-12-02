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
                'nik' => '3171010101900001',
                'name' => 'Budi Santoso',
                'email' => 'admin@absensi.test',
                'phone' => '081210000001',
                'role' => UserRole::Admin,
                'division' => 'IT & Sistem',
                'base_salary' => 9000000.00,
                'default_office_id' => $hq?->id,
                'is_flexible_location' => false,
                'is_active' => true,
            ],
            [
                'employee_code' => 'HRD-001',
                'nik' => '3171010202910002',
                'name' => 'Siti Rahmawati',
                'email' => 'hrd@absensi.test',
                'phone' => '081210000002',
                'role' => UserRole::Hrd,
                'division' => 'Human Resources',
                'base_salary' => 7500000.00,
                'default_office_id' => $hq?->id,
                'is_flexible_location' => false,
                'is_active' => true,
            ],
            [
                'employee_code' => 'EMP-001',
                'nik' => '3171010303940003',
                'name' => 'Andi Pratama',
                'email' => 'andi@absensi.test',
                'phone' => '081210000003',
                'role' => UserRole::Employee,
                'division' => 'Engineering',
                'base_salary' => 6500000.00,
                'default_office_id' => $hq?->id,
                'is_flexible_location' => false,
                'is_active' => true,
            ],
            [
                'employee_code' => 'EMP-002',
                'nik' => '3171010404950004',
                'name' => 'Dewi Lestari',
                'email' => 'dewi@absensi.test',
                'phone' => '081210000004',
                'role' => UserRole::Employee,
                'division' => 'Finance',
                'base_salary' => 6000000.00,
                'default_office_id' => $hq?->id,
                'is_flexible_location' => false,
                'is_active' => true,
            ],
            [
                'employee_code' => 'EMP-003',
                'nik' => '3171010505960005',
                'name' => 'Rizky Fauzan',
                'email' => 'rizky@absensi.test',
                'phone' => '081210000005',
                'role' => UserRole::Employee,
                'division' => 'NOC & Operasional',
                'base_salary' => 5800000.00,
                'default_office_id' => $hq?->id,
                'is_flexible_location' => false,
                'is_active' => true,
            ],
            [
                'employee_code' => 'EMP-004',
                'nik' => '3171010606930006',
                'name' => 'Hendra Wijaya',
                'email' => 'hendra@absensi.test',
                'phone' => '081210000006',
                'role' => UserRole::Employee,
                'division' => 'Sales & Field Ops',
                'base_salary' => 5500000.00,
                'default_office_id' => $hq?->id,
                'is_flexible_location' => true,
                'is_active' => true,
            ],
            [
                'employee_code' => 'PKL-001',
                'nik' => '3171010707030007',
                'name' => 'Nadia Putri',
                'email' => 'magang@absensi.test',
                'phone' => '081210000007',
                'role' => UserRole::Intern,
                'division' => 'Engineering (Magang)',
                'base_salary' => 1500000.00,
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
