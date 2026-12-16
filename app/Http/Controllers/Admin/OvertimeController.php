<?php

namespace App\Http\Controllers\Admin;

use App\Enums\OvertimeStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ReviewOvertimeRequest;
use App\Http\Requests\Admin\StoreDirectOvertimeRequest;
use App\Http\Requests\StoreOvertimeRequest;
use App\Models\OvertimeRequest;
use App\Models\User;
use App\Services\OvertimeService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class OvertimeController extends Controller
{
    public function __construct(
        private readonly OvertimeService $overtimeService,
    ) {}

    public function index(Request $request): View
    {
        $tz = config('app.timezone', 'Asia/Jakarta');
        $statusFilter = trim((string) $request->query('status', ''));
        $divisionFilter = trim((string) $request->query('division', ''));
        $monthParam = trim((string) $request->query('month', CarbonImmutable::now($tz)->format('Y-m')));

        try {
            $selectedMonth = CarbonImmutable::createFromFormat('Y-m', $monthParam, $tz)->startOfMonth();
        } catch (\Throwable) {
            $selectedMonth = CarbonImmutable::now($tz)->startOfMonth();
        }

        $query = OvertimeRequest::query()
            ->with([
                'user:id,employee_code,name,division,role',
                'approver:id,name',
                'attendance.shift:id,name,start_time,end_time,is_overnight',
                'attendance.checkout',
            ])
            ->whereBetween('overtime_date', [
                $selectedMonth->startOfMonth()->toDateString(),
                $selectedMonth->endOfMonth()->toDateString(),
            ])
            ->orderByRaw("CASE WHEN status = 'pending' THEN 0 ELSE 1 END")
            ->latest('overtime_date')
            ->latest('id');

        if (in_array($statusFilter, OvertimeStatus::values(), true)) {
            $query->where('status', $statusFilter);
        }

        if ($divisionFilter !== '') {
            $query->whereHas('user', fn ($q) => $q->where('division', $divisionFilter));
        }

        $overtimes = $query->paginate(20)->withQueryString();

        $monthBase = OvertimeRequest::query()->whereBetween('overtime_date', [
            $selectedMonth->startOfMonth()->toDateString(),
            $selectedMonth->endOfMonth()->toDateString(),
        ]);

        $pendingCount = (clone $monthBase)->pending()->count();
        $approvedRecords = (clone $monthBase)->approved()->get(['requested_minutes', 'approved_minutes', 'status']);
        $approvedMinutes = (int) $approvedRecords->sum(fn (OvertimeRequest $row): int => $row->effectiveMinutes());
        $rejectedCount = (clone $monthBase)->where('status', OvertimeStatus::Rejected)->count();

        $allActiveUsers = User::query()
            ->active()
            ->orderBy('name')
            ->get(['id', 'employee_code', 'name', 'division', 'role']);

        $divisions = $allActiveUsers
            ->pluck('division')
            ->filter(fn (?string $d): bool => trim((string) $d) !== '')
            ->unique()
            ->sort()
            ->values();

        return view('admin.overtimes.index', [
            'overtimes' => $overtimes,
            'employees' => $allActiveUsers,
            'divisions' => $divisions,
            'selectedMonth' => $selectedMonth,
            'monthInputValue' => $selectedMonth->format('Y-m'),
            'statusFilter' => $statusFilter,
            'divisionFilter' => $divisionFilter,
            'summary' => [
                'pending' => $pendingCount,
                'approved_count' => $approvedRecords->count(),
                'approved_hours' => sprintf('%dj %dm', intdiv($approvedMinutes, 60), $approvedMinutes % 60),
                'rejected_count' => $rejectedCount,
            ],
        ]);
    }

    public function storeSelf(StoreOvertimeRequest $request): RedirectResponse
    {
        $this->overtimeService->submit(
            user: $request->user(),
            data: $request->validated(),
            attachment: $request->file('attachment'),
        );

        return redirect()
            ->route('admin.overtimes.index')
            ->with('success', 'Pengajuan lembur Anda berhasil dikirim.');
    }

    public function storeDirect(StoreDirectOvertimeRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $target = User::query()->findOrFail((int) $validated['user_id']);

        $created = $this->overtimeService->createDirect(
            actor: $request->user(),
            target: $target,
            data: $validated,
            attachment: $request->file('attachment'),
        );

        return redirect()
            ->route('admin.overtimes.index', ['month' => $created->overtime_date->format('Y-m')])
            ->with('success', "Lembur {$target->name} ({$created->formattedDuration()}) berhasil dicatat dan langsung disetujui.");
    }

    public function approve(ReviewOvertimeRequest $request, OvertimeRequest $overtimeRequest): RedirectResponse
    {
        $validated = $request->validated();
        $approvedMinutes = isset($validated['approved_minutes']) && $validated['approved_minutes'] !== ''
            ? (int) $validated['approved_minutes']
            : null;

        $approved = $this->overtimeService->approve(
            overtime: $overtimeRequest,
            approver: $request->user(),
            approvedMinutes: $approvedMinutes,
            reviewNotes: $validated['review_notes'] ?? null,
        );

        return redirect()
            ->route('admin.overtimes.index', $request->only(['month', 'status', 'division']))
            ->with('success', "Pengajuan lembur {$approved->user?->name} ({$approved->formattedDuration()}) disetujui.");
    }

    public function reject(ReviewOvertimeRequest $request, OvertimeRequest $overtimeRequest): RedirectResponse
    {
        $validated = $request->validated();

        $rejected = $this->overtimeService->reject(
            overtime: $overtimeRequest,
            approver: $request->user(),
            reviewNotes: $validated['review_notes'] ?? null,
        );

        return redirect()
            ->route('admin.overtimes.index', $request->only(['month', 'status', 'division']))
            ->with('success', "Pengajuan lembur {$rejected->user?->name} telah ditolak.");
    }

    public function destroy(Request $request, OvertimeRequest $overtimeRequest): RedirectResponse
    {
        $name = $overtimeRequest->user?->name ?? 'Karyawan';
        $this->overtimeService->delete($overtimeRequest);

        return redirect()
            ->route('admin.overtimes.index', $request->only(['month', 'status', 'division']))
            ->with('success', "Data lembur {$name} berhasil dihapus.");
    }
}
