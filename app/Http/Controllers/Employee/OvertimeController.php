<?php

namespace App\Http\Controllers\Employee;

use App\Enums\OvertimeStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreOvertimeRequest;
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
        $user = $request->user();
        $tz = config('app.timezone', 'Asia/Jakarta');
        $monthStart = CarbonImmutable::now($tz)->startOfMonth()->toDateString();
        $monthEnd = CarbonImmutable::now($tz)->endOfMonth()->toDateString();

        $overtimes = $user->overtimeRequests()
            ->with(['approver:id,name', 'attendance.checkout'])
            ->latest('overtime_date')
            ->latest('id')
            ->paginate(15);

        $monthlyApprovedMinutes = (int) $user->overtimeRequests()
            ->approved()
            ->whereBetween('overtime_date', [$monthStart, $monthEnd])
            ->get()
            ->sum(fn ($item): int => $item->effectiveMinutes());

        $pendingCount = $user->overtimeRequests()->pending()->count();
        $approvedCount = $user->overtimeRequests()
            ->approved()
            ->whereBetween('overtime_date', [$monthStart, $monthEnd])
            ->count();

        return view('employee.overtimes.index', [
            'user' => $user,
            'overtimes' => $overtimes,
            'autoCandidates' => $this->overtimeService->detectAutoCandidatesForUser($user),
            'summary' => [
                'pending' => $pendingCount,
                'approved_month' => $approvedCount,
                'approved_minutes' => $monthlyApprovedMinutes,
                'formatted_approved_hours' => sprintf('%dj %dm', intdiv($monthlyApprovedMinutes, 60), $monthlyApprovedMinutes % 60),
            ],
            'statusCases' => OvertimeStatus::cases(),
        ]);
    }

    public function store(StoreOvertimeRequest $request): RedirectResponse
    {
        $this->overtimeService->submit(
            user: $request->user(),
            data: $request->validated(),
            attachment: $request->file('attachment'),
        );

        return redirect()
            ->route('employee.overtimes.index')
            ->with('success', 'Pengajuan lembur berhasil dikirim dan menunggu persetujuan manajemen.');
    }
}
