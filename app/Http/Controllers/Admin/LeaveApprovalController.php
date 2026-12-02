<?php

namespace App\Http\Controllers\Admin;

use App\Enums\LeaveStatus;
use App\Enums\LeaveType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\GenerateLeaveBalancesRequest;
use App\Http\Requests\Admin\UpdateLeaveBalanceRequest;
use App\Models\LeaveBalance;
use App\Models\LeaveRequest;
use App\Services\LeaveBalanceService;
use App\Services\LeaveRequestService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class LeaveApprovalController extends Controller
{
    public function __construct(
        private readonly LeaveRequestService $leaveRequestService,
        private readonly LeaveBalanceService $leaveBalanceService,
    ) {}

    public function index(Request $request): View
    {
        $statusFilter = (string) $request->query('status', 'all');
        $typeFilter = (string) $request->query('type', 'all');
        $search = trim((string) $request->query('q', ''));
        $activeTab = $request->query('tab') === 'balances' ? 'balances' : 'requests';
        $balanceYear = max(2020, min(2100, (int) $request->query('year', (int) now()->year)));

        $query = LeaveRequest::query()
            ->with(['user:id,employee_code,name,division', 'approver:id,name'])
            ->latest();

        if (in_array($statusFilter, LeaveStatus::values(), true)) {
            $query->where('status', $statusFilter);
        }

        if (in_array($typeFilter, LeaveType::values(), true)) {
            $query->where('type', $typeFilter);
        }

        if ($search !== '') {
            $query->whereHas('user', function ($q) use ($search): void {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('employee_code', 'like', "%{$search}%")
                    ->orWhere('division', 'like', "%{$search}%");
            });
        }

        $statusTotals = LeaveRequest::query()
            ->select('status', DB::raw('COUNT(*) as total'))
            ->groupBy('status')
            ->pluck('total', 'status');

        $counts = [
            'pending' => (int) $statusTotals->get(LeaveStatus::Pending->value, 0),
            'approved' => (int) $statusTotals->get(LeaveStatus::Approved->value, 0),
            'rejected' => (int) $statusTotals->get(LeaveStatus::Rejected->value, 0),
        ];

        $leaveBalances = LeaveBalance::query()
            ->with('user:id,employee_code,name,division,is_active')
            ->forYear($balanceYear)
            ->orderBy('user_id')
            ->paginate(20, ['*'], 'balances_page')
            ->withQueryString();

        return view('admin.leaves.index', [
            'leaveRequests' => $query->paginate(12)->withQueryString(),
            'counts' => $counts,
            'statusFilter' => $statusFilter,
            'typeFilter' => $typeFilter,
            'search' => $search,
            'leaveTypes' => LeaveType::cases(),
            'leaveBalances' => $leaveBalances,
            'balanceYear' => $balanceYear,
            'activeTab' => $activeTab,
        ]);
    }

    public function approve(Request $request, LeaveRequest $leaveRequest): RedirectResponse
    {
        $this->leaveRequestService->approve($leaveRequest, $request->user());

        return redirect()
            ->route('admin.leaves.index')
            ->with('success', "Pengajuan {$leaveRequest->type->label()} milik {$leaveRequest->user->name} telah disetujui, kuota cuti diperbarui, dan disinkronkan ke kehadiran.");
    }

    public function reject(Request $request, LeaveRequest $leaveRequest): RedirectResponse
    {
        $this->leaveRequestService->reject($leaveRequest, $request->user());

        return redirect()
            ->route('admin.leaves.index')
            ->with('success', "Pengajuan {$leaveRequest->type->label()} milik {$leaveRequest->user->name} telah ditolak.");
    }

    public function generateBalances(GenerateLeaveBalancesRequest $request): RedirectResponse
    {
        $year = (int) $request->validated('year');
        $defaultQuota = (int) $request->validated('default_quota');

        $result = $this->leaveBalanceService->generateForAllEmployees($year, $defaultQuota);

        return redirect()
            ->route('admin.leaves.index', ['tab' => 'balances', 'year' => $year])
            ->with('success', "Kuota cuti tahun {$year} selesai diproses: {$result['created']} karyawan baru dibuat, {$result['existing']} sudah memiliki kuota.");
    }

    public function updateBalance(UpdateLeaveBalanceRequest $request, LeaveBalance $leaveBalance): RedirectResponse
    {
        $updated = $this->leaveBalanceService->updateQuota(
            $leaveBalance,
            (int) $request->validated('total_quota'),
        );

        return redirect()
            ->route('admin.leaves.index', ['tab' => 'balances', 'year' => $updated->year])
            ->with('success', "Kuota cuti tahun {$updated->year} untuk {$updated->user?->name} diperbarui menjadi {$updated->total_quota} hari (sisa {$updated->remaining_days} hari).");
    }
}
