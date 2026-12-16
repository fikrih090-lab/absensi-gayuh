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
     */
    public function __construct(
        private readonly Collection $summaryRows,
        private readonly ?Builder $detailQuery = null,
        private readonly bool $includePayrollSummary = true,
        private readonly bool $includeDailyDetails = true,
        private readonly bool $financePenaltyOnly = false,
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
        }

        if ($this->includeDailyDetails && $this->detailQuery !== null) {
            $sheets[] = new AttendanceDailyDetailSheet($this->detailQuery);
        }

        return $sheets;
    }
}
