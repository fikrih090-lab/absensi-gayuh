<?php

namespace App\Services;

use App\Enums\PenaltyRuleType;
use App\Models\Attendance;
use App\Models\AttendancePenalty;
use App\Models\PenaltyRule;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PenaltyService
{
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

        if ($matchedRule === null || $computedAmount <= 0) {
            return null;
        }

        $penalty = AttendancePenalty::query()->firstOrCreate(
            [
                'attendance_id' => $attendance->id,
                'penalty_rule_id' => $matchedRule->id,
            ],
            [
                'user_id' => $attendance->user_id,
                'penalty_type' => $matchedRule->rule_type,
                'penalty_date' => $attendance->work_date->toDateString(),
                'late_minutes' => $lateMinutes,
                'amount' => round($computedAmount, 2),
                'notes' => "Terlambat {$lateMinutes} menit ({$matchedRule->name}).",
            ],
        );

        Cache::forget('admin.nav.badges');

        return $penalty;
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

        $penalty = AttendancePenalty::query()->firstOrCreate(
            [
                'attendance_id' => $attendance->id,
                'penalty_rule_id' => $rule->id,
            ],
            [
                'user_id' => $attendance->user_id,
                'penalty_type' => PenaltyRuleType::NoClockOut,
                'penalty_date' => $attendance->work_date->toDateString(),
                'late_minutes' => 0,
                'amount' => $rule->amount,
                'notes' => 'Penandaan otomatis ganti hari: tidak melakukan Clock-Out.',
            ],
        );

        Cache::forget('admin.nav.badges');

        return $penalty;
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

            $locked->update([
                'is_waived' => true,
                'waived_by' => $waivedBy->id,
                'waived_at' => now(),
                'waived_reason' => trim($reason),
            ]);

            return $locked->fresh(['user', 'penaltyRule', 'waivedBy']);
        });

        Cache::forget('admin.nav.badges');

        return $updated;
    }
}
