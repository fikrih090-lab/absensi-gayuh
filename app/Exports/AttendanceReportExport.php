<?php

namespace App\Exports;

use App\Models\Attendance;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

class AttendanceReportExport implements Export, WithMultipleSheets
{
    /**
     * @param  Collection<int, array<string, mixed>>  $summaryRows
     * @param  Builder<Attendance>|null  $detailQuery
     * @param  Collection<int, array<string, mixed>>|null  $overtimeSummaryRows
     * @param  array<string, int>  $overtimeByUserDate
     */
    public function __construct(
        private readonly Collection $summaryRows,
        private readonly ?Builder $detailQuery = null,
        private readonly bool $includePayrollSummary = true,
        private readonly bool $includeDailyDetails = true,
        private readonly bool $financePenaltyOnly = false,
        private readonly ?Collection $overtimeSummaryRows = null,
        private readonly array $overtimeByUserDate = [],
    ) {}

    /**
     * @return array<int, Export>
     */
    public function sheets(): array
    {
        $sheets = [];

        if ($this->includePayrollSummary) {
            $sheets[] = $this->financePenaltyOnly
                ? new AttendanceFinancePenaltySheet($this->summaryRows)
                : new AttendancePayrollSummarySheet($this->summaryRows);
        } elseif ($this->overtimeSummaryRows !== null) {
            $sheets[] = new AttendanceOvertimeSummarySheet($this->overtimeSummaryRows);
        }

        if ($this->includeDailyDetails && $this->detailQuery !== null) {
            $sheets[] = new AttendanceDailyDetailSheet($this->detailQuery, $this->overtimeByUserDate);
        }

        return $sheets;
    }
}
