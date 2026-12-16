@php
$canViewPayroll = $canViewPayroll ?? false;
$canViewLogs = $canViewLogs ?? false;
$isFinancePenaltyOnly = $canViewPayroll && ! $canViewLogs;
$defaultTab = $canViewPayroll && $canViewLogs
    ? (request()->query('tab') === 'detail' ? 'detail' : 'summary')
    : ($canViewPayroll ? 'summary' : 'detail');
$pageTitle = match (true) {
    $canViewPayroll && $canViewLogs => 'Rekap & Export Laporan',
    $canViewPayroll => 'Rekapitulasi Denda Payroll',
    default => 'Rekap & Log Kehadiran',
};
$sectionHeading = match (true) {
    $canViewPayroll && $canViewLogs => 'Rekapitulasi Kehadiran & Payroll',
    $canViewPayroll => 'Rekapitulasi Denda & Keterlambatan Payroll',
    default => 'Rekapitulasi Log Kehadiran Harian',
};
@endphp

<x-layouts.app :title="$pageTitle">
    <div
        x-data="{
            tab: @js($defaultTab),
            detailOpen: false,
            detailRow: null,
            createOpen: false,
            editOpen: false,
            deleteOpen: false,
            clearAllOpen: false,
            clearKeywordExpected: @js($clearConfirmationKeyword ?? 'KONFIRMASI HAPUS'),
            editForm: {
                id: null,
                updateUrl: '',
                employeeName: '',
                employeeCode: '',
                workDateLabel: '',
                shiftId: '',
                officeId: '',
                clockInTime: '',
                clockOutTime: '',
                status: 'present',
                lateMinutes: 0,
                notes: '',
            },
            deleteTarget: {
                id: null,
                deleteUrl: '',
                employeeName: '',
                workDateLabel: '',
                shiftName: '',
                clockInLabel: '-',
                clockOutLabel: '-',
            },
            clearForm: {
                scope: 'filtered',
                confirmIrreversible: false,
                confirmKeyword: '',
            },
            openDetail(payload) {
                this.detailRow = payload;
                this.detailOpen = true;
            },
            openEdit(payload) {
                this.editForm = Object.assign({}, this.editForm, payload);
                this.editOpen = true;
            },
            openDelete(payload) {
                this.deleteTarget = Object.assign({}, this.deleteTarget, payload);
                this.deleteOpen = true;
            },
            openClearAll() {
                this.clearForm = { scope: 'filtered', confirmIrreversible: false, confirmKeyword: '' };
                this.clearAllOpen = true;
            },
            get canSubmitClearAll() {
                return Boolean(this.clearForm.confirmIrreversible)
                    && String(this.clearForm.confirmKeyword || '').trim().toUpperCase() === this.clearKeywordExpected;
            },
        }"
        @keydown.escape.window="detailOpen = false; createOpen = false; editOpen = false; deleteOpen = false; clearAllOpen = false"
        class="space-y-6">
        <div class="rounded-2xl bg-surface p-5 border border-border space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <div class="flex flex-wrap items-center gap-2">
                        <h2 class="text-base font-bold text-primary-dark">{{ $sectionHeading }}</h2>
                        @if ($canViewPayroll && ! $canViewLogs)
                        <span class="inline-flex items-center rounded-full bg-primary-soft px-2.5 py-0.5 text-[11px] font-bold text-primary-dark">
                            Akses Payroll Saja
                        </span>
                        @endif
                    </div>
                    <p class="text-xs text-ink-muted mt-0.5">
                        Periode {{ $report['start_date']->translatedFormat('d M Y') }} s.d. {{ $report['end_date']->translatedFormat('d M Y') }}
                    </p>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    @if ($canManageReports ?? false)
                    <button
                        type="button"
                        @click="createOpen = true"
                        class="inline-flex items-center gap-1.5 min-h-[44px] rounded-xl bg-accent hover:bg-accent-hover px-4 py-2.5 text-xs font-bold text-primary-dark transition cursor-pointer">
                        <span>+ Tambah Data Rekap</span>
                    </button>
                    <button
                        type="button"
                        @click="openClearAll()"
                        class="inline-flex items-center gap-1.5 min-h-[44px] rounded-xl bg-danger-soft hover:bg-danger text-danger hover:text-white border border-danger/30 px-4 py-2.5 text-xs font-bold transition cursor-pointer">
                        <span>Clear All Data</span>
                    </button>
                    @endif
                    @php
                    $exportQuery = array_filter([
                        'start_date' => $filters['start_date'] ?? null,
                        'end_date' => $filters['end_date'] ?? null,
                        'division' => ($filters['division'] ?? '') !== '' ? $filters['division'] : null,
                        'user_id' => ($filters['user_id'] ?? '') !== '' ? $filters['user_id'] : null,
                        'condition' => (! $isFinancePenaltyOnly && ($filters['condition'] ?? 'all') !== 'all') ? $filters['condition'] : null,
                    ], static fn (mixed $v): bool => $v !== null && $v !== '');
                    @endphp
                    <a
                        href="{{ route('admin.reports.export.excel', $exportQuery) }}"
                        download
                        class="inline-flex items-center gap-2 min-h-[44px] rounded-xl bg-success hover:opacity-90 px-4 py-2.5 text-xs font-bold text-white transition">
                        <x-nav-icon name="file-text" class="h-4 w-4" aria-hidden="true" />
                        <span>{{ $canViewPayroll && ! $canViewLogs ? 'Export Excel Payroll (.xlsx)' : 'Export Excel (.xlsx)' }}</span>
                    </a>
                    <a
                        href="{{ route('admin.reports.export.pdf', $exportQuery) }}"
                        target="_blank"
                        rel="noopener"
                        class="inline-flex items-center gap-2 min-h-[44px] rounded-xl bg-primary hover:bg-primary-hover px-4 py-2.5 text-xs font-bold text-white transition">
                        <x-nav-icon name="file-text" class="h-4 w-4" aria-hidden="true" />
                        <span>{{ $canViewPayroll && ! $canViewLogs ? 'Export PDF Payroll' : 'Export PDF Siap Cetak' }}</span>
                    </a>
                </div>
            </div>

            <form method="GET" action="{{ route('admin.reports.index') }}" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-3 pt-2 border-t border-border">
                <div class="{{ $isFinancePenaltyOnly ? 'lg:col-span-2' : 'lg:col-span-2' }}">
                    <label for="rep-start" class="block text-xs font-bold text-ink-muted mb-1">Dari Tanggal</label>
                    <input id="rep-start" type="date" name="start_date" value="{{ $filters['start_date'] }}" class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2 text-xs font-semibold">
                </div>
                <div class="{{ $isFinancePenaltyOnly ? 'lg:col-span-2' : 'lg:col-span-2' }}">
                    <label for="rep-end" class="block text-xs font-bold text-ink-muted mb-1">Sampai Tanggal</label>
                    <input id="rep-end" type="date" name="end_date" value="{{ $filters['end_date'] }}" class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2 text-xs font-semibold">
                </div>
                <div class="{{ $isFinancePenaltyOnly ? 'lg:col-span-3' : 'lg:col-span-2' }}">
                    <label for="rep-div" class="block text-xs font-bold text-ink-muted mb-1">Divisi</label>
                    <select id="rep-div" name="division" class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2 text-xs font-semibold">
                        <option value="">Semua Divisi</option>
                        @foreach ($divisions as $div)
                        <option value="{{ $div }}" @selected($filters['division']===$div)>{{ $div }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="{{ $isFinancePenaltyOnly ? 'lg:col-span-3' : 'lg:col-span-2' }}">
                    <label for="rep-emp" class="block text-xs font-bold text-ink-muted mb-1">Karyawan</label>
                    <select id="rep-emp" name="user_id" class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2 text-xs font-semibold">
                        <option value="">Semua Karyawan</option>
                        @foreach ($employees as $emp)
                        <option value="{{ $emp->id }}" @selected($filters['user_id']===(string) $emp->id)>
                            {{ $emp->employee_code }} - {{ $emp->name }}
                        </option>
                        @endforeach
                    </select>
                </div>
                @if (! $isFinancePenaltyOnly)
                <div class="lg:col-span-2">
                    <label for="rep-cond" class="block text-xs font-bold text-ink-muted mb-1">Kondisi Pulang</label>
                    <select id="rep-cond" name="condition" class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2 text-xs font-semibold">
                        <option value="all" @selected($filters['condition']==='all' )>Semua Kondisi</option>
                        <option value="missing_clock_out" @selected($filters['condition']==='missing_clock_out' )>Tidak Absen Pulang</option>
                    </select>
                </div>
                @endif
                <div class="sm:col-span-2 lg:col-span-2 flex items-end">
                    <button type="submit" class="w-full min-h-[44px] rounded-xl bg-accent hover:bg-accent-hover px-4 py-2 text-xs font-bold text-primary-dark transition cursor-pointer">
                        Tampilkan
                    </button>
                </div>
            </form>
        </div>

        @if ($isFinancePenaltyOnly)
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4">
            <div class="rounded-2xl bg-surface p-4 border border-border">
                <p class="text-xs font-semibold text-ink-muted">Karyawan</p>
                <p class="mt-1 text-xl font-bold text-primary-dark tabular-nums">{{ $report['totals']['employees'] }}</p>
            </div>
            <div class="rounded-2xl bg-surface p-4 border border-border">
                <p class="text-xs font-semibold text-ink-muted">Total Keterlambatan</p>
                <p class="mt-1 text-xl font-bold text-warning tabular-nums">{{ $report['totals']['late'] }}x <span class="text-xs font-medium text-ink-muted">({{ $report['totals']['late_minutes'] }} mnt)</span></p>
            </div>
            <div class="rounded-2xl bg-surface p-4 border border-border">
                <p class="text-xs font-semibold text-ink-muted">Total Lembur</p>
                <p class="mt-1 text-xl font-bold text-primary-dark tabular-nums">{{ $report['totals']['formatted_overtime_hours'] ?? '0j 0m' }} <span class="text-xs font-medium text-ink-muted">({{ $report['totals']['overtime_count'] ?? 0 }}x)</span></p>
            </div>
            <div class="rounded-2xl bg-surface p-4 border border-border">
                <p class="text-xs font-semibold text-ink-muted">Total Denda (Rp)</p>
                <p class="mt-1 text-xl font-bold text-danger tabular-nums">{{ $report['totals']['formatted_penalty'] }}</p>
            </div>
        </div>
        @else
        <div class="grid grid-cols-2 sm:grid-cols-3 gap-3 sm:gap-4">
            <div class="rounded-2xl bg-surface p-4 border border-border">
                <p class="text-xs font-semibold text-ink-muted">Karyawan</p>
                <p class="mt-1 text-xl font-bold text-primary-dark tabular-nums">{{ $report['totals']['employees'] }}</p>
            </div>
            <div class="rounded-2xl bg-surface p-4 border border-border">
                <p class="text-xs font-semibold text-ink-muted">Total Hadir</p>
                <p class="mt-1 text-xl font-bold text-success tabular-nums">{{ $report['totals']['attended'] }}</p>
            </div>
            <div class="rounded-2xl bg-surface p-4 border border-border">
                <p class="text-xs font-semibold text-ink-muted">Total Telat</p>
                <p class="mt-1 text-xl font-bold text-warning tabular-nums">{{ $report['totals']['late'] }}x <span class="text-xs font-medium text-ink-muted">({{ $report['totals']['late_minutes'] }}m)</span></p>
            </div>
            <div class="rounded-2xl bg-surface p-4 border border-border">
                <p class="text-xs font-semibold text-ink-muted">Hari Izin/Cuti</p>
                <p class="mt-1 text-xl font-bold text-accent-strong tabular-nums">{{ $report['totals']['leave_days'] }}</p>
            </div>
            <div class="rounded-2xl bg-surface p-4 border border-border">
                <p class="text-xs font-semibold text-ink-muted">Total Jam Kerja</p>
                <p class="mt-1 text-xl font-bold text-primary-dark tabular-nums">{{ $report['totals']['formatted_work_hours'] }}</p>
            </div>
            <div class="rounded-2xl bg-surface p-4 border border-border">
                <p class="text-xs font-semibold text-ink-muted">Total Lembur</p>
                <p class="mt-1 text-xl font-bold text-primary-dark tabular-nums">{{ $report['totals']['formatted_overtime_hours'] ?? '0j 0m' }} <span class="text-xs font-medium text-ink-muted">({{ $report['totals']['overtime_count'] ?? 0 }}x)</span></p>
            </div>
            <div class="rounded-2xl bg-surface p-4 border border-border">
                <p class="text-xs font-semibold text-ink-muted">Tdk Absen Pulang</p>
                <p class="mt-1 text-xl font-bold text-danger tabular-nums">{{ $report['totals']['missing_clock_out'] }}</p>
            </div>
            <div class="rounded-2xl bg-surface p-4 border border-border">
                <p class="text-xs font-semibold text-ink-muted">Total Denda (Rp)</p>
                <p class="mt-1 text-lg font-bold text-danger tabular-nums">{{ $report['totals']['formatted_penalty'] }}</p>
                @if (($report['totals']['leave_deduction_days'] ?? 0) > 0)
                <p class="text-[11px] font-bold text-accent-strong mt-0.5">Potong Cuti: {{ $report['totals']['leave_deduction_days'] }} hari</p>
                @endif
            </div>
            <div class="rounded-2xl bg-surface p-4 border border-border">
                <p class="text-xs font-semibold text-ink-muted">Anomali</p>
                <p class="mt-1 text-xl font-bold text-warning tabular-nums">{{ $report['totals']['flagged'] }}</p>
            </div>
        </div>
        @endif

        <div class="rounded-2xl bg-surface border border-border overflow-hidden">
            <div class="px-5 py-4 border-b border-border flex items-center justify-between gap-3">
                <div class="inline-flex rounded-xl bg-surface-muted p-1 text-xs font-bold gap-1">
                    @if ($canViewPayroll)
                    <button
                        type="button"
                        @click="tab = 'summary'"
                        :class="tab === 'summary' ? 'bg-surface text-primary-dark shadow-xs' : 'text-ink-muted'"
                        class="min-h-[44px] rounded-lg px-3.5 py-2 transition cursor-pointer">
                        Rekap Payroll ({{ $report['summary_rows']->count() }})
                    </button>
                    @endif
                    @if ($canViewLogs)
                    <button
                        type="button"
                        @click="tab = 'detail'"
                        :class="tab === 'detail' ? 'bg-surface text-primary-dark shadow-xs' : 'text-ink-muted'"
                        class="min-h-[44px] rounded-lg px-3.5 py-2 transition cursor-pointer">
                        Log Harian ({{ $detailRows->total() }})
                    </button>
                    @endif
                    @if (! $canViewPayroll && $canViewLogs)
                    <button
                        type="button"
                        @click="tab = 'overtime'"
                        :class="tab === 'overtime' ? 'bg-surface text-primary-dark shadow-xs' : 'text-ink-muted'"
                        class="min-h-[44px] rounded-lg px-3.5 py-2 transition cursor-pointer">
                        Rekap Lembur ({{ ($report['overtime_summary_rows'] ?? collect())->count() }})
                    </button>
                    @endif
                </div>
            </div>

            @if ($canViewPayroll)
            <div x-show="tab === 'summary'" class="overflow-x-auto">
                @if ($isFinancePenaltyOnly)
                <table class="w-full text-left text-xs">
                    <thead class="bg-surface-muted text-xs font-semibold text-ink-muted">
                        <tr>
                            <th class="px-4 py-3.5 font-bold">Karyawan</th>
                            <th class="px-4 py-3.5 font-bold">Divisi</th>
                            <th class="px-4 py-3.5 font-bold text-center">Jumlah Telat</th>
                            <th class="px-4 py-3.5 font-bold text-center">Total Menit Telat</th>
                            <th class="px-4 py-3.5 font-bold text-center">Total Lembur</th>
                            <th class="px-4 py-3.5 font-bold text-right">Total Denda (Rp)</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border tabular-nums">
                        @forelse ($report['summary_rows'] as $row)
                        <tr class="hover:bg-surface-subtle transition">
                            <td class="px-4 py-3.5">
                                <p class="font-bold text-primary-dark">{{ $row['name'] }}</p>
                                <p class="text-xs text-ink-muted">{{ $row['employee_code'] }}</p>
                            </td>
                            <td class="px-4 py-3.5 font-medium text-ink-muted">{{ $row['division'] }}</td>
                            <td class="px-4 py-3.5 text-center font-bold {{ $row['late'] > 0 ? 'text-warning' : 'text-ink-muted' }}">{{ $row['late'] }}x</td>
                            <td class="px-4 py-3.5 text-center text-ink-muted">{{ $row['total_late_minutes'] }} mnt</td>
                            <td class="px-4 py-3.5 text-center font-bold whitespace-nowrap {{ ($row['total_overtime_minutes'] ?? 0) > 0 ? 'text-primary-dark' : 'text-ink-muted' }}">
                                {{ $row['formatted_overtime_hours'] ?? '0j 0m' }}
                                @if (($row['overtime_count'] ?? 0) > 0)
                                <span class="text-[11px] font-medium text-ink-muted">({{ $row['overtime_count'] }}x)</span>
                                @endif
                            </td>
                            <td class="px-4 py-3.5 text-right font-bold whitespace-nowrap {{ $row['total_penalty_amount'] > 0 ? 'text-danger' : 'text-ink-muted' }}">
                                {{ $row['formatted_penalty'] }}
                            </td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="6" class="px-4 py-8 text-center text-sm text-ink-muted">
                                Tidak ada data karyawan pada filter ini. Perluas rentang tanggal atau ubah filter divisi.
                            </td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
                @else
                <table class="w-full text-left text-xs">
                    <thead class="bg-surface-muted text-xs font-semibold text-ink-muted">
                        <tr>
                            <th class="px-4 py-3.5 font-bold">Karyawan</th>
                            <th class="px-3 py-3.5 font-bold text-center">Hadir</th>
                            <th class="px-3 py-3.5 font-bold text-center">Tepat</th>
                            <th class="px-3 py-3.5 font-bold text-center">Telat</th>
                            <th class="px-3 py-3.5 font-bold text-center">Mnt Telat</th>
                            <th class="px-3 py-3.5 font-bold text-center">Dinas Luar</th>
                            <th class="px-3 py-3.5 font-bold text-center">Sakit</th>
                            <th class="px-3 py-3.5 font-bold text-center">Izin</th>
                            <th class="px-3 py-3.5 font-bold text-center">Cuti</th>
                            <th class="px-3 py-3.5 font-bold text-center">Jam Kerja</th>
                            <th class="px-3 py-3.5 font-bold text-center">Lembur</th>
                            <th class="px-3 py-3.5 font-bold text-center">Tdk Pulang</th>
                            <th class="px-3 py-3.5 font-bold text-right">Total Denda (Rp)</th>
                            <th class="px-3 py-3.5 font-bold text-center">Potong Cuti</th>
                            <th class="px-3 py-3.5 font-bold text-center">Anomali</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border tabular-nums">
                        @forelse ($report['summary_rows'] as $row)
                        <tr class="hover:bg-surface-subtle transition">
                            <td class="px-4 py-3.5">
                                <p class="font-bold text-primary-dark">{{ $row['name'] }}</p>
                                <p class="text-xs text-ink-muted">{{ $row['employee_code'] }} &middot; {{ $row['division'] }}</p>
                            </td>
                            <td class="px-3 py-3.5 text-center font-bold text-primary-dark">{{ $row['total_attended'] }}</td>
                            <td class="px-3 py-3.5 text-center text-success font-bold">{{ $row['present'] }}</td>
                            <td class="px-3 py-3.5 text-center text-warning font-bold">{{ $row['late'] }}</td>
                            <td class="px-3 py-3.5 text-center">{{ $row['total_late_minutes'] }}</td>
                            <td class="px-3 py-3.5 text-center text-primary-dark font-bold">{{ $row['field_duty'] }}</td>
                            <td class="px-3 py-3.5 text-center">{{ $row['sakit'] }}</td>
                            <td class="px-3 py-3.5 text-center">{{ $row['izin'] }}</td>
                            <td class="px-3 py-3.5 text-center">{{ $row['cuti'] }}</td>
                            <td class="px-3 py-3.5 text-center font-bold text-primary-dark">{{ $row['formatted_work_hours'] }}</td>
                            <td class="px-3 py-3.5 text-center whitespace-nowrap">
                                <span class="font-bold {{ ($row['total_overtime_minutes'] ?? 0) > 0 ? 'text-primary-dark' : 'text-ink-muted' }}">{{ $row['formatted_overtime_hours'] ?? '0j 0m' }}</span>
                                @if (($row['overtime_count'] ?? 0) > 0)
                                <span class="block text-[11px] text-ink-muted">{{ $row['overtime_count'] }}x disetujui</span>
                                @endif
                            </td>
                            <td class="px-3 py-3.5 text-center">
                                @if ($row['missing_clock_out'] > 0)
                                <span class="rounded-full bg-danger-soft border border-danger/30 px-2 py-0.5 text-[11px] font-bold text-danger">{{ $row['missing_clock_out'] }}</span>
                                @else
                                <span class="text-ink-muted">0</span>
                                @endif
                            </td>
                            <td class="px-3 py-3.5 text-right font-bold whitespace-nowrap {{ $row['total_penalty_amount'] > 0 ? 'text-danger' : 'text-ink-muted' }}">
                                {{ $row['formatted_penalty'] }}
                            </td>
                            <td class="px-3 py-3.5 text-center whitespace-nowrap">
                                @if (($row['leave_deduction_days'] ?? 0) > 0)
                                <span class="rounded-full bg-accent-soft px-2 py-0.5 text-[11px] font-bold text-accent-strong">{{ $row['leave_deduction_days'] }} hr</span>
                                @else
                                <span class="text-ink-muted">0</span>
                                @endif
                            </td>
                            <td class="px-3 py-3.5 text-center">
                                @if ($row['flagged'] > 0)
                                <span class="rounded-full bg-warning-soft px-2 py-0.5 text-[11px] font-bold text-warning">{{ $row['flagged'] }}</span>
                                @else
                                <span class="text-ink-muted">0</span>
                                @endif
                            </td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="15" class="px-4 py-8 text-center text-sm text-ink-muted">
                                Tidak ada data karyawan pada filter ini. Perluas rentang tanggal atau ubah filter kondisi.
                            </td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
                @endif
            </div>
            @endif

            @if ($canViewLogs)
            <div x-show="tab === 'detail'" @if ($canViewPayroll) x-cloak @endif>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead class="bg-surface-muted text-xs font-semibold text-ink-muted">
                            <tr>
                                <th class="px-4 py-3.5 font-bold">Tanggal</th>
                                <th class="px-4 py-3.5 font-bold">Karyawan</th>
                                <th class="px-3 py-3.5 font-bold">Shift</th>
                                <th class="px-3 py-3.5 font-bold">Masuk</th>
                                <th class="px-3 py-3.5 font-bold">Tengah Malam 1</th>
                                <th class="px-3 py-3.5 font-bold">Tengah Malam 2</th>
                                <th class="px-3 py-3.5 font-bold">Pulang</th>
                                <th class="px-3 py-3.5 font-bold">Durasi</th>
                                <th class="px-3 py-3.5 font-bold">Lembur</th>
                                <th class="px-3 py-3.5 font-bold">Telat</th>
                                <th class="px-3 py-3.5 font-bold">Status</th>
                                <th class="px-3 py-3.5 font-bold text-right">Denda (Rp)</th>
                                <th class="px-4 py-3.5 font-bold">Catatan</th>
                                <th class="px-4 py-3.5 font-bold text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-border tabular-nums">
                            @forelse ($detailRows as $att)
                            @php
                            $rowPenalty = (float) $att->penalties->sum('amount');
                            $rowLeaveDeduct = (int) $att->penalties->sum('leave_deduction_days');
                            $rowRequiresMidnight = $att->requiresMidnightCheckpoints();
                            $rowMidnightTargets = $att->midnightCheckpointTargets();
                            $rowClockOutAt = $att->resolvedClockOutAt();
                            $rowClockOutOffice = $att->resolvedClockOutOffice();
                            $rowDistanceOut = $att->resolvedDistanceOutMeters();
                            $rowIsMissingClockOut = $att->isEffectivelyMissingClockOut();
                            $rowIsCrossDayCheckout = $rowClockOutAt !== null && $rowClockOutAt->toDateString() !== $att->work_date->toDateString();
                            $rowOvertimeKey = $att->user_id.'|'.$att->work_date->toDateString();
                            $rowOvertimeMinutes = max($att->approvedOvertimeMinutes(), (int) (($overtimeByUserDate ?? [])[$rowOvertimeKey] ?? 0));
                            $rowOvertimeLabel = $rowOvertimeMinutes > 0
                                ? sprintf('%dj %dm', intdiv($rowOvertimeMinutes, 60), $rowOvertimeMinutes % 60)
                                : null;
                            $detailPayload = [
                                'employeeName' => $att->user?->name ?? '-',
                                'employeeCode' => $att->user?->employee_code ?? '-',
                                'division' => $att->user?->division ?? '-',
                                'dateLabel' => $att->work_date->translatedFormat('l, d F Y'),
                                'shiftName' => $att->shift?->name ?? '-',
                                'shiftRange' => $att->shift?->formattedTimeRange() ?? '-',
                                'isNightShift' => (bool) ($att->shift?->isNightShift() ?? false),
                                'clockIn' => $att->clock_in_at?->format('H:i:s') ?? '--:--',
                                'clockOut' => $rowClockOutAt
                                    ? $rowClockOutAt->format('H:i:s').($rowIsCrossDayCheckout ? ' (+1h)' : '')
                                    : ($rowIsMissingClockOut ? 'Tidak Absen Pulang' : ($att->clock_in_at ? 'Sedang Berlangsung' : 'Belum Pulang')),
                                'hasCheckedOut' => $rowClockOutAt !== null,
                                'workDuration' => $att->formattedWorkDuration() ?? '-',
                                'overtimeLabel' => $rowOvertimeLabel,
                                'statusLabel' => $att->status->label(),
                                'lateMinutes' => (int) ($att->late_minutes ?? 0),
                                'officeIn' => $att->office?->name ?? '-',
                                'distanceIn' => $att->distance_in_meters,
                                'accuracyIn' => $att->accuracy_in,
                                'latIn' => $att->lat_in,
                                'lngIn' => $att->lng_in,
                                'officeOut' => $rowClockOutOffice?->name,
                                'distanceOut' => $rowDistanceOut,
                                'isMissingClockOut' => $rowIsMissingClockOut,
                                'isFlagged' => (bool) $att->is_flagged,
                                'flagReason' => $att->flag_reason,
                                'notes' => $att->notes,
                                'penaltyFormatted' => 'Rp '.number_format($rowPenalty, 0, ',', '.'),
                                'leaveDeductDays' => $rowLeaveDeduct,
                                'photoInUrl' => $att->photoInUrl(),
                                'photoOutUrl' => $att->photoOutUrl(),
                                'requiresMidnight' => $rowRequiresMidnight,
                                'midnightCompletion' => $att->midnightCompletionLabel(),
                                'midnight1Target' => $rowMidnightTargets[1] ?? null,
                                'midnight1At' => $att->midnight_check_1_at?->format('H:i:s'),
                                'midnight1Office' => ($att->midnightCheck1Office ?? $att->office)?->name,
                                'midnight1PhotoUrl' => $att->photoMidnightCheck1Url(),
                                'midnight2Target' => $rowMidnightTargets[2] ?? null,
                                'midnight2At' => $att->midnight_check_2_at?->format('H:i:s'),
                                'midnight2Office' => ($att->midnightCheck2Office ?? $att->office)?->name,
                                'midnight2PhotoUrl' => $att->photoMidnightCheck2Url(),
                            ];
                            @endphp
                            <tr
                                @click="openDetail(@js($detailPayload))"
                                @class(['hover:bg-surface-subtle transition cursor-pointer', 'bg-danger-soft/35'=> $rowIsMissingClockOut])>
                                <td class="px-4 py-3 font-bold text-primary-dark">{{ $att->work_date->format('d M Y') }}</td>
                                <td class="px-4 py-3">
                                    <p class="font-bold text-primary-dark">{{ $att->user?->name }}</p>
                                    <p class="text-xs text-ink-muted">{{ $att->user?->employee_code }} &middot; {{ $att->user?->division }}</p>
                                </td>
                                <td class="px-3 py-3">{{ $att->shift?->name ?? '-' }}</td>
                                <td class="px-3 py-3 font-bold">{{ $att->clock_in_at?->format('H:i') ?? '-' }}</td>
                                <td class="px-3 py-3">
                                    @if ($att->midnight_check_1_at)
                                    <p class="font-bold text-primary-dark">{{ $att->midnight_check_1_at->format('H:i') }}</p>
                                    <p class="text-[11px] text-ink-muted">Bebas Telat (Rp 0)</p>
                                    @elseif ($rowRequiresMidnight)
                                    <span class="text-ink-muted">Belum ({{ $rowMidnightTargets[1] ?? '-' }})</span>
                                    @else
                                    <span class="text-ink-muted">-</span>
                                    @endif
                                </td>
                                <td class="px-3 py-3">
                                    @if ($att->midnight_check_2_at)
                                    <p class="font-bold text-primary-dark">{{ $att->midnight_check_2_at->format('H:i') }}</p>
                                    <p class="text-[11px] text-ink-muted">Bebas Telat (Rp 0)</p>
                                    @elseif ($rowRequiresMidnight)
                                    <span class="text-ink-muted">Belum ({{ $rowMidnightTargets[2] ?? '-' }})</span>
                                    @else
                                    <span class="text-ink-muted">-</span>
                                    @endif
                                </td>
                                <td class="px-3 py-3">
                                    @if ($rowClockOutAt)
                                    <p class="font-bold text-primary-dark">{{ $rowClockOutAt->format('H:i') }}@if ($rowIsCrossDayCheckout) <span class="text-[11px] font-semibold text-ink-muted">(+1h)</span>@endif</p>
                                    @if ($rowClockOutOffice && $rowClockOutOffice->id !== $att->office_id)
                                    <p class="text-[11px] font-semibold text-accent-strong">{{ $rowClockOutOffice->name }}</p>
                                    @else
                                    <p class="text-[11px] text-ink-muted">{{ $rowIsCrossDayCheckout ? 'Lintas hari' : 'Sesuai shift' }}</p>
                                    @endif
                                    @elseif ($rowIsMissingClockOut)
                                    <span class="font-bold text-danger">Tidak Absen Pulang</span>
                                    @elseif ($att->clock_in_at)
                                    <span class="font-semibold text-primary">Sedang Berlangsung</span>
                                    @else
                                    <span class="text-ink-muted">-</span>
                                    @endif
                                </td>
                                <td class="px-3 py-3">{{ $att->formattedWorkDuration() ?? '-' }}</td>
                                <td class="px-3 py-3 whitespace-nowrap">
                                    @if ($rowOvertimeLabel)
                                    <span class="font-bold text-primary-dark">{{ $rowOvertimeLabel }}</span>
                                    @else
                                    <span class="text-ink-muted">-</span>
                                    @endif
                                </td>
                                <td class="px-3 py-3">{{ $att->late_minutes }} mnt</td>
                                <td class="px-3 py-3">
                                    <div class="flex flex-wrap items-center gap-1">
                                        <x-status-badge :status="$att->status" />
                                        @if ($rowIsMissingClockOut)
                                        <span class="inline-flex items-center rounded-full bg-danger-soft border border-danger/35 px-2 py-0.5 text-[11px] font-bold text-danger">
                                            Tidak Absen Pulang
                                        </span>
                                        @endif
                                        @if ($rowRequiresMidnight)
                                        <span class="inline-flex items-center rounded-full px-2 py-0.5 text-[11px] font-bold {{ $att->completedNightStepsCount() === 4 ? 'bg-success-soft text-success' : 'bg-primary-soft text-primary-dark' }}">
                                            {{ $att->midnightCompletionLabel() }}
                                        </span>
                                        @endif
                                    </div>
                                </td>
                                <td class="px-3 py-3 text-right font-bold whitespace-nowrap {{ $rowPenalty > 0 ? 'text-danger' : 'text-ink-muted' }}">
                                    Rp {{ number_format($rowPenalty, 0, ',', '.') }}
                                    @if ($rowLeaveDeduct > 0)
                                    <span class="block text-[11px] font-bold text-accent-strong">Potong {{ $rowLeaveDeduct }} hr cuti</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-xs {{ $att->is_flagged ? 'text-warning font-bold' : ($rowIsMissingClockOut ? 'text-danger font-bold' : 'text-ink-muted') }}">
                                    @php
                                    $notes = [];
                                    if ($rowIsMissingClockOut) {
                                    $notes[] = 'Tidak Absen Pulang';
                                    }
                                    if ($att->is_flagged) {
                                    $notes[] = $att->flag_reason;
                                    }
                                    if ($att->notes) {
                                    $notes[] = $att->notes;
                                    }
                                    @endphp
                                    {{ $notes !== [] ? implode('; ', $notes) : ($att->distance_in_meters !== null ? $att->distance_in_meters.'m' : '-') }}
                                </td>
                                <td class="px-4 py-3 text-right whitespace-nowrap" @click.stop>
                                    <div class="inline-flex items-center gap-1.5">
                                        <button
                                            type="button"
                                            @click="openDetail(@js($detailPayload))"
                                            class="min-h-[36px] rounded-lg bg-accent-soft hover:bg-accent text-primary-dark px-3 py-1.5 text-[11px] font-bold transition cursor-pointer">
                                            Detail
                                        </button>
                                        @if ($canManageReports ?? false)
                                        @php
                                        $editPayload = [
                                            'id' => $att->id,
                                            'updateUrl' => route('admin.reports.records.update', $att),
                                            'employeeName' => $att->user?->name ?? '-',
                                            'employeeCode' => $att->user?->employee_code ?? '-',
                                            'workDateLabel' => $att->work_date->translatedFormat('d M Y'),
                                            'shiftId' => (string) ($att->shift_id ?? ''),
                                            'officeId' => (string) ($att->office_id ?? ''),
                                            'clockInTime' => $att->clock_in_at?->format('H:i') ?? '',
                                            'clockOutTime' => $rowClockOutAt?->format('H:i') ?? '',
                                            'status' => $att->status->value,
                                            'lateMinutes' => (int) ($att->late_minutes ?? 0),
                                            'notes' => (string) ($att->notes ?? ''),
                                        ];
                                        $deletePayload = [
                                            'id' => $att->id,
                                            'deleteUrl' => route('admin.reports.records.destroy', $att),
                                            'employeeName' => ($att->user?->name ?? '-').' ('.($att->user?->employee_code ?? '-').')',
                                            'workDateLabel' => $att->work_date->translatedFormat('d M Y'),
                                            'shiftName' => $att->shift?->name ?? '-',
                                            'clockInLabel' => $att->clock_in_at?->format('H:i') ?? '-',
                                            'clockOutLabel' => $rowClockOutAt?->format('H:i') ?? '-',
                                        ];
                                        @endphp
                                        <button
                                            type="button"
                                            @click="openEdit(@js($editPayload))"
                                            class="min-h-[36px] rounded-lg bg-primary-soft hover:bg-primary text-primary-dark hover:text-white px-3 py-1.5 text-[11px] font-bold transition cursor-pointer">
                                            Edit
                                        </button>
                                        <button
                                            type="button"
                                            @click="openDelete(@js($deletePayload))"
                                            class="min-h-[36px] rounded-lg bg-danger-soft hover:bg-danger text-danger hover:text-white px-3 py-1.5 text-[11px] font-bold transition cursor-pointer">
                                            Hapus
                                        </button>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                            @empty
                            <tr>
                                <td colspan="14" class="px-4 py-8 text-center text-sm text-ink-muted">
                                    Belum ada catatan log kehadiran pada rentang tanggal ini.
                                </td>
                            </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                @if ($detailRows->hasPages())
                <div class="p-4 border-t border-border">
                    {{ $detailRows->links() }}
                </div>
                @endif
            </div>
            @endif

            @if (! $canViewPayroll && $canViewLogs)
            <div x-show="tab === 'overtime'" x-cloak class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="bg-surface-muted text-xs font-semibold text-ink-muted">
                        <tr>
                            <th class="px-4 py-3.5 font-bold">Karyawan</th>
                            <th class="px-4 py-3.5 font-bold">Divisi</th>
                            <th class="px-4 py-3.5 font-bold text-center">Jumlah Lembur</th>
                            <th class="px-4 py-3.5 font-bold text-center">Total Menit Lembur</th>
                            <th class="px-4 py-3.5 font-bold text-right">Total Jam Lembur</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border tabular-nums">
                        @forelse ($report['overtime_summary_rows'] ?? collect() as $otRow)
                        <tr class="hover:bg-surface-subtle transition">
                            <td class="px-4 py-3.5">
                                <p class="font-bold text-primary-dark">{{ $otRow['name'] }}</p>
                                <p class="text-xs text-ink-muted">{{ $otRow['employee_code'] }}</p>
                            </td>
                            <td class="px-4 py-3.5 font-medium text-ink-muted">{{ $otRow['division'] }}</td>
                            <td class="px-4 py-3.5 text-center font-bold {{ ($otRow['overtime_count'] ?? 0) > 0 ? 'text-primary-dark' : 'text-ink-muted' }}">{{ $otRow['overtime_count'] ?? 0 }}x</td>
                            <td class="px-4 py-3.5 text-center text-ink-muted">{{ $otRow['total_overtime_minutes'] ?? 0 }} mnt</td>
                            <td class="px-4 py-3.5 text-right font-bold whitespace-nowrap {{ ($otRow['total_overtime_minutes'] ?? 0) > 0 ? 'text-primary-dark' : 'text-ink-muted' }}">
                                {{ $otRow['formatted_overtime_hours'] ?? '0j 0m' }}
                            </td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="5" class="px-4 py-8 text-center text-sm text-ink-muted">
                                Tidak ada data karyawan pada filter ini. Perluas rentang tanggal atau ubah filter divisi.
                            </td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @endif
        </div>

        @if ($canViewLogs)
        @include('admin.reports.partials.crud-modals')
        @endif
    </div>
</x-layouts.app>