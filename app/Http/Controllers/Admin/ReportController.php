<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AttendanceStatus;
use App\Exports\AttendanceReportExport;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ClearReportAttendancesRequest;
use App\Http\Requests\Admin\StoreReportAttendanceRequest;
use App\Http\Requests\Admin\UpdateReportAttendanceRequest;
use App\Models\Attendance;
use App\Models\OfficeLocation;
use App\Models\Shift;
use App\Models\User;
use App\Services\AttendanceReportManagementService;
use App\Services\AttendanceReportService;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;
use Maatwebsite\Excel\Excel as ExcelWriter;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

class ReportController extends Controller
{
    private const int MAX_PDF_RANGE_DAYS = 93;

    public function __construct(
        private readonly AttendanceReportService $reportService,
        private readonly AttendanceReportManagementService $managementService,
    ) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $canViewPayroll = $user?->canViewPayrollSummary() ?? false;
        $canViewLogs = $user?->canViewAttendanceLogs() ?? false;
        abort_unless($canViewPayroll || $canViewLogs, 403);

        [$startDate, $endDate, $division, $userId, $onlyMissingClockOut] = $this->parseFilters($request);

        $report = $this->reportService->generate($startDate, $endDate, $division, $userId, includeDetails: false, onlyMissingClockOut: $onlyMissingClockOut);

        if (! $canViewPayroll) {
            $report['summary_rows'] = collect();
        }

        $detailRows = $canViewLogs
            ? $this->reportService
                ->detailQuery($startDate, $endDate, $division, $userId, $onlyMissingClockOut)
                ->paginate(25)
                ->withQueryString()
            : new LengthAwarePaginator([], 0, 25);

        $overtimeByUserDate = $canViewLogs
            ? $this->reportService->buildApprovedOvertimeByUserDate(
                $startDate->toDateString(),
                $endDate->toDateString(),
                $detailRows->getCollection()->pluck('user_id')->filter()->unique()->values()
            )
            : [];

        $divisions = User::query()
            ->attendanceTracked()
            ->select('division')
            ->distinct()
            ->orderBy('division')
            ->pluck('division');

        $employees = User::query()
            ->attendanceTracked()
            ->orderBy('name')
            ->get(['id', 'employee_code', 'name', 'division', 'default_office_id']);

        $shifts = $canViewLogs
            ? Shift::query()
                ->orderBy('start_time')
                ->orderBy('id')
                ->get(['id', 'name', 'start_time', 'end_time', 'is_overnight'])
            : collect();

        $offices = $canViewLogs
            ? OfficeLocation::query()
                ->orderBy('name')
                ->get(['id', 'name'])
            : collect();

