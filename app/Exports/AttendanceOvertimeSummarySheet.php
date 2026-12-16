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

class AttendanceOvertimeSummarySheet implements FromArray, ShouldAutoSize, WithHeadings, WithStyles, WithTitle
{
    /**
     * @param  Collection<int, array<string, mixed>>  $overtimeSummaryRows
     */
    public function __construct(
        private readonly Collection $overtimeSummaryRows,
    ) {}

    public function title(): string
    {
        return 'Rekap Lembur';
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
            'Lembur (Kali)',
            'Total Lembur (Menit)',
            'Total Lembur',
        ];
    }

    /**
     * @return array<int, array<int, mixed>>
     */
    public function array(): array
    {
        return $this->overtimeSummaryRows->map(fn (array $row): array => [
            $row['employee_code'],
            $row['name'],
            $row['division'],
            (int) ($row['overtime_count'] ?? 0),
            (int) ($row['total_overtime_minutes'] ?? 0),
            $row['formatted_overtime_hours'] ?? '0j 0m',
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
