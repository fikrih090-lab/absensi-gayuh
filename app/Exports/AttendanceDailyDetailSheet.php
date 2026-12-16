<?php

namespace App\Exports;

use App\Models\Attendance;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Query\Builder;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithCustomChunkSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Streams daily attendance records in chunks to avoid loading full periods into memory.
 *
 * @implements WithMapping<Attendance>
 */
class AttendanceDailyDetailSheet implements FromQuery, ShouldAutoSize, WithCustomChunkSize, WithHeadings, WithMapping, WithStyles, WithTitle
{
    /**
     * @param  EloquentBuilder<Attendance>  $detailQuery
     * @param  array<string, int>  $overtimeByUserDate
     */
    public function __construct(
        private readonly EloquentBuilder $detailQuery,
        private readonly array $overtimeByUserDate = [],
    ) {}

    public function title(): string
    {
        return 'Detail Kehadiran';
    }

    public function query(): Builder|EloquentBuilder|Relation
    {
        return $this->detailQuery;
    }

    public function chunkSize(): int
    {
        return 500;
    }

    /**
     * @return list<string>
     */
    public function headings(): array
    {
        return [
            'Tanggal Kerja',
            'Kode Karyawan',
            'Nama Karyawan',
            'Divisi',
            'Shift',
            'Lokasi Kantor',
            'Clock-In (WIB)',
            'Tengah Malam 1 (WIB)',
            'Tengah Malam 2 (WIB)',
            'Kelengkapan Shift Malam',
            'Clock-Out (WIB)',
            'Lokasi Pulang',
            'Durasi Kerja',
            'Telat (Menit)',
            'Jarak (Meter)',
            'Status',
            'Status Pulang',
            'Total Denda (Rp)',
            'Potong Cuti (Hari)',
            'Flag Anomali',
            'Alasan Flag',
            'Lembur Disetujui',
        ];
    }

    /**
     * @param  Attendance  $row
     * @return list<mixed>
     */
    public function map(mixed $row): array
    {
        $clockOutAt = $row->resolvedClockOutAt();
        $clockOutOffice = $row->resolvedClockOutOffice() ?? $row->office;
        $isMissingClockOut = $row->isEffectivelyMissingClockOut();

        $clockOutLabel = $clockOutAt?->format('Y-m-d H:i:s')
            ?? ($isMissingClockOut ? 'Tidak Absen Pulang' : ($row->clock_in_at !== null ? 'Sedang Berlangsung' : '-'));

        $clockOutStatus = match (true) {
            $clockOutAt !== null => 'Sudah Pulang',
            $isMissingClockOut => 'Tidak Absen Pulang',
            $row->clock_in_at !== null => 'Sedang Berlangsung',
            default => '-',
        };

        $penaltyAmount = (int) round((float) $row->penalties->sum('amount'));
        $leaveDeductionDays = (int) $row->penalties->sum('leave_deduction_days');
        $requiresMidnight = $row->requiresMidnightCheckpoints();

        $midnight1Label = '-';
        if ($row->midnight_check_1_at !== null) {
            $midnight1Label = $row->midnight_check_1_at->format('Y-m-d H:i:s').' (Tercatat, Bebas Telat)';
        } elseif ($requiresMidnight) {
            $midnight1Label = 'Belum Diisi';
        }

        $midnight2Label = '-';
        if ($row->midnight_check_2_at !== null) {
            $midnight2Label = $row->midnight_check_2_at->format('Y-m-d H:i:s').' (Tercatat, Bebas Telat)';
        } elseif ($requiresMidnight) {
            $midnight2Label = 'Belum Diisi';
        }

        $overtimeKey = $row->user_id.'|'.$row->work_date->toDateString();
        $overtimeMinutes = max($row->approvedOvertimeMinutes(), (int) ($this->overtimeByUserDate[$overtimeKey] ?? 0));
        $overtimeLabel = $overtimeMinutes > 0
            ? sprintf('%dj %dm', intdiv($overtimeMinutes, 60), $overtimeMinutes % 60)
            : '-';

        return [
            $row->work_date->format('Y-m-d'),
            $row->user?->employee_code ?? '-',
            $row->user?->name ?? '-',
            $row->user?->division ?? '-',
            $row->shift?->name ?? '-',
            $row->office?->name ?? '-',
            $row->clock_in_at?->format('Y-m-d H:i:s') ?? '-',
            $midnight1Label,
            $midnight2Label,
            $row->midnightCompletionLabel() ?? '-',
            $clockOutLabel,
            $clockOutAt !== null ? ($clockOutOffice?->name ?? '-') : '-',
            $row->formattedWorkDuration() ?? ($isMissingClockOut ? 'Tidak Absen Pulang' : ($row->clock_in_at !== null ? 'Sedang Berlangsung' : '-')),
            $row->late_minutes,
            $row->distance_in_meters ?? '-',
            $row->status->label(),
            $clockOutStatus,
            $penaltyAmount,
            $leaveDeductionDays,
            $row->is_flagged ? 'YA' : 'TIDAK',
            $row->flag_reason ?? ($row->notes ?? '-'),
            $overtimeLabel,
        ];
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
