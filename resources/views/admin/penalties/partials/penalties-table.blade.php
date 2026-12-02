<div x-show="activeTab === 'penalties'" class="space-y-4">
    <form method="GET" action="{{ route('admin.penalties.index') }}" class="rounded-2xl bg-surface p-4 shadow-card border border-border grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-3">
        <input type="hidden" name="tab" value="penalties">
        <input
            type="month"
            name="month"
            aria-label="Filter bulan denda"
            value="{{ $monthInputValue }}"
            class="lg:col-span-2 min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2 text-xs font-bold text-primary-dark"
        >
        <input
            type="search"
            name="q"
            aria-label="Cari karyawan"
            value="{{ $filters['q'] }}"
            placeholder="Cari nama atau kode karyawan"
            class="lg:col-span-3 min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2 text-xs text-ink"
        >
        <select
            name="division"
            aria-label="Filter divisi"
            class="lg:col-span-3 min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2 text-xs font-semibold text-primary-dark"
        >
            <option value="">Semua Divisi</option>
            @foreach ($divisions as $div)
                <option value="{{ $div }}" @selected($filters['division'] === $div)>{{ $div }}</option>
            @endforeach
        </select>
        <select
            name="status"
            aria-label="Filter status denda"
            class="lg:col-span-2 min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2 text-xs font-semibold text-primary-dark"
        >
            <option value="all" @selected($filters['status'] === 'all')>Semua Status</option>
            <option value="active" @selected($filters['status'] === 'active')>Aktif</option>
            <option value="leave_deduction" @selected($filters['status'] === 'leave_deduction')>Potong Cuti</option>
            <option value="waived" @selected($filters['status'] === 'waived')>Dibebaskan</option>
            <option value="missing_clock_out" @selected($filters['status'] === 'missing_clock_out')>Tidak Absen Pulang</option>
        </select>
        <button
            type="submit"
            class="sm:col-span-2 lg:col-span-2 min-h-[44px] rounded-xl bg-primary hover:bg-primary-hover px-4 py-2 text-xs font-bold text-white transition cursor-pointer"
        >
            Terapkan
        </button>
    </form>

    <div class="rounded-2xl bg-surface shadow-card border border-border overflow-hidden">
        @if ($penalties->isEmpty())
            <div class="p-10 text-center space-y-1.5">
                <p class="text-sm font-bold text-primary-dark">Belum ada catatan denda pada bulan dan filter ini.</p>
                <p class="text-xs text-ink-muted">Pilih bulan lain atau ubah filter divisi dan status untuk melihat riwayat pelanggaran.</p>
            </div>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="bg-surface-muted text-[11px] uppercase tracking-wider text-ink-muted">
                        <tr>
                            <th class="px-5 py-3.5 font-bold">Karyawan</th>
                            <th class="px-4 py-3.5 font-bold">Tanggal</th>
                            <th class="px-4 py-3.5 font-bold">Pelanggaran</th>
                            <th class="px-4 py-3.5 font-bold text-right">Sanksi</th>
                            <th class="px-4 py-3.5 font-bold">Status</th>
                            <th class="px-5 py-3.5 font-bold text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border tabular-nums">
                        @foreach ($penalties as $penalty)
                            @php
                                $isNoClockOut = $penalty->penalty_type === \App\Enums\PenaltyRuleType::NoClockOut
                                    || ($penalty->attendance?->is_missing_clock_out ?? false);
                                $canApplyLeaveDeduction = ! $penalty->is_waived
                                    && ! $penalty->is_leave_deducted
                                    && ($penalty->user?->canRequestAnnualLeave() ?? false);
                                $waivePayload = [
                                    'employee_name' => $penalty->user?->name ?? 'Karyawan',
                                    'amount' => $penalty->formattedAmount(),
                                    'leave_deduction_days' => (int) $penalty->leave_deduction_days,
                                ];
                                $deductPayload = [
                                    'employee_name' => $penalty->user?->name ?? 'Karyawan',
                                    'amount' => $penalty->formattedAmount(),
                                ];
                            @endphp
                            <tr @class(['hover:bg-surface-subtle transition', 'bg-danger-soft/25' => $isNoClockOut && ! $penalty->is_waived])>
                                <td class="px-5 py-3.5">
                                    <p class="font-bold text-primary-dark">{{ $penalty->user?->name ?? '-' }}</p>
                                    <p class="text-xs text-ink-muted">{{ $penalty->user?->employee_code }} &middot; {{ $penalty->user?->division }}</p>
                                </td>
                                <td class="px-4 py-3.5 font-bold text-primary-dark whitespace-nowrap">
                                    {{ $penalty->penalty_date->format('d M Y') }}
                                </td>
                                <td class="px-4 py-3.5">
                                    <div class="flex flex-wrap items-center gap-1.5">
                                        <span class="font-bold text-primary-dark">{{ $penalty->penaltyRule?->name ?? $penalty->penalty_type->label() }}</span>
                                        @if ($isNoClockOut)
                                            <span class="inline-flex rounded-full bg-danger-soft border border-danger/35 px-2.5 py-0.5 text-[11px] font-bold text-danger">
                                                Tidak Absen Pulang
                                            </span>
                                        @endif
                                    </div>
                                    <p class="text-xs text-ink-muted mt-0.5">
                                        @if ($penalty->late_minutes > 0)
                                            <span class="font-bold text-warning">Telat {{ $penalty->late_minutes }} menit.</span>
                                        @endif
                                        {{ $penalty->notes }}
                                    </p>
                                </td>
                                <td class="px-4 py-3.5 text-right whitespace-nowrap">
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
                                <td class="px-4 py-3.5">
                                    @if ($penalty->is_waived)
                                        <span class="inline-flex rounded-full bg-success-soft px-2.5 py-0.5 text-[11px] font-bold text-success">
                                            Dibebaskan
                                        </span>
                                        <p class="text-[11px] text-ink-muted mt-1">
                                            {{ $penalty->waived_reason }}
                                            @if ($penalty->waivedBy)
                                                (oleh {{ $penalty->waivedBy->name }})
                                            @endif
                                        </p>
                                        @if ($penalty->deductsLeave())
                                            <p class="text-[11px] font-semibold text-success mt-0.5">
                                                Kuota cuti ({{ $penalty->leave_deduction_days }} hari) dikembalikan
                                            </p>
                                        @endif
                                    @else
                                        <span class="inline-flex rounded-full bg-danger-soft px-2.5 py-0.5 text-[11px] font-bold text-danger">
                                            Aktif
                                        </span>
                                    @endif
                                </td>
                                <td class="px-5 py-3.5 text-right whitespace-nowrap">
                                    @if (! $penalty->is_waived)
                                        <div class="inline-flex items-center justify-end gap-1.5">
                                            @if ($canApplyLeaveDeduction)
                                                <button
                                                    type="button"
                                                    @click="openDeductLeave(@js($deductPayload), '{{ route('admin.penalties.deduct-leave', $penalty) }}')"
                                                    class="min-h-[44px] rounded-xl bg-primary-soft hover:bg-primary hover:text-white px-3 py-2 text-xs font-bold text-primary-dark transition cursor-pointer"
                                                >
                                                    Potong Cuti
                                                </button>
                                            @endif
                                            <button
                                                type="button"
                                                @click="openWaive(@js($waivePayload), '{{ route('admin.penalties.waive', $penalty) }}')"
                                                class="min-h-[44px] rounded-xl bg-accent-soft hover:bg-accent px-3.5 py-2 text-xs font-bold text-primary-dark transition cursor-pointer"
                                            >
                                                Bebaskan Denda
                                            </button>
                                        </div>
                                    @else
                                        <span class="text-xs text-ink-muted">Selesai</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if ($penalties->hasPages())
                <div class="p-4 border-t border-border">
                    {{ $penalties->links() }}
                </div>
            @endif
        @endif
    </div>
</div>
