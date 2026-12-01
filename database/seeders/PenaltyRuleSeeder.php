<?php

namespace Database\Seeders;

use App\Enums\PenaltyRuleType;
use App\Models\PenaltyRule;
use Illuminate\Database\Seeder;

class PenaltyRuleSeeder extends Seeder
{
    public function run(): void
    {
        $rules = [
            [
                'code' => 'late_tier_1',
                'rule_type' => PenaltyRuleType::LateTiered,
                'name' => 'Telat Ringan (1-15 Menit)',
                'description' => 'Denda berjenjang untuk keterlambatan 1 sampai 15 menit melewati batas toleransi shift.',
                'min_late_minutes' => 1,
                'max_late_minutes' => 15,
                'amount' => 15000.00,
                'max_amount' => null,
                'is_active' => true,
            ],
            [
                'code' => 'late_tier_2',
                'rule_type' => PenaltyRuleType::LateTiered,
                'name' => 'Telat Sedang (16-30 Menit)',
                'description' => 'Denda berjenjang untuk keterlambatan 16 sampai 30 menit melewati batas toleransi shift.',
                'min_late_minutes' => 16,
                'max_late_minutes' => 30,
                'amount' => 30000.00,
                'max_amount' => null,
                'is_active' => true,
            ],
            [
                'code' => 'late_tier_3',
                'rule_type' => PenaltyRuleType::LateTiered,
                'name' => 'Telat Berat (>= 31 Menit)',
                'description' => 'Denda berjenjang untuk keterlambatan lebih dari 30 menit melewati batas toleransi shift.',
                'min_late_minutes' => 31,
                'max_late_minutes' => null,
                'amount' => 50000.00,
                'max_amount' => null,
                'is_active' => true,
            ],
            [
                'code' => 'late_per_minute',
                'rule_type' => PenaltyRuleType::LatePerMinute,
                'name' => 'Telat Per Menit (Alternatif)',
                'description' => 'Skema alternatif tarif per menit keterlambatan (nonaktif secara default karena memakai skema berjenjang).',
                'min_late_minutes' => 1,
                'max_late_minutes' => null,
                'amount' => 2000.00,
                'max_amount' => 100000.00,
                'is_active' => false,
            ],
            [
                'code' => PenaltyRule::CODE_NO_CLOCK_OUT,
                'rule_type' => PenaltyRuleType::NoClockOut,
                'name' => 'Tidak Absen Pulang',
                'description' => 'Penandaan otomatis saat pergantian hari (00:05 WIB) bagi karyawan yang sudah Clock-In tetapi belum Clock-Out.',
                'min_late_minutes' => null,
                'max_late_minutes' => null,
                'amount' => 50000.00,
                'max_amount' => null,
                'is_active' => true,
            ],
        ];

        foreach ($rules as $rule) {
            PenaltyRule::query()->updateOrCreate(
                ['code' => $rule['code']],
                $rule,
            );
        }
    }
}
