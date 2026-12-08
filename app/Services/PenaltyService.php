<?php

namespace App\Services;

use App\Enums\PenaltyRuleType;
use App\Models\Attendance;
use App\Models\AttendancePenalty;
use App\Models\LeaveBalance;
use App\Models\PenaltyRule;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PenaltyService
{
    public function __construct(
        private readonly LeaveBalanceService $leaveBalanceService,
        private readonly AdminBadgeService $badgeService,
    ) {}

    /**
     * Evaluate active late penalty rules (tiered first, otherwise per-minute) and record idempotently.
     */
    public function recordLatePenalty(Attendance $attendance): ?AttendancePenalty
    {
        if ($attendance->late_minutes <= 0) {
            return null;
        }

        $lateMinutes = $attendance->late_minutes;

        $activeRules = PenaltyRule::query()
            ->active()
            ->whereIn('rule_type', [PenaltyRuleType::LateTiered, PenaltyRuleType::LatePerMinute])
            ->orderByDesc('min_late_minutes')
            ->orderBy('id')
            ->get();

        if ($activeRules->isEmpty()) {
            return null;
        }

        $matchedRule = null;
        $computedAmount = 0.0;

        foreach ($activeRules->where('rule_type', PenaltyRuleType::LateTiered) as $rule) {
            $min = $rule->min_late_minutes ?? 1;
            $max = $rule->max_late_minutes;

            if ($lateMinutes >= $min && ($max === null || $lateMinutes <= $max)) {
                $matchedRule = $rule;
                $computedAmount = (float) $rule->amount;
                break;
            }
        }

        if ($matchedRule === null) {
            foreach ($activeRules->where('rule_type', PenaltyRuleType::LatePerMinute) as $rule) {
                $min = $rule->min_late_minutes ?? 1;

                if ($lateMinutes >= $min) {
                    $matchedRule = $rule;
                    $rawAmount = $lateMinutes * (float) $rule->amount;
                    $computedAmount = $rule->max_amount !== null
                        ? min($rawAmount, (float) $rule->max_amount)
                        : $rawAmount;
                    break;
                }
            }
        }

        if ($matchedRule === null) {
            return null;
        }

        $leaveDeductionDays = (int) $matchedRule->leave_deduction_days;
        if ($computedAmount <= 0 && $leaveDeductionDays <= 0) {
            return null;
        }

        return $this->createPenaltyIdempotently(
            attendance: $attendance,
            rule: $matchedRule,
            penaltyType: $matchedRule->rule_type,
            lateMinutes: $lateMinutes,
            amount: round($computedAmount, 2),
            requestedLeaveDays: $leaveDeductionDays,
            baseNotes: "Terlambat {$lateMinutes} menit ({$matchedRule->name}).",
        );
    }

    /**
     * Revert superseded late penalties for an attendance record (restoring any leave deduction) and evaluate the latest clock-in.
     */
    public function replaceLatePenaltiesForAttendance(
        Attendance $attendance,
        bool $clearNoClockOut = false
    ): ?AttendancePenalty {
        $typesToReplace = [
            PenaltyRuleType::LateTiered->value,
            PenaltyRuleType::LatePerMinute->value,
        ];

        if ($clearNoClockOut) {
            $typesToReplace[] = PenaltyRuleType::NoClockOut->value;
        }

        $hadReplacedPenalties = DB::transaction(function () use ($attendance, $typesToReplace): bool {
            $existingPenalties = AttendancePenalty::query()
                ->where('attendance_id', $attendance->id)
                ->whereIn('penalty_type', $typesToReplace)
                ->lockForUpdate()
                ->get();

            if ($existingPenalties->isEmpty()) {
                return false;
            }

            foreach ($existingPenalties as $existing) {
                if (! $existing->is_waived && $existing->is_leave_deducted && $existing->leave_deduction_days > 0) {
                    $year = (int) $existing->penalty_date->year;
                    $lockedBalance = LeaveBalance::query()
                        ->where('user_id', $existing->user_id)
                        ->where('year', $year)
                        ->lockForUpdate()
                        ->first();

                    if ($lockedBalance !== null) {
                        $restoredUsed = max(0, (int) $lockedBalance->used_days - (int) $existing->leave_deduction_days);
                        $lockedBalance->update([
                            'used_days' => $restoredUsed,
                            'remaining_days' => max(0, (int) $lockedBalance->total_quota - $restoredUsed),
                        ]);
                    }
                }

                $existing->delete();
            }

            return true;
        });

        if ($hadReplacedPenalties) {
            $this->badgeService->forget();
        }

        if ($attendance->late_minutes <= 0) {
            return null;
        }

        return $this->recordLatePenalty($attendance);
    }

    public function recordMissingClockOutPenalty(Attendance $attendance, ?PenaltyRule $activeRule = null): ?AttendancePenalty
    {
        $rule = $activeRule ?? PenaltyRule::query()
            ->active()
            ->where(function ($query): void {
                $query->where('rule_type', PenaltyRuleType::NoClockOut)
                    ->orWhere('code', PenaltyRule::CODE_NO_CLOCK_OUT);
            })
            ->orderBy('id')
            ->first();

        if ($rule === null) {
            return null;
        }

        $amount = round((float) $rule->amount, 2);
        $leaveDeductionDays = (int) $rule->leave_deduction_days;

        if ($amount <= 0 && $leaveDeductionDays <= 0) {
            return null;
        }

        return $this->createPenaltyIdempotently(
            attendance: $attendance,
            rule: $rule,
            penaltyType: PenaltyRuleType::NoClockOut,
            lateMinutes: 0,
            amount: $amount,
            requestedLeaveDays: $leaveDeductionDays,
            baseNotes: 'Penandaan otomatis ganti hari: tidak melakukan Clock-Out.',
        );
    }

    /**
     * Remove any automatic no_clock_out penalty when a valid overtime clock-out is recorded within grace cutoff.
     */
    public function clearMissingClockOutPenalty(Attendance $attendance): bool
    {
        $removed = DB::transaction(function () use ($attendance): bool {
            $penalties = AttendancePenalty::query()
                ->where('attendance_id', $attendance->id)
                ->where('penalty_type', PenaltyRuleType::NoClockOut->value)
                ->lockForUpdate()
                ->get();

            if ($penalties->isEmpty()) {
                return false;
            }

            foreach ($penalties as $existing) {
                if (! $existing->is_waived && $existing->is_leave_deducted && $existing->leave_deduction_days > 0) {
                    $year = (int) $existing->penalty_date->year;
                    $lockedBalance = LeaveBalance::query()
                        ->where('user_id', $existing->user_id)
                        ->where('year', $year)
                        ->lockForUpdate()
                        ->first();

                    if ($lockedBalance !== null) {
                        $restoredUsed = max(0, (int) $lockedBalance->used_days - (int) $existing->leave_deduction_days);
                        $lockedBalance->update([
                            'used_days' => $restoredUsed,
                            'remaining_days' => max(0, (int) $lockedBalance->total_quota - $restoredUsed),
                        ]);
                    }
                }

                $existing->delete();
            }

            return true;
        });

        if ($removed) {
            $this->badgeService->forget();
        }

        return $removed;
    }

    /**
     * Manually apply leave-quota deduction to an existing active penalty (HRD/Admin action).
     *
     * @throws ValidationException
     */
    public function applyLeaveDeduction(
        AttendancePenalty $penalty,
        User $actor,
        int $days,
        bool $clearMonetaryAmount = true,
        ?string $note = null
    ): AttendancePenalty {
        $updated = DB::transaction(function () use ($penalty, $actor, $days, $clearMonetaryAmount, $note): AttendancePenalty {
            $locked = AttendancePenalty::query()->whereKey($penalty->id)->lockForUpdate()->firstOrFail();

            if ($locked->is_waived) {
                throw ValidationException::withMessages([
                    'leave_deduction_days' => 'Denda yang sudah dibebaskan tidak dapat dikenakan potong cuti.',
                ]);
            }

            if ($locked->is_leave_deducted) {
                throw ValidationException::withMessages([
                    'leave_deduction_days' => 'Pelanggaran ini sudah dikenakan potong cuti sebelumnya.',
                ]);
            }

            $employee = User::query()->findOrFail($locked->user_id);

            if (! $employee->canRequestAnnualLeave()) {
                throw ValidationException::withMessages([
                    'leave_deduction_days' => "Akun {$employee->name} ({$employee->role->label()}) tidak memiliki kuota cuti tahunan.",
                ]);
            }

            $year = (int) $locked->penalty_date->year;
            $balance = $this->leaveBalanceService->getOrCreateForUser($employee, $year);
            $lockedBalance = LeaveBalance::query()->whereKey($balance->id)->lockForUpdate()->firstOrFail();

            if ($lockedBalance->remaining_days < $days) {
                throw ValidationException::withMessages([
                    'leave_deduction_days' => "Sisa kuota cuti {$employee->name} tahun {$year} hanya {$lockedBalance->remaining_days} hari (tidak cukup untuk potong {$days} hari).",
                ]);
            }

            $lockedBalance->update([
                'used_days' => $lockedBalance->used_days + $days,
                'remaining_days' => $lockedBalance->remaining_days - $days,
            ]);

            $cleanNote = $note !== null ? trim($note) : '';
            $auditSuffix = "Potong cuti {$days} hari oleh {$actor->name}";
            if ($cleanNote !== '') {
                $auditSuffix .= " ({$cleanNote})";
            }
            if ($clearMonetaryAmount) {
                $auditSuffix .= ' [nominal denda diganti potong cuti]';
            }
            $auditSuffix .= '.';

            $existingNotes = trim((string) $locked->notes);
            $combinedNotes = $existingNotes !== '' ? $existingNotes.' '.$auditSuffix : $auditSuffix;

            $locked->update([
                'amount' => $clearMonetaryAmount ? 0 : $locked->amount,
                'leave_deduction_days' => $days,
                'is_leave_deducted' => true,
                'notes' => $combinedNotes,
            ]);

            return $locked->fresh(['user', 'penaltyRule', 'waivedBy']);
        });

        $this->badgeService->forget();

        return $updated;
    }

    /**
     * @throws ValidationException
     */
    public function waive(AttendancePenalty $penalty, User $waivedBy, string $reason): AttendancePenalty
    {
        $updated = DB::transaction(function () use ($penalty, $waivedBy, $reason): AttendancePenalty {
            $locked = AttendancePenalty::query()->whereKey($penalty->id)->lockForUpdate()->firstOrFail();

            if ($locked->is_waived) {
                throw ValidationException::withMessages([
                    'waived_reason' => 'Denda ini sudah dibebaskan sebelumnya.',
                ]);
            }

            if ($locked->is_leave_deducted && $locked->leave_deduction_days > 0) {
                $year = (int) $locked->penalty_date->year;
                $lockedBalance = LeaveBalance::query()
                    ->where('user_id', $locked->user_id)
                    ->where('year', $year)
                    ->lockForUpdate()
                    ->first();

                if ($lockedBalance !== null) {
                    $restoredUsed = max(0, (int) $lockedBalance->used_days - (int) $locked->leave_deduction_days);
                    $lockedBalance->update([
                        'used_days' => $restoredUsed,
                        'remaining_days' => max(0, (int) $lockedBalance->total_quota - $restoredUsed),
                    ]);
                }
            }

            $locked->update([
                'is_waived' => true,
                'waived_by' => $waivedBy->id,
                'waived_at' => now(),
                'waived_reason' => trim($reason),
            ]);

            return $locked->fresh(['user', 'penaltyRule', 'waivedBy']);
        });

        $this->badgeService->forget();

        return $updated;
    }

    private function createPenaltyIdempotently(
        Attendance $attendance,
        PenaltyRule $rule,
        PenaltyRuleType $penaltyType,
        int $lateMinutes,
        float $amount,
        int $requestedLeaveDays,
        string $baseNotes
    ): AttendancePenalty {
        $penalty = DB::transaction(function () use (
            $attendance,
            $rule,
            $penaltyType,
            $lateMinutes,
            $amount,
            $requestedLeaveDays,
            $baseNotes
        ): AttendancePenalty {
            $existing = AttendancePenalty::query()
                ->where('attendance_id', $attendance->id)
                ->where('penalty_rule_id', $rule->id)
                ->lockForUpdate()
                ->first();

            if ($existing !== null) {
                return $existing;
            }

            $actualDeductedDays = 0;
            $isLeaveDeducted = false;
            $notes = $baseNotes;

            if ($requestedLeaveDays > 0) {
                $user = $attendance->relationLoaded('user')
                    ? $attendance->user
                    : User::query()->find($attendance->user_id);

                if ($user !== null && $user->canRequestAnnualLeave()) {
                    $year = (int) $attendance->work_date->year;
                    $balance = $this->leaveBalanceService->getOrCreateForUser($user, $year);
                    $lockedBalance = LeaveBalance::query()->whereKey($balance->id)->lockForUpdate()->firstOrFail();

                    $actualDeductedDays = min($requestedLeaveDays, (int) $lockedBalance->remaining_days);

                    if ($actualDeductedDays > 0) {
                        $lockedBalance->update([
                            'used_days' => $lockedBalance->used_days + $actualDeductedDays,
                            'remaining_days' => $lockedBalance->remaining_days - $actualDeductedDays,
                        ]);

                        $isLeaveDeducted = true;
                        $notes .= " Potong cuti {$actualDeductedDays} hari.";
                        if ($actualDeductedDays < $requestedLeaveDays) {
                            $notes .= " (sisa kuota terbatas {$actualDeductedDays} hari).";
                        }
                    } else {
                        $notes .= ' Sisa kuota cuti 0 hari, tidak memotong cuti.';
                    }
                } else {
                    $notes .= ' Tidak memotong cuti (akun tidak memiliki kuota cuti tahunan).';
                }
            }

            return AttendancePenalty::query()->create([
                'attendance_id' => $attendance->id,
                'user_id' => $attendance->user_id,
                'penalty_rule_id' => $rule->id,
                'penalty_type' => $penaltyType,
                'penalty_date' => $attendance->work_date->toDateString(),
                'late_minutes' => $lateMinutes,
                'amount' => $amount,
                'leave_deduction_days' => $actualDeductedDays,
                'is_leave_deducted' => $isLeaveDeducted,
                'notes' => $notes,
            ]);
        });

        $this->badgeService->forget();

        return $penalty;
    }
}
