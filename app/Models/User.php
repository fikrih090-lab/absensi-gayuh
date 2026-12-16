<?php

namespace App\Models;

use App\Enums\UserRole;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Collection;

#[Fillable([
    'employee_code',
    'nik',
    'name',
    'email',
    'phone',
    'password',
    'role',
    'division',
    'base_salary',
    'default_office_id',
    'secondary_office_id',
    'is_flexible_location',
    'is_active',
    'face_descriptors',
    'face_enrolled_at',
    'face_enrolled_by',
])]
#[Hidden(['password', 'remember_token', 'face_descriptors'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => UserRole::class,
            'base_salary' => 'decimal:2',
            'is_flexible_location' => 'boolean',
            'is_active' => 'boolean',
            'face_descriptors' => 'array',
            'face_enrolled_at' => 'datetime',
        ];
    }

    public function hasFaceEnrolled(): bool
    {
        return is_array($this->face_descriptors)
            && count($this->face_descriptors) > 0
            && $this->face_enrolled_at !== null;
    }

    public function faceDescriptorsCount(): int
    {
        return is_array($this->face_descriptors) ? count($this->face_descriptors) : 0;
    }

    public function formattedBaseSalary(): string
    {
        return 'Rp '.number_format((float) $this->base_salary, 0, ',', '.');
    }

    /**
     * @return BelongsTo<OfficeLocation, $this>
     */
    public function defaultOffice(): BelongsTo
    {
        return $this->belongsTo(OfficeLocation::class, 'default_office_id');
    }

    /**
     * @return BelongsTo<OfficeLocation, $this>
     */
    public function secondaryOffice(): BelongsTo
    {
        return $this->belongsTo(OfficeLocation::class, 'secondary_office_id');
    }

    /**
     * Return up to 2 deduplicated active geofence locations assigned to this user.
     *
     * @return Collection<int, OfficeLocation>
     */
    public function assignedActiveOffices(): Collection
    {
        $this->loadMissing(['defaultOffice', 'secondaryOffice']);

        return collect([$this->defaultOffice, $this->secondaryOffice])
            ->filter(fn (?OfficeLocation $office): bool => $office !== null && $office->is_active)
            ->unique('id')
            ->values();
    }

    /**
     * @return HasMany<ShiftSchedule, $this>
     */
    public function shiftSchedules(): HasMany
    {
        return $this->hasMany(ShiftSchedule::class);
    }

    /**
     * @return HasMany<Attendance, $this>
     */
    public function attendances(): HasMany
    {
        return $this->hasMany(Attendance::class);
    }

    /**
     * @return HasMany<AttendanceCheckout, $this>
     */
    public function attendanceCheckouts(): HasMany
    {
        return $this->hasMany(AttendanceCheckout::class);
    }

    /**
     * @return HasMany<AttendancePenalty, $this>
     */
    public function attendancePenalties(): HasMany
    {
        return $this->hasMany(AttendancePenalty::class);
    }

    /**
     * @return HasMany<LeaveRequest, $this>
     */
    public function leaveRequests(): HasMany
    {
        return $this->hasMany(LeaveRequest::class);
    }

    /**
     * @return HasMany<LeaveBalance, $this>
     */
    public function leaveBalances(): HasMany
    {
        return $this->hasMany(LeaveBalance::class);
    }

    /**
     * @return HasMany<LeaveRequest, $this>
     */
    public function approvedLeaveRequests(): HasMany
    {
        return $this->hasMany(LeaveRequest::class, 'approved_by');
    }

    /**
     * @return HasMany<OvertimeRequest, $this>
     */
    public function overtimeRequests(): HasMany
    {
        return $this->hasMany(OvertimeRequest::class);
    }

    public function isAdmin(): bool
    {
        return $this->role === UserRole::Admin;
    }

    public function isHrd(): bool
    {
        return $this->role === UserRole::Hrd;
    }

    public function isAdminFinance(): bool
    {
        return $this->role === UserRole::AdminFinance;
    }

    public function isEmployee(): bool
    {
        return $this->role === UserRole::Employee;
    }

    public function isIntern(): bool
    {
        return $this->role === UserRole::Intern;
    }

    public function isStaffPortal(): bool
    {
        return in_array($this->role, [UserRole::Employee, UserRole::Intern, UserRole::AdminFinance], true);
    }

    public function isManagement(): bool
    {
        return $this->role?->isManagement() ?? false;
    }

    public function canViewPayrollSummary(): bool
    {
        return $this->role?->canViewPayrollSummary() ?? false;
    }

    public function canViewAttendanceLogs(): bool
    {
        return $this->role?->canViewAttendanceLogs() ?? false;
    }

    public function canAccessReports(): bool
    {
        return $this->role?->canAccessReports() ?? false;
    }

    public function canManageAttendanceReports(): bool
    {
        $normalizedRole = strtolower(trim((string) ($this->role?->value ?? '')));

        return in_array($normalizedRole, [UserRole::Admin->value, UserRole::Hrd->value], true);
    }

    public function canPerformAttendance(): bool
    {
        return $this->role?->canPerformAttendance() ?? false;
    }

    public function canRequestAnnualLeave(): bool
    {
        return $this->role?->canRequestAnnualLeave() ?? false;
    }

    public function normalizedDivision(): string
    {
        return strtolower(trim((string) $this->division));
    }

    public function hasDynamicShiftRotation(): bool
    {
        if ($this->isNocDivision() || $this->isHelpdeskDivision()) {
            return true;
        }

        $normalized = $this->normalizedDivision();

        return preg_match('/(?:^|[^a-z])admin(?:istrasi)?(?:[^a-z]|$)/', $normalized) === 1;
    }

    public function isNocDivision(): bool
    {
        $normalized = $this->normalizedDivision();

        if ($normalized === '') {
            return false;
        }

        return preg_match('/(?:^|[^a-z])noc(?:[^a-z]|$)/', $normalized) === 1;
    }

    public function isHelpdeskDivision(): bool
    {
        $normalized = $this->normalizedDivision();

        if ($normalized === '') {
            return false;
        }

        $lettersOnly = preg_replace('/[^a-z]+/', '', $normalized) ?? '';

        return str_contains($lettersOnly, 'helpdesk');
    }

    public function hasMidnightCheckpoints(): bool
    {
        return $this->isNocDivision() || $this->isHelpdeskDivision();
    }

    /**
     * Return division-specific midnight checkpoint target times (WIB HH:MM) for Night Shift.
     *
     * @return array{1: string, 2: string}|null
     */
    public function midnightCheckpointTargets(): ?array
    {
        if ($this->isNocDivision()) {
            return [1 => '03:00', 2 => '06:00'];
        }

        if ($this->isHelpdeskDivision()) {
            return [1 => '04:00', 2 => '07:00'];
        }

        return null;
    }

    /**
     * @param  Builder<User>  $query
     * @return Builder<User>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * @param  Builder<User>  $query
     * @return Builder<User>
     */
    public function scopeEmployees(Builder $query): Builder
    {
        return $query->whereIn('role', [UserRole::Employee, UserRole::Intern, UserRole::AdminFinance]);
    }

    /**
     * @param  Builder<User>  $query
     * @return Builder<User>
     */
    public function scopeAttendanceTracked(Builder $query): Builder
    {
        return $query->whereIn('role', [UserRole::Employee, UserRole::Intern, UserRole::AdminFinance, UserRole::Hrd]);
    }

    /**
     * @param  Builder<User>  $query
     * @return Builder<User>
     */
    public function scopeLeaveQuotaEligible(Builder $query): Builder
    {
        return $query->whereIn('role', [UserRole::Employee, UserRole::AdminFinance]);
    }
}
