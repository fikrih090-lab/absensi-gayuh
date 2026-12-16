@php
$canViewPayroll = $canViewPayroll ?? true;
$canViewLogs = $canViewLogs ?? true;
$pdfDocTitle = match (true) {
    $canViewPayroll && $canViewLogs => 'Laporan Rekap Absensi & Payroll',
    $canViewPayroll => 'Laporan Rekapitulasi Payroll',
    default => 'Laporan Log Kehadiran Harian',
};
$pdfBrandHeading = match (true) {
    $canViewPayroll && $canViewLogs => 'LAPORAN KEHADIRAN & PAYROLL',
    $canViewPayroll => 'LAPORAN REKAPITULASI PAYROLL',
    default => 'LAPORAN LOG KEHADIRAN HARIAN',
};
@endphp
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="utf-8">
    <title>{{ $pdfDocTitle }}</title>
    <style>
        @page {
            margin: 18px 22px;
        }

        body {
            font-family: DejaVu Sans, sans-serif;
            font-size: 9.5px;
            color: #252C42;
            line-height: 1.4;
        }

        .header {
            border-bottom: 2px solid #4A5578;
            padding-bottom: 10px;
            margin-bottom: 14px;
        }

        .header-table {
            width: 100%;
            border-collapse: collapse;
        }

        .brand-logo-cell {
            width: 58px;
            vertical-align: middle;
            padding-right: 10px;
        }

        .brand-logo {
            height: 40px;
            width: auto;
            display: block;
        }

        .brand {
            font-size: 15px;
            font-weight: bold;
            color: #2D3652;
            letter-spacing: 0.4px;
        }

        .brand span {
            color: #A84422;
        }

        .subtitle {
            font-size: 10px;
            color: #525C73;
            margin-top: 2px;
        }

        .meta {
            text-align: right;
            font-size: 9px;
            color: #4A5578;
        }

        .kpi-table {
            width: 100%;
            border-collapse: separate;
            border-spacing: 6px 0;
            margin: 0 -6px 14px -6px;
        }

        .kpi-box {
            background: #F7F8FA;
            border: 1px solid #E2E6EE;
            border-radius: 6px;
            padding: 7px 10px;
            text-align: center;
        }

        .kpi-label {
            font-size: 8px;
            color: #525C73;
            text-transform: uppercase;
        }

        .kpi-val {
            font-size: 13px;
            font-weight: bold;
            color: #2D3652;
            margin-top: 2px;
        }

        h2 {
            font-size: 11px;
            color: #2D3652;
            margin: 12px 0 6px 0;
            padding-left: 7px;
            border-left: 3px solid #F5B195;
        }

        table.data {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 12px;
        }

        table.data th {
            background: #4A5578;
            color: #FFFFFF;
            font-weight: bold;
            text-align: left;
            padding: 6px 6px;
            font-size: 8.5px;
            border: 1px solid #3B4566;
        }

        table.data td {
            padding: 5px 6px;
            border: 1px solid #E2E6EE;
            vertical-align: top;
        }

        table.data tr:nth-child(even) td {
            background: #FAFBFD;
        }

        .text-center {
            text-align: center !important;
        }

        .badge-flag {
            color: #8F5008;
            font-weight: bold;
        }

        .badge-missing {
            color: #B42323;
            font-weight: bold;
        }

        .sig-table {
            width: 100%;
            margin-top: 20px;
            border-collapse: collapse;
        }

        .sig-table td {
            width: 33.3%;
            text-align: center;
            vertical-align: top;
            font-size: 9px;
        }

        .sig-space {
            height: 48px;
        }

        .sig-line {
            border-top: 1px solid #4A5578;
            width: 150px;
            margin: 0 auto 4px auto;
        }
    </style>
</head>

