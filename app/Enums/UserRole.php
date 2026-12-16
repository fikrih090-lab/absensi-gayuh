<?php

namespace App\Enums;

enum UserRole: string
{
    case Admin = 'admin';
    case Hrd = 'hrd';
    case AdminFinance = 'admin_finance';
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
            self::AdminFinance => 'Admin Finance',
            self::Employee => 'Karyawan',
            self::Intern => 'Karyawan Magang/PKL',
        };
    }

    public function isManagement(): bool
    {
        return match ($this) {
            self::Admin, self::Hrd => true,
            self::AdminFinance, self::Employee, self::Intern => false,
        };
    }

    public function canPerformAttendance(): bool
    {
        return match ($this) {
            self::Employee, self::Intern, self::Hrd, self::AdminFinance => true,
            self::Admin => false,
        };
    }

    public function canRequestAnnualLeave(): bool
    {
        return in_array($this, [self::Employee, self::AdminFinance], true);
    }

    public function canViewPayrollSummary(): bool
    {
        return in_array($this, [self::Admin, self::AdminFinance], true);
    }

    public function canViewAttendanceLogs(): bool
    {
        return in_array($this, [self::Admin, self::Hrd], true);
    }

    public function canAccessReports(): bool
    {
        return $this->canViewPayrollSummary() || $this->canViewAttendanceLogs();
    }
}
