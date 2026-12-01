<?php

namespace Database\Seeders;

use App\Models\OfficeLocation;
use Illuminate\Database\Seeder;

class OfficeLocationSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $offices = [
            [
                'name' => 'Kantor Pusat Jakarta',
                'address' => 'Menara Thamrin, Jl. M.H. Thamrin No. 10, Menteng, Jakarta Pusat 10350',
                'latitude' => -6.18648600,
                'longitude' => 106.82299500,
                'radius_meters' => 100,
                'is_active' => true,
            ],
            [
                'name' => 'Kantor Cabang Bandung',
                'address' => 'Jl. Ir. H. Juanda No. 88, Coblong, Kota Bandung 40132',
                'latitude' => -6.89034200,
                'longitude' => 107.61314400,
                'radius_meters' => 150,
                'is_active' => true,
            ],
        ];

        foreach ($offices as $office) {
            OfficeLocation::query()->updateOrCreate(
                ['name' => $office['name']],
                $office
            );
        }
    }
}