<body>
    <div class="header">
        <table class="header-table">
            <tr>
                @if (! empty($brandLogoDataUri))
                <td class="brand-logo-cell">
                    <img src="{{ $brandLogoDataUri }}" alt="Logo GayuhNet" class="brand-logo">
                </td>
                @endif
                <td style="vertical-align: middle;">
                    <div class="brand">GAYUHNET <span>|</span> {{ $pdfBrandHeading }}</div>
                    <div class="subtitle">
                        Periode: <strong>{{ $report['start_date']->translatedFormat('d F Y') }}</strong> s.d. <strong>{{ $report['end_date']->translatedFormat('d F Y') }}</strong>
                        @if ($divisionFilter)
                        &nbsp;|&nbsp; Divisi: <strong>{{ $divisionFilter }}</strong>
                        @endif
                        @if ($selectedEmployee)
                        &nbsp;|&nbsp; Karyawan: <strong>{{ $selectedEmployee->name }} ({{ $selectedEmployee->employee_code }})</strong>
                        @endif
                        @if (! empty($onlyMissingClockOut))
                        &nbsp;|&nbsp; Filter: <strong>Tidak Absen Pulang</strong>
                        @endif
                    </div>
                </td>
                <td class="meta" style="vertical-align: middle;">
                    Dicetak: {{ $printedAt->format('d/m/Y H:i') }} WIB<br>
                    Oleh: {{ $printedBy?->name ?? 'Admin' }}
                </td>
            </tr>
        </table>
    </div>

    <table class="kpi-table">
        <tr>
            <td class="kpi-box">
                <div class="kpi-label">Karyawan</div>
                <div class="kpi-val">{{ $report['totals']['employees'] }}</div>
            </td>
            <td class="kpi-box">
                <div class="kpi-label">Total Kehadiran</div>
                <div class="kpi-val">{{ $report['totals']['attended'] }}</div>
            </td>
            <td class="kpi-box">
                <div class="kpi-label">Total Terlambat</div>
                <div class="kpi-val">{{ $report['totals']['late'] }}x ({{ $report['totals']['late_minutes'] }} mnt)</div>
            </td>
            <td class="kpi-box">
                <div class="kpi-label">Total Hari Izin/Cuti</div>
                <div class="kpi-val">{{ $report['totals']['leave_days'] }}</div>
            </td>
            <td class="kpi-box">
                <div class="kpi-label">Total Jam Kerja</div>
                <div class="kpi-val">{{ $report['totals']['formatted_work_hours'] }}</div>
            </td>
            <td class="kpi-box">
                <div class="kpi-label">Total Lembur</div>
                <div class="kpi-val">{{ $report['totals']['formatted_overtime_hours'] ?? '0j 0m' }} ({{ $report['totals']['overtime_count'] ?? 0 }}x)</div>
            </td>
            <td class="kpi-box">
                <div class="kpi-label">Tidak Absen Pulang</div>
                <div class="kpi-val">{{ $report['totals']['missing_clock_out'] }}</div>
            </td>
            <td class="kpi-box">
                <div class="kpi-label">Total Denda (Rp)</div>
                <div class="kpi-val">{{ $report['totals']['formatted_penalty'] }}</div>
            </td>
            <td class="kpi-box">
                <div class="kpi-label">Flag Anomali</div>
                <div class="kpi-val">{{ $report['totals']['flagged'] }}</div>
            </td>
        </tr>
    </table>

    @if ($canViewPayroll)
    <h2>{{ $canViewLogs ? '1. ' : '' }}Rekapitulasi Payroll per Karyawan</h2>
    <table class="data">
        <thead>
            <tr>
                <th style="width: 8%;">Kode</th>
                <th style="width: 15%;">Nama Karyawan</th>
                <th style="width: 11%;">Divisi</th>
                <th class="text-center">Hadir</th>
                <th class="text-center">Tepat</th>
                <th class="text-center">Telat</th>
                <th class="text-center">Mnt Telat</th>
                <th class="text-center">Dinas Luar</th>
                <th class="text-center">Sakit</th>
                <th class="text-center">Izin</th>
                <th class="text-center">Cuti</th>
                <th class="text-center">Alpha</th>
                <th class="text-center">Jam Kerja</th>
                <th class="text-center">Lembur</th>
                <th class="text-center">Tdk Pulang</th>
                <th class="text-center">Total Denda (Rp)</th>
                <th class="text-center">Potong Cuti</th>
                <th class="text-center">Flag</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($report['summary_rows'] as $row)
            <tr>
                <td><strong>{{ $row['employee_code'] }}</strong></td>
                <td>{{ $row['name'] }}</td>
                <td>{{ $row['division'] }}</td>
                <td class="text-center"><strong>{{ $row['total_attended'] }}</strong></td>
                <td class="text-center">{{ $row['present'] }}</td>
                <td class="text-center">{{ $row['late'] }}</td>
                <td class="text-center">{{ $row['total_late_minutes'] }}</td>
                <td class="text-center">{{ $row['field_duty'] }}</td>
                <td class="text-center">{{ $row['sakit'] }}</td>
                <td class="text-center">{{ $row['izin'] }}</td>
                <td class="text-center">{{ $row['cuti'] }}</td>
                <td class="text-center">{{ $row['absent'] }}</td>
                <td class="text-center">{{ $row['formatted_work_hours'] }}</td>
                <td class="text-center">
                    {{ $row['formatted_overtime_hours'] ?? '0j 0m' }}
                    @if (($row['overtime_count'] ?? 0) > 0)
                    ({{ $row['overtime_count'] }}x)
                    @endif
                </td>
                <td class="text-center {{ $row['missing_clock_out'] > 0 ? 'badge-missing' : '' }}">{{ $row['missing_clock_out'] }}</td>
                <td class="text-center {{ $row['total_penalty_amount'] > 0 ? 'badge-missing' : '' }}">{{ $row['formatted_penalty'] }}</td>
                <td class="text-center {{ ($row['leave_deduction_days'] ?? 0) > 0 ? 'badge-missing' : '' }}">{{ $row['leave_deduction_days'] ?? 0 }} hr</td>
                <td class="text-center {{ $row['flagged'] > 0 ? 'badge-flag' : '' }}">{{ $row['flagged'] }}</td>
            </tr>
            @empty
            <tr>
                <td colspan="18" class="text-center">Tidak ada data pada periode ini.</td>
            </tr>
            @endforelse
        </tbody>
    </table>
    @elseif ($canViewLogs)
    <h2>1. Rekap Total Lembur per Karyawan</h2>
    <table class="data">
        <thead>
            <tr>
                <th style="width: 14%;">Kode</th>
                <th style="width: 30%;">Nama Karyawan</th>
                <th style="width: 20%;">Divisi</th>
                <th class="text-center" style="width: 12%;">Jumlah Lembur</th>
                <th class="text-center" style="width: 12%;">Total Menit</th>
                <th class="text-center" style="width: 12%;">Total Jam Lembur</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($report['overtime_summary_rows'] ?? collect() as $otRow)
            <tr>
                <td><strong>{{ $otRow['employee_code'] }}</strong></td>
                <td>{{ $otRow['name'] }}</td>
                <td>{{ $otRow['division'] }}</td>
                <td class="text-center">{{ $otRow['overtime_count'] ?? 0 }}x</td>
                <td class="text-center">{{ $otRow['total_overtime_minutes'] ?? 0 }} mnt</td>
                <td class="text-center"><strong>{{ $otRow['formatted_overtime_hours'] ?? '0j 0m' }}</strong></td>
            </tr>
            @empty
            <tr>
                <td colspan="6" class="text-center">Tidak ada data karyawan pada periode ini.</td>
            </tr>
            @endforelse
        </tbody>
    </table>
    @endif

    @if ($canViewLogs)
    <h2>2. Detail Log Kehadiran Harian</h2>
    <table class="data">
        <thead>
            <tr>
                <th>Tanggal</th>
                <th>Kode</th>
                <th>Nama</th>
                <th>Divisi</th>
                <th>Shift</th>
                <th>Masuk</th>
                <th>TM 1</th>
                <th>TM 2</th>
                <th>Pulang</th>
                <th>Durasi</th>
                <th class="text-center">Lembur</th>
                <th class="text-center">Telat</th>
                <th class="text-center">Jarak</th>
                <th>Status</th>
                <th class="text-center">Denda (Rp)</th>
                <th>Catatan / Flag</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($report['detail_rows'] as $att)
            @php
            $pdfNotes = [];
            $pdfRequiresMidnight = $att->requiresMidnightCheckpoints();
            $pdfClockOutAt = $att->resolvedClockOutAt();
            $pdfClockOutOffice = $att->resolvedClockOutOffice();
            $pdfIsMissingClockOut = $att->isEffectivelyMissingClockOut();
            $pdfIsCrossDayCheckout = $pdfClockOutAt !== null && $pdfClockOutAt->toDateString() !== $att->work_date->toDateString();
            if ($pdfRequiresMidnight) {
            $pdfNotes[] = $att->midnightCompletionLabel();
            }
            if ($pdfClockOutOffice && $pdfClockOutOffice->id !== $att->office_id) {
            $pdfNotes[] = 'Pulang: '.$pdfClockOutOffice->name;
            }
            if ($pdfIsMissingClockOut) {
            $pdfNotes[] = 'Tidak Absen Pulang';
            }
            if ($att->is_flagged && $att->flag_reason) {
            $pdfNotes[] = $att->flag_reason;
            }
            if ($att->notes) {
            $pdfNotes[] = $att->notes;
            }
            $pdfRowPenalty = (float) $att->penalties->sum('amount');
            $pdfRowLeaveDeduct = (int) $att->penalties->sum('leave_deduction_days');
            $pdfOvertimeKey = $att->user_id.'|'.$att->work_date->toDateString();
            $pdfOvertimeMinutes = max($att->approvedOvertimeMinutes(), (int) (($report['overtime_by_user_date'] ?? [])[$pdfOvertimeKey] ?? 0));
            $pdfOvertimeLabel = $pdfOvertimeMinutes > 0
                ? sprintf('%dj %dm', intdiv($pdfOvertimeMinutes, 60), $pdfOvertimeMinutes % 60)
                : '-';
            @endphp
            <tr>
                <td>{{ $att->work_date->format('d/m/Y') }}</td>
                <td>{{ $att->user?->employee_code ?? '-' }}</td>
                <td>{{ $att->user?->name ?? '-' }}</td>
                <td>{{ $att->user?->division ?? '-' }}</td>
                <td>{{ $att->shift?->name ?? '-' }}</td>
                <td>{{ $att->clock_in_at?->format('H:i') ?? '-' }}</td>
                <td>
                    @if ($att->midnight_check_1_at)
                    {{ $att->midnight_check_1_at->format('H:i') }} (Rp 0)
                    @elseif ($pdfRequiresMidnight)
                    Belum
                    @else
                    -
                    @endif
                </td>
                <td>
                    @if ($att->midnight_check_2_at)
                    {{ $att->midnight_check_2_at->format('H:i') }} (Rp 0)
                    @elseif ($pdfRequiresMidnight)
                    Belum
                    @else
                    -
                    @endif
                </td>
                <td class="{{ $pdfIsMissingClockOut ? 'badge-missing' : '' }}">
                    @if ($pdfClockOutAt)
                    {{ $pdfClockOutAt->format('H:i') }}@if ($pdfIsCrossDayCheckout) (+1h)@endif
                    @elseif ($pdfIsMissingClockOut)
                    Tidak Absen Pulang
                    @elseif ($att->clock_in_at)
                    Aktif
                    @else
                    -
                    @endif
                </td>
                <td>{{ $att->formattedWorkDuration() ?? '-' }}</td>
                <td class="text-center">{{ $pdfOvertimeLabel }}</td>
                <td class="text-center">{{ $att->late_minutes }} mnt</td>
                <td class="text-center">{{ $att->distance_in_meters !== null ? $att->distance_in_meters.'m' : '-' }}</td>
                <td>{{ $att->status->label() }}</td>
                <td class="text-center {{ $pdfRowPenalty > 0 || $pdfRowLeaveDeduct > 0 ? 'badge-missing' : '' }}">
                    Rp {{ number_format($pdfRowPenalty, 0, ',', '.') }}
                    @if ($pdfRowLeaveDeduct > 0)
                    <br>Potong {{ $pdfRowLeaveDeduct }} hr cuti
                    @endif
                </td>
                <td class="{{ $pdfIsMissingClockOut ? 'badge-missing' : ($att->is_flagged ? 'badge-flag' : '') }}">
                    {{ $pdfNotes !== [] ? implode('; ', $pdfNotes) : '-' }}
                </td>
            </tr>
            @empty
            <tr>
                <td colspan="16" class="text-center">Belum ada catatan kehadiran harian pada periode ini.</td>
            </tr>
            @endforelse
        </tbody>
    </table>
    @endif

    <table class="sig-table">
        <tr>
            <td>
                Dibuat Oleh,<br><strong>{{ $canViewPayroll && ! $canViewLogs ? 'Admin Finance' : 'Human Resources (HRD)' }}</strong>
                <div class="sig-space"></div>
                <div class="sig-line"></div>
                {{ $printedBy?->name ?? 'Admin' }}
            </td>
            <td></td>
            <td>
                Disetujui Oleh,<br><strong>{{ $canViewPayroll ? 'Finance / Payroll Manager' : 'Manajemen / Admin' }}</strong>
                <div class="sig-space"></div>
                <div class="sig-line"></div>
                ( _________________________ )
            </td>
        </tr>
    </table>
</body>

</html>