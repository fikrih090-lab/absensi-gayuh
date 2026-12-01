<?php

namespace App\Http\Controllers\Employee;

use App\Enums\LeaveType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Employee\StoreLeaveRequest;
use App\Services\LeaveBalanceService;
use App\Services\LeaveRequestService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class LeaveRequestController extends Controller
{
    public function __construct(
        private readonly LeaveRequestService $leaveRequestService,
        private readonly LeaveBalanceService $leaveBalanceService,
    ) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $currentYear = (int) now()->year;
        $leaveBalance = $this->leaveBalanceService->getOrCreateForUser($user, $currentYear);

        $leaveRequests = $user
            ->leaveRequests()
            ->with('approver:id,name')
            ->latest()
            ->paginate(10);

        return view('employee.leaves.index', [
            'leaveTypes' => LeaveType::cases(),
            'leaveBalance' => $leaveBalance,
            'currentYear' => $currentYear,
            'leaveRequests' => $leaveRequests,
        ]);
    }

    public function store(StoreLeaveRequest $request): RedirectResponse
    {
        $this->leaveRequestService->submit(
            user: $request->user(),
            data: $request->safe()->only(['type', 'start_date', 'end_date', 'reason']),
            attachment: $request->file('attachment'),
        );

        return redirect()
            ->route('employee.leaves.index')
            ->with('success', 'Pengajuan berhasil dikirim dan sedang menunggu persetujuan HRD.');
    }
}
