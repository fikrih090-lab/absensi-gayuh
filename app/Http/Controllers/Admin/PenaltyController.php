<?php

namespace App\Http\Controllers\Admin;

use App\Enums\PenaltyRuleType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StorePenaltyRuleRequest;
use App\Http\Requests\Admin\UpdatePenaltyRuleRequest;
use App\Http\Requests\Admin\WaivePenaltyRequest;
use App\Models\AttendancePenalty;
use App\Models\PenaltyRule;
use App\Models\User;
use App\Services\PenaltyService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

class PenaltyController extends Controller
{
    public function __construct(
        private readonly PenaltyService $penaltyService,
    ) {}

    public function index(Request $request): View
    {
        $timezone = config('app.timezone', 'Asia/Jakarta');
        $monthParam = (string) $request->query('month', now($timezone)->format('Y-m'));
        $division = trim((string) $request->query('division', ''));
        $statusFilter = trim((string) $request->query('status', 'all'));
        $search = trim((string) $request->query('q', ''));
        $activeTab = $request->query('tab') === 'rules' ? 'rules' : 'penalties';

        try {
            $selectedMonth = CarbonImmutable::createFromFormat('Y-m', $monthParam, $timezone)->startOfMonth();
        } catch (\Throwable) {
            $selectedMonth = CarbonImmutable::now($timezone)->startOfMonth();
        }

        $startStr = $selectedMonth->startOfMonth()->toDateString();
        $endStr = $selectedMonth->endOfMonth()->toDateString();

        $baseMonthQuery = AttendancePenalty::query()
            ->whereBetween('penalty_date', [$startStr, $endStr]);

        $monthPenaltiesSummary = (clone $baseMonthQuery)->get(['amount', 'is_waived', 'penalty_type']);
        $activeAmount = (float) $monthPenaltiesSummary->where('is_waived', false)->sum('amount');

        $query = AttendancePenalty::query()
            ->with([
                'user:id,employee_code,name,division',
                'attendance:id,work_date,clock_in_at,clock_out_at,is_missing_clock_out,late_minutes',
                'penaltyRule:id,name,code,rule_type',
                'waivedBy:id,name',
            ])
            ->whereBetween('penalty_date', [$startStr, $endStr])
            ->orderByDesc('penalty_date')
            ->orderByDesc('id');

        if ($statusFilter === 'active') {
            $query->active();
        } elseif ($statusFilter === 'waived') {
            $query->waived();
        } elseif ($statusFilter === 'missing_clock_out') {
            $query->where(function ($q): void {
                $q->where('penalty_type', PenaltyRuleType::NoClockOut)
                    ->orWhereHas('attendance', fn ($att) => $att->where('is_missing_clock_out', true));
            });
        }

        if ($division !== '') {
            $query->whereHas('user', fn ($q) => $q->where('division', $division));
        }

        if ($search !== '') {
            $query->whereHas('user', function ($q) use ($search): void {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('employee_code', 'like', "%{$search}%")
                    ->orWhere('division', 'like', "%{$search}%");
            });
        }

        $rules = PenaltyRule::query()
            ->withCount('attendancePenalties')
            ->orderBy('rule_type')
            ->orderBy('min_late_minutes')
            ->orderBy('id')
            ->get();

        $divisions = User::query()
            ->employees()
            ->select('division')
            ->distinct()
            ->orderBy('division')
            ->pluck('division');

        return view('admin.penalties.index', [
            'selectedMonth' => $selectedMonth,
            'monthInputValue' => $selectedMonth->format('Y-m'),
            'penalties' => $query->paginate(15)->withQueryString(),
            'rules' => $rules,
            'ruleTypes' => PenaltyRuleType::cases(),
            'divisions' => $divisions,
            'activeTab' => $activeTab,
            'filters' => [
                'month' => $selectedMonth->format('Y-m'),
                'division' => $division,
                'status' => $statusFilter,
                'q' => $search,
            ],
            'stats' => [
                'active_amount' => $activeAmount,
                'formatted_active_amount' => 'Rp '.number_format($activeAmount, 0, ',', '.'),
                'active_count' => $monthPenaltiesSummary->where('is_waived', false)->count(),
                'waived_count' => $monthPenaltiesSummary->where('is_waived', true)->count(),
                'missing_clock_out_count' => $monthPenaltiesSummary->where('penalty_type', PenaltyRuleType::NoClockOut)->count(),
                'active_rules_count' => $rules->where('is_active', true)->count(),
            ],
        ]);
    }

