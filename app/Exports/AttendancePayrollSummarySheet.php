<?php

namespace App\Exports;

use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class AttendancePayrollSummarySheet implements FromArray, ShouldAutoSize, WithHeadings, WithStyles, WithTitle
{
    /**
     * @param  Collection<int, array<string, mixed>>  $summaryRows
     */
    public function __construct(
        private readonly Collection $summaryRows,
    ) {}

    public function title(): string
    {
        return 'Rekap Payroll';
    }

    /**
     * @return list<string>
     */
    public function headings(): array
    {
        return [
            'Kode Karyawan',
            'Nama Karyawan',
            'Divisi',
            'Total Hadir',
            'Tepat Waktu',
            'Terlambat (Kali)',
            'Total Telat (Menit)',
            'Dinas Luar',
            'Sakit (Hari)',
            'Izin (Hari)',
            'Cuti (Hari)',
            'Alpha',
            'Total Jam Kerja',
            'Lembur (Kali)',
            'Total Lembur',
            'Tidak Absen Pulang',
            'Total Denda (Rp)',
            'Potong Cuti (Hari)',
            'Anomali / Flagged',
        ];
    }

    /**
     * @return array<int, array<int, mixed>>
     */
    public function array(): array
    {
        return $this->summaryRows->map(fn (array $row): array => [
            $row['employee_code'],
            $row['name'],
            $row['division'],
            $row['total_attended'],
            $row['present'],
            $row['late'],
            $row['total_late_minutes'],
            $row['field_duty'],
            $row['sakit'],
            $row['izin'],
            $row['cuti'],
            $row['absent'],
            $row['formatted_work_hours'],
            (int) ($row['overtime_count'] ?? 0),
            $row['formatted_overtime_hours'] ?? '0j 0m',
            $row['missing_clock_out'],
            (int) round((float) ($row['total_penalty_amount'] ?? 0)),
            (int) ($row['leave_deduction_days'] ?? 0),
            $row['flagged'],
        ])->all();
    }

    /**
     * @return array<int|string, array<string, mixed>>|null
     */
    public function styles(Worksheet $sheet): ?array
    {
        return [
            1 => [
                'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                'fill' => [
                    'fillType' => Fill::FILL_SOLID,
                    'startColor' => ['rgb' => '4A5578'],
                ],
            ],
        ];
    }
}
