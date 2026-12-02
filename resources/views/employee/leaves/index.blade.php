<x-layouts.app :title="$canRequestCuti ? 'Cuti & Izin' : 'Izin & Sakit'">
    @php
    $usedPercent = ($canRequestCuti && $leaveBalance && $leaveBalance->total_quota > 0)
    ? min(100, (int) round(($leaveBalance->used_days / $leaveBalance->total_quota) * 100))
    : 0;
    @endphp

    <div class="space-y-6">
        @if ($canRequestCuti && $leaveBalance)
        <div class="rounded-2xl bg-primary p-5 sm:p-6 text-white border border-primary-dark/20">
            <div class="flex flex-wrap items-center justify-between gap-4">
                <div>
                    <span class="inline-flex items-center rounded-lg bg-white/15 px-3 py-1 text-xs font-semibold">
                        Kuota Cuti Tahunan {{ $currentYear }}
                    </span>
                    <h2 class="mt-2 text-lg sm:text-xl font-bold tracking-tight">Ringkasan Saldo Cuti Anda</h2>
                    <p class="text-xs text-white/85 mt-0.5">Pengajuan bertipe Cuti akan memotong sisa cuti saat disetujui HRD. Sakit dan Izin tidak memotong kuota tahunan.</p>
                </div>

                <div class="grid grid-cols-3 gap-2.5 sm:gap-3 w-full sm:w-auto">
                    <div class="rounded-xl bg-white/12 px-4 py-3 text-center">
                        <span class="block text-[11px] font-semibold text-white/80">Total Kuota</span>
                        <span class="mt-0.5 block text-2xl font-bold tabular-nums">{{ $leaveBalance->total_quota }}</span>
                        <span class="text-[11px] text-white/75">hari</span>
                    </div>
                    <div class="rounded-xl bg-white/12 px-4 py-3 text-center">
                        <span class="block text-[11px] font-semibold text-white/80">Terpakai</span>
                        <span class="mt-0.5 block text-2xl font-bold tabular-nums">{{ $leaveBalance->used_days }}</span>
                        <span class="text-[11px] text-white/75">hari</span>
                    </div>
                    <div class="rounded-xl bg-accent px-4 py-3 text-center text-primary-dark">
                        <span class="block text-[11px] font-bold">Sisa Cuti</span>
                        <span class="mt-0.5 block text-2xl font-bold tabular-nums">{{ $leaveBalance->remaining_days }}</span>
                        <span class="text-[11px] font-semibold">hari</span>
                    </div>
                </div>
            </div>

            <div class="mt-4 space-y-1.5">
                <div class="flex items-center justify-between text-xs text-white/85 tabular-nums">
                    <span>Pemakaian kuota {{ $currentYear }}</span>
                    <span class="font-bold">{{ $usedPercent }}%</span>
                </div>
                <div class="h-2 w-full rounded-full bg-white/15 overflow-hidden">
                    <div class="h-full rounded-full bg-accent transition-all" style="width: {{ $usedPercent }}%;"></div>
                </div>
            </div>
        </div>
        @else
        <div class="rounded-2xl bg-primary p-5 sm:p-6 text-white border border-primary-dark/20">
            <span class="inline-flex items-center rounded-lg bg-accent px-3 py-1 text-xs font-bold text-primary-dark">
                Karyawan Magang/PKL
            </span>
            <h2 class="mt-2 text-lg sm:text-xl font-bold tracking-tight">Pengajuan Izin &amp; Sakit</h2>
            <p class="text-xs text-white/85 mt-0.5">
                Akun Karyawan Magang/PKL dapat mengajukan Sakit atau Izin dengan persetujuan HRD dan tidak mendapatkan kuota cuti tahunan.
            </p>
        </div>
        @endif

        <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
            <div class="lg:col-span-5">
                <div
                    x-data="{
                        canRequestCuti: @js($canRequestCuti),
                        type: @js(old('type', $canRequestCuti ? 'cuti' : 'izin')),
                        startDate: @js(old('start_date', now()->toDateString())),
                        endDate: @js(old('end_date', now()->toDateString())),
                        remainingDays: {{ (int) ($leaveBalance?->remaining_days ?? 0) }},
                        get totalDays() {
                            if (!this.startDate || !this.endDate) return 0;
                            const start = new Date(this.startDate + 'T00:00:00');
                            const end = new Date(this.endDate + 'T00:00:00');
                            if (Number.isNaN(start.getTime()) || Number.isNaN(end.getTime()) || end < start) return 0;
                            return Math.floor((end - start) / 86400000) + 1;
                        },
                        get exceedsQuota() {
                            return this.canRequestCuti && this.type === 'cuti' && this.totalDays > this.remainingDays;
                        }
                    }"
                    class="rounded-2xl bg-surface p-5 sm:p-6 shadow-card border border-border">
                    <h2 class="text-base font-bold text-primary-dark">{{ $canRequestCuti ? 'Ajukan Cuti, Sakit, atau Izin' : 'Ajukan Sakit atau Izin' }}</h2>
                    <p class="text-xs text-ink-muted mt-0.5">Jumlah hari dihitung otomatis dari rentang tanggal. Lampiran opsional (PDF, JPG, PNG maks. 2 MB).</p>

                    @if ($errors->any())
                    <div role="alert" class="mt-4 rounded-xl bg-danger-soft border border-danger/25 px-4 py-3 text-xs text-danger space-y-1">
                        @foreach ($errors->all() as $error)
                        <p class="font-semibold">{{ $error }}</p>
                        @endforeach
                    </div>
                    @endif

                    <form method="POST" action="{{ route('employee.leaves.store') }}" enctype="multipart/form-data" class="mt-5 space-y-4">
                        @csrf

                        <div>
                            <label for="type" class="block text-xs font-bold text-primary-dark mb-1.5">Jenis Pengajuan</label>
                            <select
                                id="type"
                                name="type"
                                x-model="type"
                                required
                                class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3.5 py-2.5 text-sm text-ink focus:bg-surface focus:border-primary">
                                @foreach ($leaveTypes as $leaveType)
                                <option value="{{ $leaveType->value }}">
                                    {{ $leaveType->label() }}
                                </option>
                                @endforeach
                            </select>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                            <div>
                                <label for="start_date" class="block text-xs font-bold text-primary-dark mb-1.5">Tanggal Mulai</label>
                                <input
                                    id="start_date"
                                    name="start_date"
                                    type="date"
                                    x-model="startDate"
                                    required
                                    class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3.5 py-2.5 text-sm text-ink focus:bg-surface focus:border-primary">
                            </div>

                            <div>
                                <label for="end_date" class="block text-xs font-bold text-primary-dark mb-1.5">Tanggal Selesai</label>
                                <input
                                    id="end_date"
                                    name="end_date"
                                    type="date"
                                    x-model="endDate"
                                    :min="startDate"
                                    required
                                    class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3.5 py-2.5 text-sm text-ink focus:bg-surface focus:border-primary">
                            </div>
                        </div>

                        <div class="rounded-xl bg-surface-muted border border-border px-3.5 py-2.5 flex items-center justify-between text-xs">
                            <span class="font-semibold text-ink-muted">Estimasi Durasi Pengajuan</span>
                            <span class="font-bold text-primary-dark tabular-nums" x-text="totalDays > 0 ? totalDays + ' hari' : 'Tanggal tidak valid'"></span>
                        </div>

                        <div x-show="exceedsQuota" x-cloak role="alert" class="rounded-xl bg-danger-soft border border-danger/30 px-3.5 py-2.5 text-xs font-semibold text-danger">
                            Pengajuan cuti (<span x-text="totalDays"></span> hari) melebihi sisa kuota tahunan Anda (<span x-text="remainingDays"></span> hari).
                        </div>

                        <div>
                            <label for="reason" class="block text-xs font-bold text-primary-dark mb-1.5">Alasan / Keterangan</label>
                            <textarea
                                id="reason"
                                name="reason"
                                rows="4"
                                required
                                placeholder="{{ $canRequestCuti ? 'Jelaskan keperluan cuti, sakit, atau izin Anda secara jelas' : 'Jelaskan keperluan sakit atau izin Anda secara jelas' }}"
                                class="w-full rounded-xl bg-surface-muted border border-border px-3.5 py-2.5 text-sm text-ink placeholder:text-ink-subtle focus:bg-surface focus:border-primary">{{ old('reason') }}</textarea>
                        </div>

                        <div>
                            <label for="attachment" class="block text-xs font-bold text-primary-dark mb-1.5">
                                Lampiran Pendukung <span class="font-normal text-ink-muted">(Opsional: PDF, JPG, atau PNG, maks. 2 MB)</span>
                            </label>
                            <input
                                id="attachment"
                                name="attachment"
                                type="file"
                                accept=".pdf,.jpg,.jpeg,.png"
                                class="block w-full min-h-[44px] rounded-xl bg-surface-muted border border-border text-xs text-ink-muted file:mr-3 file:rounded-lg file:border-0 file:bg-primary-soft file:px-3.5 file:py-2.5 file:text-xs font-bold file:text-primary-dark hover:file:bg-primary hover:file:text-white transition">
                        </div>

                        <button
                            type="submit"
                            :disabled="exceedsQuota || totalDays <= 0"
                            class="w-full min-h-[48px] rounded-xl bg-primary hover:bg-primary-hover disabled:opacity-50 px-4 py-3 text-sm font-bold text-white transition cursor-pointer disabled:cursor-not-allowed">
                            Kirim Pengajuan
                        </button>
                    </form>
                </div>
            </div>

            <div class="lg:col-span-7">
                <div class="rounded-2xl bg-surface p-5 sm:p-6 shadow-card border border-border">
                    <div class="flex items-center justify-between gap-3 mb-5">
                        <div>
                            <h2 class="text-base font-bold text-primary-dark">Riwayat &amp; Status Pengajuan</h2>
                            <p class="text-xs text-ink-muted mt-0.5">Pantau status persetujuan HRD untuk setiap pengajuan Anda</p>
                        </div>
                        <span class="rounded-lg bg-primary-soft px-3 py-1 text-xs font-bold text-primary-dark">
                            {{ $leaveRequests->total() }} Pengajuan
                        </span>
                    </div>

                    @if ($leaveRequests->isEmpty())
                    <div class="rounded-xl bg-surface-muted p-8 text-center space-y-1.5 border border-border">
                        <p class="text-sm font-bold text-primary-dark">{{ $canRequestCuti ? 'Belum ada pengajuan cuti, sakit, atau izin.' : 'Belum ada pengajuan sakit atau izin.' }}</p>
                        <p class="text-xs text-ink-muted">Gunakan formulir di sebelah kiri bila Anda perlu mengajukan ketidakhadiran.</p>
                    </div>
                    @else
                    <div class="space-y-3.5">
                        @foreach ($leaveRequests as $leave)
                        <div class="rounded-xl border border-border bg-surface-subtle p-4 space-y-2.5">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="rounded-lg bg-accent-soft px-2.5 py-1 text-xs font-bold text-accent-strong">
                                        {{ $leave->type->label() }}
                                    </span>
                                    <span class="text-xs font-bold text-primary-dark tabular-nums">
                                        {{ $leave->start_date->format('d M Y') }}
                                        @if (! $leave->start_date->isSameDay($leave->end_date))
                                        s.d. {{ $leave->end_date->format('d M Y') }}
                                        @endif
                                        ({{ $leave->totalDays() }} hari)
                                    </span>
                                </div>

                                <x-status-badge :status="$leave->status" />
                            </div>

                            <p class="text-xs leading-relaxed text-ink">{{ $leave->reason }}</p>

                            <div class="flex flex-wrap items-center justify-between gap-2 pt-2 border-t border-border text-xs text-ink-muted">
                                <span>
                                    Diajukan {{ $leave->created_at->format('d M Y H:i') }} WIB
                                    @if ($leave->approver)
                                    &middot; Diproses oleh <strong class="text-primary-dark">{{ $leave->approver->name }}</strong>
                                    @endif
                                </span>

                                @if ($leave->attachmentUrl())
                                <a
                                    href="{{ $leave->attachmentUrl() }}"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="font-bold text-primary-dark hover:text-accent-strong underline underline-offset-2">
                                    Lihat Lampiran
                                </a>
                                @endif
                            </div>
                        </div>
                        @endforeach
                    </div>

                    @if ($leaveRequests->hasPages())
                    <div class="mt-5">
                        {{ $leaveRequests->links() }}
                    </div>
                    @endif
                    @endif
                </div>
            </div>
        </div>
    </div>
</x-layouts.app>