    public function storeRule(StorePenaltyRuleRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $ruleType = PenaltyRuleType::from($validated['rule_type']);
        $code = trim((string) ($validated['code'] ?? ''));

        if ($code === '') {
            $code = $ruleType === PenaltyRuleType::NoClockOut && ! PenaltyRule::query()->forCode(PenaltyRule::CODE_NO_CLOCK_OUT)->exists()
                ? PenaltyRule::CODE_NO_CLOCK_OUT
                : Str::slug($ruleType->value.'_'.Str::random(5), '_');
        }

        $isLateRule = $ruleType !== PenaltyRuleType::NoClockOut;

        PenaltyRule::query()->create([
            'code' => strtolower($code),
            'rule_type' => $ruleType,
            'name' => trim($validated['name']),
            'description' => isset($validated['description']) ? trim((string) $validated['description']) : null,
            'min_late_minutes' => $isLateRule ? ($validated['min_late_minutes'] ?? 1) : null,
            'max_late_minutes' => $ruleType === PenaltyRuleType::LateTiered ? ($validated['max_late_minutes'] ?? null) : null,
            'amount' => $validated['amount'],
            'max_amount' => $ruleType === PenaltyRuleType::LatePerMinute ? ($validated['max_amount'] ?? null) : null,
            'is_active' => $request->boolean('is_active', true),
        ]);

        return redirect()
            ->route('admin.penalties.index', ['tab' => 'rules'])
            ->with('success', 'Aturan denda baru berhasil ditambahkan.');
    }

    public function updateRule(UpdatePenaltyRuleRequest $request, PenaltyRule $penaltyRule): RedirectResponse
    {
        $validated = $request->validated();
        $ruleType = PenaltyRuleType::from($validated['rule_type']);
        $isLateRule = $ruleType !== PenaltyRuleType::NoClockOut;

        $penaltyRule->update([
            'code' => strtolower(trim($validated['code'])),
            'rule_type' => $ruleType,
            'name' => trim($validated['name']),
            'description' => isset($validated['description']) ? trim((string) $validated['description']) : null,
            'min_late_minutes' => $isLateRule ? ($validated['min_late_minutes'] ?? 1) : null,
            'max_late_minutes' => $ruleType === PenaltyRuleType::LateTiered ? ($validated['max_late_minutes'] ?? null) : null,
            'amount' => $validated['amount'],
            'max_amount' => $ruleType === PenaltyRuleType::LatePerMinute ? ($validated['max_amount'] ?? null) : null,
            'is_active' => $request->boolean('is_active'),
        ]);

        return redirect()
            ->route('admin.penalties.index', ['tab' => 'rules'])
            ->with('success', "Aturan denda {$penaltyRule->name} berhasil diperbarui.");
    }

    public function toggleRule(PenaltyRule $penaltyRule): RedirectResponse
    {
        $penaltyRule->update(['is_active' => ! $penaltyRule->is_active]);

        $statusLabel = $penaltyRule->is_active ? 'diaktifkan' : 'dinonaktifkan';

        return redirect()
            ->route('admin.penalties.index', ['tab' => 'rules'])
            ->with('success', "Aturan denda {$penaltyRule->name} berhasil {$statusLabel}.");
    }

    public function destroyRule(PenaltyRule $penaltyRule): RedirectResponse
    {
        if ($penaltyRule->attendancePenalties()->exists()) {
            return redirect()
                ->route('admin.penalties.index', ['tab' => 'rules'])
                ->with('error', "Aturan {$penaltyRule->name} tidak dapat dihapus karena sudah dipakai pada riwayat denda. Nonaktifkan saja aturan tersebut.");
        }

        $name = $penaltyRule->name;
        $penaltyRule->delete();

        return redirect()
            ->route('admin.penalties.index', ['tab' => 'rules'])
            ->with('success', "Aturan denda {$name} berhasil dihapus.");
    }

    public function waive(WaivePenaltyRequest $request, AttendancePenalty $attendancePenalty): RedirectResponse
    {
        $this->penaltyService->waive(
            $attendancePenalty,
            $request->user(),
            (string) $request->validated('waived_reason'),
        );

        return redirect()
            ->route('admin.penalties.index', array_filter([
                'month' => $request->input('month'),
                'division' => $request->input('division'),
                'status' => $request->input('status'),
            ]))
            ->with('success', "Denda milik {$attendancePenalty->user?->name} berhasil dibebaskan (waived).");
    }
}
