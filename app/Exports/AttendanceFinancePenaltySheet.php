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

class AttendanceFinancePenaltySheet implements FromArray, ShouldAutoSize, WithHeadings, WithStyles, WithTitle
{
    /**
     * @param  Collection<int, array<string, mixed>>  $summaryRows
     */
    public function __construct(
        private readonly Collection $summaryRows,
    ) {}

    public function title(): string
    {
        return 'Rekap Denda & Lembur';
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
            'Jumlah Telat (Kali)',
            'Total Telat (Menit)',
            'Lembur (Kali)',
            'Total Lembur',
            'Total Denda (Rp)',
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
            (int) ($row['late'] ?? 0),
            (int) ($row['total_late_minutes'] ?? 0),
            (int) ($row['overtime_count'] ?? 0),
            $row['formatted_overtime_hours'] ?? '0j 0m',
            (int) round((float) ($row['total_penalty_amount'] ?? 0)),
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
