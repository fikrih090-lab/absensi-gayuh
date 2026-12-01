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
     * @param  Builder<Attendance>  $detailQuery
     */
    public function __construct(
        private readonly Collection $summaryRows,
        private readonly Builder $detailQuery,
    ) {}

    /**
     * @return array<int, Export>
     */
    public function sheets(): array
    {
        return [
            new AttendancePayrollSummarySheet($this->summaryRows),
            new AttendanceDailyDetailSheet($this->detailQuery),
        ];
    }
}
