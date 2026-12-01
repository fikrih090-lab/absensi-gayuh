<?php

namespace App\Enums;

enum LeaveType: string
{
    case Sakit = 'sakit';
    case Izin = 'izin';
    case Cuti = 'cuti';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public function label(): string
    {
        return match ($this) {
            self::Sakit => 'Sakit',
            self::Izin => 'Izin',
            self::Cuti => 'Cuti',
        };
    }
}
