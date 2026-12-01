<?php

namespace App\Enums;

enum UserRole: string
{
    case Admin = 'admin';
    case Hrd = 'hrd';
    case Employee = 'employee';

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
            self::Admin => 'Admin',
            self::Hrd => 'HRD',
            self::Employee => 'Karyawan',
        };
    }

    public function isManagement(): bool
    {
        return match ($this) {
            self::Admin, self::Hrd => true,
            self::Employee => false,
        };
    }
}
