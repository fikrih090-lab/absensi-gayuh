<?php

namespace App\Enums;

enum UserRole: string
{
    case Admin = 'admin';
    case Hrd = 'hrd';
    case Employee = 'employee';
    case Intern = 'intern';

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
            self::Intern => 'Karyawan Magang/PKL',
        };
    }

    public function isManagement(): bool
    {
        return match ($this) {
            self::Admin, self::Hrd => true,
            self::Employee, self::Intern => false,
        };
    }

    public function canPerformAttendance(): bool
    {
        return match ($this) {
            self::Employee, self::Intern, self::Hrd => true,
            self::Admin => false,
        };
    }

    public function canRequestAnnualLeave(): bool
    {
        return $this === self::Employee;
    }
}
