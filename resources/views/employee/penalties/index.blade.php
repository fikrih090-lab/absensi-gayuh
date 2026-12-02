<x-layouts.app title="Riwayat Denda">
    <div class="space-y-6">
        <div class="rounded-2xl bg-surface p-5 shadow-card border border-border flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div>
                <h2 class="text-base font-bold text-primary-dark">Rincian Denda Kehadiran</h2>
                <p class="text-xs text-ink-muted mt-0.5">Periode {{ $selectedMonth->translatedFormat('F Y') }} (termasuk keterlambatan dan tidak absen pulang)</p>
            </div>

            <form method="GET" action="{{ route('employee.penalties.index') }}" class="flex items-center gap-2">
                <label for="penalty-month" class="sr-only">Pilih bulan</label>
                <input
                    id="penalty-month"
                    type="month"
                    name="month"
                    value="{{ $monthInputValue }}"
                    class="min-h-[44px] rounded-xl bg-surface-muted border border-border px-3.5 py-2 text-xs font-bold text-primary-dark"
                >
                <button
                    type="submit"
                    class="min-h-[44px] rounded-xl bg-primary hover:bg-primary-hover px-4 py-2 text-xs font-bold text-white transition cursor-pointer"
                >
                    Tampilkan
                </button>
            </form>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-12 gap-4">
            <div class="lg:col-span-5 rounded-2xl bg-primary p-5 text-white border border-primary-dark/20 flex flex-col justify-between">
                <div>
                    <span class="inline-flex rounded-lg bg-white/15 px-3 py-1 text-xs font-semibold">
                        Total Denda Bulan Ini
                    </span>
                    <p class="mt-3 text-3xl font-bold tracking-tight tabular-nums text-accent">
                        {{ $summary['formatted_active_total'] }}
                    </p>
                    @if (($summary['active_leave_deduction_days'] ?? 0) > 0)
                        <span class="mt-2 inline-flex rounded-lg bg-white/15 px-2.5 py-1 text-xs font-bold text-white tabular-nums">
                            Potong Cuti Aktif: {{ $summary['active_leave_deduction_days'] }} hari
                        </span>
                    @endif
                </div>
                <p class="mt-2 text-xs text-white/85">
                    Hanya menghitung denda berstatus aktif. Denda yang dibebaskan HRD tidak mengurangi payroll dan mengembalikan potongan cuti.
                </p>
            </div>

            <div class="lg:col-span-7 grid grid-cols-3 gap-3 sm:gap-4">
                <div class="rounded-2xl bg-surface p-4 shadow-card border border-border flex flex-col justify-between">
                    <p class="text-xs font-semibold text-ink-muted">Denda Aktif</p>
                    <p class="mt-2 text-2xl font-bold text-danger tabular-nums">{{ $summary['active_count'] }}</p>
                    <p class="text-[11px] text-ink-muted mt-1">kasus bulan ini</p>
                </div>
                <div class="rounded-2xl bg-surface p-4 shadow-card border border-border flex flex-col justify-between">
                    <p class="text-xs font-semibold text-ink-muted">Dibebaskan</p>
                    <p class="mt-2 text-2xl font-bold text-success tabular-nums">{{ $summary['waived_count'] }}</p>
                    <p class="text-[11px] text-ink-muted mt-1">waived oleh HRD</p>
                </div>
                <div class="rounded-2xl bg-surface p-4 shadow-card border border-border flex flex-col justify-between">
                    <p class="text-xs font-semibold text-ink-muted">Tdk Absen Pulang</p>
                    <p class="mt-2 text-2xl font-bold text-warning tabular-nums">{{ $summary['missing_clock_out_count'] }}</p>
                    <p class="text-[11px] text-ink-muted mt-1">kejadian</p>
                </div>
            </div>
        </div>

        <div class="rounded-2xl bg-surface shadow-card border border-border overflow-hidden">
            @if ($penalties->isEmpty())
                <div class="p-10 text-center space-y-1.5">
                    <p class="text-sm font-bold text-primary-dark">Tidak ada catatan denda pada {{ $selectedMonth->translatedFormat('F Y') }}.</p>
                    <p class="text-xs text-ink-muted">Pertahankan kehadiran tepat waktu dan pastikan selalu melakukan Clock-Out sebelum pergantian hari.</p>
                </div>
            @else
                <div class="hidden md:block overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead class="bg-surface-muted text-[11px] uppercase tracking-wider text-ink-muted">
                            <tr>
                                <th class="px-5 py-3.5 font-bold">Tanggal</th>
                                <th class="px-4 py-3.5 font-bold">Jenis Pelanggaran</th>
                                <th class="px-4 py-3.5 font-bold">Keterangan / Menit Telat</th>
                                <th class="px-4 py-3.5 font-bold text-right">Sanksi</th>
                                <th class="px-5 py-3.5 font-bold">Status</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-border tabular-nums">
                            @foreach ($penalties as $penalty)
                                @php
                                    $isNoClockOut = $penalty->penalty_type === \App\Enums\PenaltyRuleType::NoClockOut
                                        || ($penalty->attendance?->is_missing_clock_out ?? false);
                                @endphp
                                <tr @class(['hover:bg-surface-subtle transition', 'bg-danger-soft/25' => $isNoClockOut && ! $penalty->is_waived])>
                                    <td class="px-5 py-4 font-bold text-primary-dark whitespace-nowrap">
                                        {{ $penalty->penalty_date->translatedFormat('d M Y') }}
                                    </td>
                                    <td class="px-4 py-4">
                                        <p class="font-bold text-primary-dark">{{ $penalty->penaltyRule?->name ?? $penalty->penalty_type->label() }}</p>
                                        @if ($isNoClockOut)
                                            <span class="mt-1 inline-flex rounded-full bg-danger-soft border border-danger/35 px-2.5 py-0.5 text-[11px] font-bold text-danger">
                                                Tidak Absen Pulang
                                            </span>
                                        @else
                                            <span class="mt-1 inline-flex rounded-full bg-warning-soft px-2.5 py-0.5 text-[11px] font-bold text-warning">
                                                {{ $penalty->penalty_type->label() }}
                                            </span>
                                        @endif
                                    </td>
                                    <td class="px-4 py-4 text-ink-muted">
                                        @if ($penalty->late_minutes > 0)
                                            <p class="font-bold text-warning">Terlambat {{ $penalty->late_minutes }} menit</p>
                                        @endif
                                        <p>{{ $penalty->notes ?? '-' }}</p>
                                    </td>
                                    <td class="px-4 py-4 text-right whitespace-nowrap">
                                        @if ((float) $penalty->amount > 0 || ! $penalty->deductsLeave())
                                            <div class="font-bold {{ $penalty->is_waived ? 'line-through text-ink-muted' : 'text-danger' }}">
                                                {{ $penalty->formattedAmount() }}
                                            </div>
                                        @endif
                                        @if ($penalty->deductsLeave())
                                            <span @class([
                                                'mt-1 inline-flex rounded-full px-2.5 py-0.5 text-[11px] font-bold',
                                                'bg-surface-muted text-ink-muted line-through' => $penalty->is_waived,
                                                'bg-accent-soft text-accent-strong border border-accent/60' => ! $penalty->is_waived,
                                            ])>
                                                {{ $penalty->formattedLeaveDeduction() }}
                                            </span>
                                        @endif
                                    </td>
                                    <td class="px-5 py-4">
                                        @if ($penalty->is_waived)
                                            <span class="inline-flex rounded-full bg-success-soft px-2.5 py-0.5 text-[11px] font-bold text-success">
                                                Dibebaskan
                                            </span>
                                            @if ($penalty->waived_reason)
                                                <p class="text-[11px] text-ink-muted mt-1">{{ $penalty->waived_reason }}</p>
                                            @endif
                                            @if ($penalty->deductsLeave())
                                                <p class="text-[11px] font-semibold text-success mt-0.5">Kuota cuti ({{ $penalty->leave_deduction_days }} hari) dikembalikan</p>
                                            @endif
                                        @else
                                            <span class="inline-flex rounded-full bg-danger-soft px-2.5 py-0.5 text-[11px] font-bold text-danger">
                                                Aktif
                                            </span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div class="md:hidden divide-y divide-border">
                    @foreach ($penalties as $penalty)
                        @php
                            $isNoClockOut = $penalty->penalty_type === \App\Enums\PenaltyRuleType::NoClockOut
                                || ($penalty->attendance?->is_missing_clock_out ?? false);
                        @endphp
                        <div class="p-4 space-y-2">
                            <div class="flex items-start justify-between gap-2">
                                <div>
                                    <p class="text-sm font-bold text-primary-dark">{{ $penalty->penalty_date->translatedFormat('l, d M Y') }}</p>
                                    <p class="text-xs font-semibold text-ink-muted">{{ $penalty->penaltyRule?->name ?? $penalty->penalty_type->label() }}</p>
                                </div>
                                <span @class([
                                    'rounded-full px-2.5 py-0.5 text-[11px] font-bold shrink-0',
                                    'bg-success-soft text-success' => $penalty->is_waived,
                                    'bg-danger-soft text-danger' => ! $penalty->is_waived,
                                ])>
                                    {{ $penalty->is_waived ? 'Dibebaskan' : 'Aktif' }}
                                </span>
                            </div>

                            <div class="flex flex-wrap items-center justify-between gap-2 text-xs">
                                <div class="flex flex-wrap items-center gap-1.5">
                                    @if ($isNoClockOut)
                                        <span class="rounded-full bg-danger-soft border border-danger/35 px-2 py-0.5 text-[11px] font-bold text-danger">Tidak Absen Pulang</span>
                                    @endif
                                    @if ($penalty->late_minutes > 0)
                                        <span class="font-bold text-warning">Telat {{ $penalty->late_minutes }} menit</span>
                                    @endif
                                </div>
                                <div class="text-right">
                                    @if ((float) $penalty->amount > 0 || ! $penalty->deductsLeave())
                                        <span class="block text-sm font-bold tabular-nums {{ $penalty->is_waived ? 'line-through text-ink-muted' : 'text-danger' }}">
                                            {{ $penalty->formattedAmount() }}
                                        </span>
                                    @endif
                                    @if ($penalty->deductsLeave())
                                        <span @class([
                                            'mt-0.5 inline-flex rounded-full px-2 py-0.5 text-[11px] font-bold',
                                            'bg-surface-muted text-ink-muted line-through' => $penalty->is_waived,
                                            'bg-accent-soft text-accent-strong' => ! $penalty->is_waived,
                                        ])>
                                            {{ $penalty->formattedLeaveDeduction() }}
                                        </span>
                                    @endif
                                </div>
                            </div>

                            <p class="text-xs text-ink-muted">{{ $penalty->notes }}</p>
                            @if ($penalty->is_waived && $penalty->waived_reason)
                                <p class="text-xs font-semibold text-success">Alasan pembebasan: {{ $penalty->waived_reason }}</p>
                            @endif
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
    </div>
</x-layouts.app>
