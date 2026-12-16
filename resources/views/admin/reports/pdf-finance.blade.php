<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="utf-8">
    <title>Laporan Rekap Denda &amp; Keterlambatan Payroll</title>
    <style>
        @page {
            margin: 24px 28px;
        }

        body {
            font-family: DejaVu Sans, sans-serif;
            font-size: 10px;
            color: #252C42;
            line-height: 1.45;
        }

        .header {
            border-bottom: 2.5px solid #2D3652;
            padding-bottom: 12px;
            margin-bottom: 16px;
        }

        .header-table {
            width: 100%;
            border-collapse: collapse;
        }

        .brand-logo-cell {
            width: 66px;
            vertical-align: middle;
            padding-right: 12px;
        }

        .brand-logo {
            height: 46px;
            width: auto;
            display: block;
        }

        .brand-title {
            font-size: 15px;
            font-weight: bold;
            color: #2D3652;
            letter-spacing: 0.4px;
        }

        .brand-title span {
            color: #A84422;
        }

        .doc-subtitle {
            font-size: 10px;
            color: #525C73;
            margin-top: 3px;
        }

        .meta {
            text-align: right;
            font-size: 9px;
            color: #4A5578;
            vertical-align: middle;
        }

        .kpi-table {
            width: 100%;
            border-collapse: separate;
            border-spacing: 8px 0;
            margin: 0 -8px 18px -8px;
        }

        .kpi-box {
            background: #F7F8FA;
            border: 1px solid #DCE1EC;
            border-radius: 6px;
            padding: 10px 12px;
            text-align: center;
        }

        .kpi-box-danger {
            background: #FDECEC;
            border-color: #F3C3C3;
        }

        .kpi-label {
            font-size: 8.5px;
            color: #525C73;
            text-transform: uppercase;
            letter-spacing: 0.3px;
        }

        .kpi-val {
            font-size: 14px;
            font-weight: bold;
            color: #2D3652;
            margin-top: 3px;
        }

        .kpi-val-danger {
            color: #B42323;
        }

        .kpi-sub {
            font-size: 8.5px;
            color: #525C73;
            margin-top: 2px;
        }

        h2 {
            font-size: 11.5px;
            color: #2D3652;
            margin: 0 0 8px 0;
            padding-left: 8px;
            border-left: 3.5px solid #F5B195;
        }

        table.data {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 18px;
        }

        table.data th {
            background: #2D3652;
            color: #FFFFFF;
            font-weight: bold;
            text-align: left;
            padding: 8px 8px;
            font-size: 9px;
            border: 1px solid #252C42;
        }

        table.data td {
            padding: 7px 8px;
            border: 1px solid #E2E6EE;
            vertical-align: middle;
            font-size: 9.5px;
        }

        table.data tbody tr:nth-child(even) td {
            background: #FAFBFD;
        }

        table.data tfoot td {
            background: #EEF0F6;
            font-weight: bold;
            color: #2D3652;
            border-top: 2px solid #4A5578;
            padding: 8px 8px;
        }

        .text-center {
            text-align: center !important;
        }

        .text-right {
            text-align: right !important;
        }

        .late-highlight {
            color: #8F5008;
            font-weight: bold;
        }

        .penalty-highlight {
            color: #B42323;
            font-weight: bold;
        }

        .muted {
            color: #6B7280;
        }

        .note-box {
            background: #FAFBFD;
            border: 1px solid #E2E6EE;
            border-radius: 5px;
            padding: 8px 10px;
            font-size: 8.5px;
            color: #525C73;
            margin-bottom: 20px;
        }

        .sig-table {
            width: 100%;
            margin-top: 14px;
            border-collapse: collapse;
        }

        .sig-table td {
            width: 40%;
            text-align: center;
            vertical-align: top;
            font-size: 9.5px;
        }

        .sig-gap {
            width: 20%;
        }

        .sig-space {
            height: 52px;
        }

        .sig-line {
            border-top: 1px solid #4A5578;
            width: 165px;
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
                    <div class="brand-title">GAYUHNET <span>|</span> REKAPITULASI DENDA &amp; KETERLAMBATAN</div>
                    <div class="doc-subtitle">
                        Periode: <strong>{{ $report['start_date']->translatedFormat('d F Y') }}</strong> s.d. <strong>{{ $report['end_date']->translatedFormat('d F Y') }}</strong>
                        @if ($divisionFilter)
                        &nbsp;|&nbsp; Divisi: <strong>{{ $divisionFilter }}</strong>
                        @endif
                        @if ($selectedEmployee)
                        &nbsp;|&nbsp; Karyawan: <strong>{{ $selectedEmployee->name }} ({{ $selectedEmployee->employee_code }})</strong>
                        @endif
                    </div>
                </td>
                <td class="meta">
                    Dokumen Payroll Finance<br>
                    Dicetak: {{ $printedAt->format('d/m/Y H:i') }} WIB<br>
                    Oleh: {{ $printedBy?->name ?? 'Admin Finance' }}
                </td>
            </tr>
        </table>
    </div>

    <table class="kpi-table">
        <tr>
            <td class="kpi-box" style="width: 22%;">
                <div class="kpi-label">Total Karyawan</div>
                <div class="kpi-val">{{ $report['totals']['employees'] }}</div>
                <div class="kpi-sub">Terdata pada filter</div>
            </td>
            <td class="kpi-box" style="width: 26%;">
                <div class="kpi-label">Total Keterlambatan</div>
                <div class="kpi-val">{{ $report['totals']['late'] }} kali</div>
                <div class="kpi-sub">{{ $report['totals']['late_minutes'] }} menit telat</div>
            </td>
            <td class="kpi-box" style="width: 26%;">
                <div class="kpi-label">Total Lembur</div>
                <div class="kpi-val">{{ $report['totals']['formatted_overtime_hours'] ?? '0j 0m' }}</div>
                <div class="kpi-sub">{{ $report['totals']['overtime_count'] ?? 0 }} pengajuan disetujui</div>
            </td>
            <td class="kpi-box kpi-box-danger" style="width: 26%;">
                <div class="kpi-label">Total Denda Aktif</div>
                <div class="kpi-val kpi-val-danger">{{ $report['totals']['formatted_penalty'] }}</div>
                <div class="kpi-sub">Pemotongan payroll</div>
            </td>
        </tr>
    </table>

    <h2>Rincian Keterlambatan, Lembur &amp; Denda per Karyawan</h2>
    <table class="data">
        <thead>
            <tr>
                <th class="text-center" style="width: 5%;">No</th>
                <th style="width: 13%;">Kode</th>
                <th style="width: 23%;">Nama Karyawan</th>
                <th style="width: 14%;">Divisi</th>
                <th class="text-center" style="width: 10%;">Jumlah Telat</th>
                <th class="text-center" style="width: 10%;">Menit Telat</th>
                <th class="text-center" style="width: 12%;">Total Lembur</th>
                <th class="text-right" style="width: 13%;">Total Denda (Rp)</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($report['summary_rows'] as $index => $row)
            <tr>
                <td class="text-center">{{ $index + 1 }}</td>
                <td><strong>{{ $row['employee_code'] }}</strong></td>
                <td>{{ $row['name'] }}</td>
                <td>{{ $row['division'] }}</td>
                <td class="text-center {{ ($row['late'] ?? 0) > 0 ? 'late-highlight' : 'muted' }}">
                    {{ $row['late'] }}x
                </td>
                <td class="text-center {{ ($row['total_late_minutes'] ?? 0) > 0 ? '' : 'muted' }}">
                    {{ $row['total_late_minutes'] }} mnt
                </td>
                <td class="text-center {{ ($row['total_overtime_minutes'] ?? 0) > 0 ? '' : 'muted' }}">
                    <strong>{{ $row['formatted_overtime_hours'] ?? '0j 0m' }}</strong>
                    @if (($row['overtime_count'] ?? 0) > 0)
                    ({{ $row['overtime_count'] }}x)
                    @endif
                </td>
                <td class="text-right {{ ($row['total_penalty_amount'] ?? 0) > 0 ? 'penalty-highlight' : 'muted' }}">
                    {{ $row['formatted_penalty'] }}
                </td>
            </tr>
            @empty
            <tr>
                <td colspan="8" class="text-center muted">Tidak ada data karyawan pada periode dan filter ini.</td>
            </tr>
            @endforelse
        </tbody>
        @if ($report['summary_rows']->isNotEmpty())
        <tfoot>
            <tr>
                <td colspan="4" class="text-right">TOTAL KESELURUHAN</td>
                <td class="text-center">{{ $report['totals']['late'] }}x</td>
                <td class="text-center">{{ $report['totals']['late_minutes'] }} mnt</td>
                <td class="text-center">{{ $report['totals']['formatted_overtime_hours'] ?? '0j 0m' }} ({{ $report['totals']['overtime_count'] ?? 0 }}x)</td>
                <td class="text-right penalty-highlight">{{ $report['totals']['formatted_penalty'] }}</td>
            </tr>
        </tfoot>
        @endif
    </table>

    <div class="note-box">
        <strong>Catatan:</strong> Laporan ini khusus menyajikan ringkasan jumlah keterlambatan, total lembur disetujui, dan total denda aktif untuk kebutuhan proses payroll oleh Admin Finance. Denda yang berstatus dibebaskan (waived) oleh manajemen tidak dihitung dalam total denda di atas.
    </div>

    <table class="sig-table">
        <tr>
            <td>
                Dibuat Oleh,<br><strong>Admin Finance</strong>
                <div class="sig-space"></div>
                <div class="sig-line"></div>
                {{ $printedBy?->name ?? 'Admin Finance' }}
            </td>
            <td class="sig-gap"></td>
            <td>
                Disetujui Oleh,<br><strong>Finance / Payroll Manager</strong>
                <div class="sig-space"></div>
                <div class="sig-line"></div>
                ( _________________________ )
            </td>
        </tr>
    </table>
</body>

</html>
