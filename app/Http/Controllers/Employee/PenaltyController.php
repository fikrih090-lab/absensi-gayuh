<?php

namespace App\Http\Controllers\Employee;

use App\Enums\PenaltyRuleType;
use App\Http\Controllers\Controller;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PenaltyController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $timezone = config('app.timezone', 'Asia/Jakarta');
        $monthParam = (string) $request->query('month', now($timezone)->format('Y-m'));

        try {
            $selectedMonth = CarbonImmutable::createFromFormat('Y-m', $monthParam, $timezone)->startOfMonth();
        } catch (\Throwable) {
            $selectedMonth = CarbonImmutable::now($timezone)->startOfMonth();
        }

        $penalties = $user->attendancePenalties()
            ->with([
                'attendance:id,work_date,clock_in_at,clock_out_at,is_missing_clock_out,late_minutes',
                'penaltyRule:id,name,code,rule_type',
                'waivedBy:id,name',
            ])
            ->whereBetween('penalty_date', [
                $selectedMonth->startOfMonth()->toDateString(),
                $selectedMonth->endOfMonth()->toDateString(),
            ])
            ->orderByDesc('penalty_date')
            ->orderByDesc('id')
            ->get();

        $activePenalties = $penalties->where('is_waived', false);
        $activeTotal = (float) $activePenalties->sum('amount');
        $activeLeaveDeductionDays = (int) $activePenalties->sum('leave_deduction_days');

        return view('employee.penalties.index', [
            'selectedMonth' => $selectedMonth,
            'monthInputValue' => $selectedMonth->format('Y-m'),
            'penalties' => $penalties,
            'summary' => [
                'active_total_amount' => $activeTotal,
                'formatted_active_total' => 'Rp '.number_format($activeTotal, 0, ',', '.'),
                'active_leave_deduction_days' => $activeLeaveDeductionDays,
                'active_count' => $activePenalties->count(),
                'waived_count' => $penalties->where('is_waived', true)->count(),
                'missing_clock_out_count' => $penalties->where('penalty_type', PenaltyRuleType::NoClockOut)->count(),
            ],
        ]);
    }
}
