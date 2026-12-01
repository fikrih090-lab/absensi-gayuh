<?php

namespace App\Enums;

enum PenaltyRuleType: string
{
    case LateTiered = 'late_tiered';
    case LatePerMinute = 'late_per_minute';
    case NoClockOut = 'no_clock_out';

    public function label(): string
    {
        return match ($this) {
            self::LateTiered => 'Telat Berjenjang',
            self::LatePerMinute => 'Telat Per Menit',
            self::NoClockOut => 'Tidak Absen Pulang',
        };
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
