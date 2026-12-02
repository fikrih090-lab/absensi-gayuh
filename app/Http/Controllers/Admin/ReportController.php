<?php

namespace App\Http\Controllers\Admin;

use App\Exports\AttendanceReportExport;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AttendanceReportService;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ReportController extends Controller
{
    private const int MAX_PDF_RANGE_DAYS = 93;

    public function __construct(
        private readonly AttendanceReportService $reportService,
    ) {}

    public function index(Request $request): View
    {
        [$startDate, $endDate, $division, $userId, $onlyMissingClockOut] = $this->parseFilters($request);

        $report = $this->reportService->generate($startDate, $endDate, $division, $userId, includeDetails: false, onlyMissingClockOut: $onlyMissingClockOut);
        $detailRows = $this->reportService
            ->detailQuery($startDate, $endDate, $division, $userId, $onlyMissingClockOut)
            ->paginate(25)
            ->withQueryString();

        $divisions = User::query()
            ->attendanceTracked()
            ->select('division')
            ->distinct()
            ->orderBy('division')
            ->pluck('division');

        $employees = User::query()
            ->attendanceTracked()
            ->orderBy('name')
            ->get(['id', 'employee_code', 'name', 'division']);

        return view('admin.reports.index', [
            'report' => $report,
            'detailRows' => $detailRows,
            'divisions' => $divisions,
            'employees' => $employees,
            'filters' => [
                'start_date' => $startDate->toDateString(),
                'end_date' => $endDate->toDateString(),
                'division' => $division ?? '',
                'user_id' => $userId ? (string) $userId : '',
                'condition' => $onlyMissingClockOut ? 'missing_clock_out' : 'all',
            ],
        ]);
    }

    public function exportExcel(Request $request): BinaryFileResponse
    {
        [$startDate, $endDate, $division, $userId, $onlyMissingClockOut] = $this->parseFilters($request);

        $report = $this->reportService->generate($startDate, $endDate, $division, $userId, includeDetails: false, onlyMissingClockOut: $onlyMissingClockOut);
        $detailQuery = $this->reportService->detailQuery($startDate, $endDate, $division, $userId, $onlyMissingClockOut);

        $filename = sprintf(
            'rekap-absensi-%s-sd-%s.xlsx',
            $startDate->format('Ymd'),
            $endDate->format('Ymd')
        );

        return Excel::download(
            new AttendanceReportExport($report['summary_rows'], $detailQuery),
            $filename
        );
    }

    public function exportPdf(Request $request): Response|RedirectResponse
    {
        [$startDate, $endDate, $division, $userId, $onlyMissingClockOut] = $this->parseFilters($request);

        if ($startDate->diffInDays($endDate) > self::MAX_PDF_RANGE_DAYS) {
            return redirect()
                ->route('admin.reports.index', $request->query())
                ->with('error', 'Export PDF dibatasi maksimal 93 hari per unduhan agar performa tetap stabil. Gunakan Export Excel untuk rentang lebih panjang.');
        }

        $report = $this->reportService->generate($startDate, $endDate, $division, $userId, includeDetails: true, onlyMissingClockOut: $onlyMissingClockOut);
        $selectedEmployee = $userId !== null ? User::query()->find($userId) : null;

        $pdf = Pdf::loadView('admin.reports.pdf', [
            'report' => $report,
            'divisionFilter' => $division,
            'selectedEmployee' => $selectedEmployee,
            'onlyMissingClockOut' => $onlyMissingClockOut,
            'printedAt' => now(),
            'printedBy' => $request->user(),
        ])->setPaper('a4', 'landscape');

        $filename = sprintf(
            'laporan-absensi-payroll-%s-sd-%s.pdf',
            $startDate->format('Ymd'),
            $endDate->format('Ymd')
        );

        return $pdf->download($filename);
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable, 2: ?string, 3: ?int, 4: bool}
     */
    private function parseFilters(Request $request): array
    {
        $tz = config('app.timezone', 'Asia/Jakarta');
        $defaultStart = CarbonImmutable::now($tz)->startOfMonth();
        $defaultEnd = CarbonImmutable::now($tz)->endOfDay();

        try {
            $startDate = $request->filled('start_date')
                ? CarbonImmutable::parse((string) $request->query('start_date'), $tz)->startOfDay()
                : $defaultStart;
        } catch (\Throwable) {
            $startDate = $defaultStart;
        }

        try {
            $endDate = $request->filled('end_date')
                ? CarbonImmutable::parse((string) $request->query('end_date'), $tz)->endOfDay()
                : $defaultEnd;
        } catch (\Throwable) {
            $endDate = $defaultEnd;
        }

        if ($endDate->lessThan($startDate)) {
            $endDate = $startDate->endOfDay();
        }

        $division = trim((string) $request->query('division', '')) ?: null;
        $userId = $request->filled('user_id') ? (int) $request->query('user_id') : null;
        $onlyMissingClockOut = $request->query('condition') === 'missing_clock_out'
            || $request->boolean('missing_clock_out');

        return [$startDate, $endDate, $division, $userId, $onlyMissingClockOut];
    }
}