        return view('admin.reports.index', [
            'report' => $report,
            'detailRows' => $detailRows,
            'overtimeByUserDate' => $overtimeByUserDate,
            'divisions' => $divisions,
            'employees' => $employees,
            'shifts' => $shifts,
            'offices' => $offices,
            'statusOptions' => AttendanceStatus::cases(),
            'canViewPayroll' => $canViewPayroll,
            'canViewLogs' => $canViewLogs,
            'canManageReports' => $user?->canManageAttendanceReports() ?? false,
            'clearConfirmationKeyword' => ClearReportAttendancesRequest::CONFIRMATION_KEYWORD,
            'filters' => [
                'start_date' => $startDate->toDateString(),
                'end_date' => $endDate->toDateString(),
                'division' => $division ?? '',
                'user_id' => $userId ? (string) $userId : '',
                'condition' => $onlyMissingClockOut ? 'missing_clock_out' : 'all',
            ],
        ]);
    }

    public function store(StoreReportAttendanceRequest $request): RedirectResponse
    {
        abort_unless($request->user()?->canManageAttendanceReports(), 403);

        $created = $this->managementService->createRecord($request->user(), $request->validated());

        return redirect()
            ->route('admin.reports.index', $this->preserveFilterQuery($request, 'detail'))
            ->with('success', "Data rekap absensi {$created->user?->name} tanggal {$created->work_date->translatedFormat('d M Y')} berhasil ditambahkan.");
    }

    public function update(UpdateReportAttendanceRequest $request, Attendance $attendance): RedirectResponse
    {
        abort_unless($request->user()?->canManageAttendanceReports(), 403);

        $updated = $this->managementService->updateRecord($request->user(), $attendance, $request->validated());

        return redirect()
            ->route('admin.reports.index', $this->preserveFilterQuery($request, 'detail'))
            ->with('success', "Data rekap absensi {$updated->user?->name} tanggal {$updated->work_date->translatedFormat('d M Y')} berhasil diperbarui.");
    }

    public function destroy(Request $request, Attendance $attendance): RedirectResponse
    {
        abort_unless($request->user()?->canManageAttendanceReports(), 403);

        $label = ($attendance->user?->name ?? 'Karyawan').' ('.$attendance->work_date->translatedFormat('d M Y').')';
        $this->managementService->deleteRecord($request->user(), $attendance);

        return redirect()
            ->route('admin.reports.index', $this->preserveFilterQuery($request, 'detail'))
            ->with('success', "Data rekap absensi {$label} beserta relasi absen pulang dan penalti terkait berhasil dihapus.");
    }

    public function clearAll(ClearReportAttendancesRequest $request): RedirectResponse
    {
        abort_unless($request->user()?->canManageAttendanceReports(), 403);

        $validated = $request->validated();
        $scope = (string) $validated['scope'];

        $counts = $this->managementService->clearRecords($request->user(), $scope, [
            'start_date' => $validated['start_date'] ?? null,
            'end_date' => $validated['end_date'] ?? null,
            'division' => $validated['division'] ?? null,
            'user_id' => isset($validated['user_id']) ? (int) $validated['user_id'] : null,
            'only_missing_clock_out' => ($validated['condition'] ?? 'all') === 'missing_clock_out',
        ]);

        $scopeLabel = $scope === 'all' ? 'seluruh data rekap' : 'data rekap sesuai filter';

        return redirect()
            ->route('admin.reports.index', $this->preserveFilterQuery($request))
            ->with(
                'success',
                "Pembersihan {$scopeLabel} selesai: {$counts['attendances']} absen masuk, {$counts['checkouts']} absen pulang, dan {$counts['penalties']} denda terkait berhasil dihapus."
            );
    }

    public function exportExcel(Request $request): BinaryFileResponse|RedirectResponse
    {
        $user = $request->user();
        $canViewPayroll = $user?->canViewPayrollSummary() ?? false;
        $canViewLogs = $user?->canViewAttendanceLogs() ?? false;
        abort_unless($canViewPayroll || $canViewLogs, 403);

        [$startDate, $endDate, $division, $userId, $onlyMissingClockOut] = $this->parseFilters($request);

        try {
            if (! app()->runningUnitTests()) {
                @set_time_limit(120);
            }

            File::ensureDirectoryExists(storage_path('framework/cache/laravel-excel'));

            $generatedReport = $this->reportService->generate($startDate, $endDate, $division, $userId, includeDetails: false, onlyMissingClockOut: $onlyMissingClockOut);
            $summaryRows = $canViewPayroll ? $generatedReport['summary_rows'] : collect();
            $overtimeSummaryRows = (! $canViewPayroll && $canViewLogs)
                ? $generatedReport['overtime_summary_rows']
                : null;
            $detailQuery = $canViewLogs
                ? $this->reportService->detailQuery($startDate, $endDate, $division, $userId, $onlyMissingClockOut)
                : null;
            $overtimeByUserDate = $canViewLogs
                ? $this->reportService->buildApprovedOvertimeByUserDate(
                    $startDate->toDateString(),
                    $endDate->toDateString(),
                    $generatedReport['overtime_summary_rows']->pluck('user_id')->filter()->unique()->values()
                )
                : [];

            $prefix = match (true) {
                $canViewPayroll && $canViewLogs => 'rekap-absensi-payroll',
                $canViewPayroll => 'rekap-payroll',
                default => 'rekap-log-harian',
            };

            $filename = sprintf(
                '%s-%s-sd-%s.xlsx',
                $prefix,
                $startDate->format('Ymd'),
                $endDate->format('Ymd')
            );

            $isFinancePenaltyOnly = $canViewPayroll && ! $canViewLogs;

            return Excel::download(
                new AttendanceReportExport(
                    $summaryRows,
                    $detailQuery,
                    $canViewPayroll,
                    $canViewLogs,
                    $isFinancePenaltyOnly,
                    $overtimeSummaryRows,
                    $overtimeByUserDate
                ),
                $filename,
                ExcelWriter::XLSX,
                [
                    'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                    'Cache-Control' => 'no-store, no-cache, must-revalidate',
                ]
            );
        } catch (Throwable $exception) {
            Log::error('attendance_report.export_excel_failed', [
                'user_id' => $user?->id,
                'role' => $user?->role?->value,
                'error' => $exception->getMessage(),
            ]);

            return redirect()
                ->route('admin.reports.index', $request->query())
                ->with('error', 'Export Excel gagal diproses oleh server. Pastikan ekstensi PHP zip/xml aktif dan folder storage dapat ditulis.');
        }
    }

    public function exportPdf(Request $request): Response|RedirectResponse
    {
        $user = $request->user();
        $canViewPayroll = $user?->canViewPayrollSummary() ?? false;
        $canViewLogs = $user?->canViewAttendanceLogs() ?? false;
        abort_unless($canViewPayroll || $canViewLogs, 403);

        [$startDate, $endDate, $division, $userId, $onlyMissingClockOut] = $this->parseFilters($request);

        if ($startDate->diffInDays($endDate) > self::MAX_PDF_RANGE_DAYS) {
            return redirect()
                ->route('admin.reports.index', $request->query())
                ->with('error', 'Export PDF dibatasi maksimal 93 hari per unduhan agar performa tetap stabil. Gunakan Export Excel untuk rentang lebih panjang.');
        }

        try {
            if (! app()->runningUnitTests()) {
                @set_time_limit(120);
            }

            $fontDir = storage_path('fonts');
            $tempDir = storage_path('framework/cache/dompdf');
            File::ensureDirectoryExists($fontDir);
            File::ensureDirectoryExists($tempDir);

            $report = $this->reportService->generate($startDate, $endDate, $division, $userId, includeDetails: $canViewLogs, onlyMissingClockOut: $onlyMissingClockOut);
            if (! $canViewPayroll) {
                $report['summary_rows'] = collect();
            }
            $selectedEmployee = $userId !== null ? User::query()->find($userId) : null;

            $brandLogoDataUri = $this->resolvePdfBrandLogoDataUri();

            $isFinancePenaltyOnly = $canViewPayroll && ! $canViewLogs;
            $pdfView = $isFinancePenaltyOnly ? 'admin.reports.pdf-finance' : 'admin.reports.pdf';
            $paperOrientation = $isFinancePenaltyOnly ? 'portrait' : 'landscape';

            $pdf = Pdf::setOption([
                'fontDir' => $fontDir,
                'fontCache' => $fontDir,
                'tempDir' => $tempDir,
                'isRemoteEnabled' => false,
                'isHtml5ParserEnabled' => true,
            ])->loadView($pdfView, [
                'report' => $report,
                'divisionFilter' => $division,
                'selectedEmployee' => $selectedEmployee,
                'onlyMissingClockOut' => $onlyMissingClockOut,
                'canViewPayroll' => $canViewPayroll,
                'canViewLogs' => $canViewLogs,
                'brandLogoDataUri' => $brandLogoDataUri,
                'printedAt' => now(),
                'printedBy' => $user,
            ])->setPaper('a4', $paperOrientation);

            $prefix = match (true) {
                $canViewPayroll && $canViewLogs => 'laporan-absensi-payroll',
                $canViewPayroll => 'laporan-denda-payroll',
                default => 'laporan-log-harian',
            };

            $filename = sprintf(
                '%s-%s-sd-%s.pdf',
                $prefix,
                $startDate->format('Ymd'),
                $endDate->format('Ymd')
            );

            return $pdf->download($filename);
        } catch (Throwable $exception) {
            Log::error('attendance_report.export_pdf_failed', [
                'user_id' => $user?->id,
                'role' => $user?->role?->value,
                'error' => $exception->getMessage(),
            ]);

            return redirect()
                ->route('admin.reports.index', $request->query())
                ->with('error', 'Export PDF gagal diproses oleh server. Silakan coba lagi atau periksa log server.');
        }
    }

    /**
     * Prefer baseline JPEG logo for DomPDF because CPDF embeds JPEG natively without requiring PHP's GD extension.
     */
    private function resolvePdfBrandLogoDataUri(): ?string
    {
        $jpegPath = public_path('images/logo-gayuh-pdf.jpg');
        if (is_file($jpegPath) && is_readable($jpegPath)) {
            $bytes = file_get_contents($jpegPath);
            if ($bytes !== false && $bytes !== '') {
                return 'data:image/jpeg;base64,'.base64_encode($bytes);
            }
        }

        if (extension_loaded('gd')) {
            $pngPath = public_path('images/logo-gayuh.png');
            if (is_file($pngPath) && is_readable($pngPath)) {
                $bytes = file_get_contents($pngPath);
                if ($bytes !== false && $bytes !== '') {
                    return 'data:image/png;base64,'.base64_encode($bytes);
                }
            }
        }

        return null;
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
        } catch (Throwable) {
            $startDate = $defaultStart;
        }

        try {
            $endDate = $request->filled('end_date')
                ? CarbonImmutable::parse((string) $request->query('end_date'), $tz)->endOfDay()
                : $defaultEnd;
        } catch (Throwable) {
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

    /**
     * @return array<string, string>
     */
    private function preserveFilterQuery(Request $request, ?string $tab = null): array
    {
        $query = array_filter([
            'start_date' => $request->input('filter_start_date', $request->query('start_date')),
            'end_date' => $request->input('filter_end_date', $request->query('end_date')),
            'division' => $request->input('filter_division', $request->query('division')),
            'user_id' => $request->input('filter_user_id', $request->query('user_id')),
            'condition' => $request->input('filter_condition', $request->query('condition')),
            'tab' => $tab,
        ], static fn (mixed $v): bool => $v !== null && $v !== '');

        return array_map(static fn (mixed $v): string => (string) $v, $query);
    }
}
