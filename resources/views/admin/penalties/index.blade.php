<x-layouts.app title="Denda &amp; Pelanggaran">
    <div
        x-data="{
            activeTab: @js($activeTab),
            waiveModal: false,
            waiveAction: '',
            waiveEmployeeName: '',
            waiveAmount: '',
            waiveReason: '',
            createRuleModal: false,
            editRuleModal: false,
            editRuleAction: '',
            newRuleType: 'late_tiered',
            editRuleForm: {
                code: '',
                rule_type: 'late_tiered',
                name: '',
                description: '',
                min_late_minutes: 1,
                max_late_minutes: '',
                amount: 15000,
                max_amount: '',
                is_active: true
            },
            openWaive(item, actionUrl) {
                this.waiveAction = actionUrl;
                this.waiveEmployeeName = item.employee_name;
                this.waiveAmount = item.amount;
                this.waiveReason = '';
                this.waiveModal = true;
            },
            openEditRule(rule, actionUrl) {
                this.editRuleAction = actionUrl;
                this.editRuleForm = {
                    code: rule.code,
                    rule_type: rule.rule_type,
                    name: rule.name,
                    description: rule.description || '',
                    min_late_minutes: rule.min_late_minutes ?? '',
                    max_late_minutes: rule.max_late_minutes ?? '',
                    amount: Number(rule.amount),
                    max_amount: rule.max_amount !== null ? Number(rule.max_amount) : '',
                    is_active: Boolean(rule.is_active)
                };
                this.editRuleModal = true;
            }
        }"
        @keydown.escape.window="waiveModal = false; createRuleModal = false; editRuleModal = false"
        class="space-y-6"
    >
        <div class="grid grid-cols-2 lg:grid-cols-5 gap-3 sm:gap-4">
            <div class="col-span-2 lg:col-span-2 rounded-2xl bg-primary p-4 sm:p-5 text-white border border-primary-dark/20">
                <p class="text-xs font-semibold text-white/80">Total Denda Aktif ({{ $selectedMonth->translatedFormat('M Y') }})</p>
                <p class="mt-1.5 text-2xl sm:text-3xl font-bold text-accent tabular-nums">{{ $stats['formatted_active_amount'] }}</p>
            </div>
            <div class="rounded-2xl bg-surface p-4 shadow-card border border-border">
                <p class="text-xs font-semibold text-ink-muted">Kasus Aktif</p>
                <p class="mt-1.5 text-2xl font-bold text-danger tabular-nums">{{ $stats['active_count'] }}</p>
            </div>
            <div class="rounded-2xl bg-surface p-4 shadow-card border border-border">
                <p class="text-xs font-semibold text-ink-muted">Dibebaskan</p>
                <p class="mt-1.5 text-2xl font-bold text-success tabular-nums">{{ $stats['waived_count'] }}</p>
            </div>
            <div class="rounded-2xl bg-surface p-4 shadow-card border border-border">
                <p class="text-xs font-semibold text-ink-muted">Aturan Aktif</p>
                <p class="mt-1.5 text-2xl font-bold text-primary-dark tabular-nums">{{ $stats['active_rules_count'] }}</p>
            </div>
        </div>

        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="inline-flex rounded-xl bg-surface p-1 shadow-card border border-border text-xs font-bold gap-1">
                <button
                    type="button"
                    @click="activeTab = 'penalties'"
                    :class="activeTab === 'penalties' ? 'bg-primary text-white' : 'text-ink-muted hover:text-primary-dark'"
                    class="min-h-[44px] rounded-lg px-4 py-2 transition cursor-pointer"
                >
                    Daftar Denda Karyawan ({{ $penalties->total() }})
                </button>
                <button
                    type="button"
                    @click="activeTab = 'rules'"
                    :class="activeTab === 'rules' ? 'bg-primary text-white' : 'text-ink-muted hover:text-primary-dark'"
                    class="min-h-[44px] rounded-lg px-4 py-2 transition cursor-pointer"
                >
                    Aturan Denda ({{ $rules->count() }})
                </button>
            </div>

            <button
                type="button"
                x-show="activeTab === 'rules'"
                x-cloak
                @click="createRuleModal = true"
                class="min-h-[44px] rounded-xl bg-accent hover:bg-accent-hover px-4 py-2 text-xs font-bold text-primary-dark transition cursor-pointer"
            >
                + Tambah Aturan Denda
            </button>
        </div>

        @if ($errors->any())
            <div role="alert" class="rounded-xl bg-danger-soft border border-danger/25 px-4 py-3 text-xs font-bold text-danger">
                {{ $errors->first() }}
            </div>
        @endif

        {{-- Tab 1: Daftar Denda Karyawan --}}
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
                                    <th class="px-4 py-3.5 font-bold text-right">Nominal</th>
                                    <th class="px-4 py-3.5 font-bold">Status</th>
                                    <th class="px-5 py-3.5 font-bold text-right">Aksi</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-border tabular-nums">
                                @foreach ($penalties as $penalty)
                                    @php
                                        $isNoClockOut = $penalty->penalty_type === \App\Enums\PenaltyRuleType::NoClockOut
                                            || ($penalty->attendance?->is_missing_clock_out ?? false);
                                        $waivePayload = [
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
                                        <td class="px-4 py-3.5 text-right font-bold whitespace-nowrap {{ $penalty->is_waived ? 'line-through text-ink-muted' : 'text-danger' }}">
                                            {{ $penalty->formattedAmount() }}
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
                                            @else
                                                <span class="inline-flex rounded-full bg-danger-soft px-2.5 py-0.5 text-[11px] font-bold text-danger">
                                                    Aktif
                                                </span>
                                            @endif
                                        </td>
                                        <td class="px-5 py-3.5 text-right whitespace-nowrap">
                                            @if (! $penalty->is_waived)
                                                <button
                                                    type="button"
                                                    @click="openWaive(@js($waivePayload), '{{ route('admin.penalties.waive', $penalty) }}')"
                                                    class="min-h-[44px] rounded-xl bg-accent-soft hover:bg-accent px-3.5 py-2 text-xs font-bold text-primary-dark transition cursor-pointer"
                                                >
                                                    Bebaskan Denda
                                                </button>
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

        {{-- Tab 2: CRUD Aturan Denda --}}
        <div x-show="activeTab === 'rules'" x-cloak class="space-y-4">
            <div class="rounded-2xl bg-surface p-5 shadow-card border border-border flex flex-wrap items-center justify-between gap-4">
                <div>
                    <h2 class="text-base font-bold text-primary-dark">Master Aturan Denda (penalty_rules)</h2>
                    <p class="text-xs text-ink-muted mt-0.5">Skema Telat Berjenjang diprioritaskan saat Clock-In jika aktif; jika tidak ada tier yang cocok, skema Telat Per Menit aktif akan dipakai. Clock-Out tetap bebas tanpa denda pulang awal.</p>
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                @forelse ($rules as $rule)
                    @php
                        $deleteRulePrompt = "Hapus aturan denda {$rule->name}?";
                        $rulePayload = [
                            'code' => $rule->code,
                            'rule_type' => $rule->rule_type->value,
                            'name' => $rule->name,
                            'description' => $rule->description,
                            'min_late_minutes' => $rule->min_late_minutes,
                            'max_late_minutes' => $rule->max_late_minutes,
                            'amount' => $rule->amount,
                            'max_amount' => $rule->max_amount,
                            'is_active' => $rule->is_active,
                        ];
                    @endphp
                    <div class="rounded-2xl bg-surface p-5 shadow-card border border-border flex flex-col justify-between gap-4">
                        <div class="space-y-2.5">
                            <div class="flex items-start justify-between gap-2">
                                <div>
                                    <span class="inline-flex rounded-md bg-primary-soft px-2 py-0.5 text-[11px] font-bold text-primary-dark">
                                        {{ $rule->rule_type->label() }}
                                    </span>
                                    <h3 class="mt-1.5 text-base font-bold text-primary-dark">{{ $rule->name }}</h3>
                                    <p class="text-xs text-ink-muted">Kode: <strong>{{ $rule->code }}</strong></p>
                                </div>
                                <span @class([
                                    'rounded-full px-2.5 py-1 text-[11px] font-bold shrink-0',
                                    'bg-success-soft text-success' => $rule->is_active,
                                    'bg-surface-muted text-ink-muted' => ! $rule->is_active,
                                ])>
                                    {{ $rule->is_active ? 'Aktif' : 'Nonaktif' }}
                                </span>
                            </div>

                            <div class="grid grid-cols-2 gap-2.5 text-xs tabular-nums">
                                <div class="rounded-xl bg-surface-muted p-3">
                                    <span class="block text-[11px] text-ink-muted">Kriteria</span>
                                    <span class="font-bold text-primary-dark">{{ $rule->rangeLabel() }}</span>
                                </div>
                                <div class="rounded-xl bg-accent-soft p-3">
                                    <span class="block text-[11px] font-semibold text-accent-strong">Nominal</span>
                                    <span class="font-bold text-primary-dark">
                                        Rp {{ number_format((float) $rule->amount, 0, ',', '.') }}
                                        @if ($rule->rule_type === \App\Enums\PenaltyRuleType::LatePerMinute)
                                            / mnt
                                        @endif
                                    </span>
                                </div>
                            </div>

                            @if ($rule->description)
                                <p class="text-xs text-ink-muted leading-relaxed">{{ $rule->description }}</p>
                            @endif
                        </div>

                        <div class="flex flex-wrap items-center justify-between gap-2 pt-3 border-t border-border text-xs">
                            <span class="text-ink-muted">{{ $rule->attendance_penalties_count }} catatan denda</span>
                            <div class="flex flex-wrap items-center gap-2">
                                <button
                                    type="button"
                                    @click="openEditRule(@js($rulePayload), '{{ route('admin.penalties.rules.update', $rule) }}')"
                                    class="min-h-[44px] rounded-xl bg-primary-soft hover:bg-primary hover:text-white px-3.5 py-2 font-bold text-primary-dark transition cursor-pointer"
                                >
                                    Edit
                                </button>
                                <form method="POST" action="{{ route('admin.penalties.rules.toggle', $rule) }}">
                                    @csrf
                                    @method('PATCH')
                                    <button
                                        type="submit"
                                        class="min-h-[44px] rounded-xl bg-surface-muted hover:bg-accent-soft px-3.5 py-2 font-bold text-primary-dark transition cursor-pointer"
                                    >
                                        {{ $rule->is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                                    </button>
                                </form>
                                <form
                                    method="POST"
                                    action="{{ route('admin.penalties.rules.destroy', $rule) }}"
                                    x-on:submit="if (!window.confirm(@js($deleteRulePrompt))) $event.preventDefault()"
                                >
                                    @csrf
                                    @method('DELETE')
                                    <button
                                        type="submit"
                                        class="min-h-[44px] rounded-xl bg-danger-soft hover:bg-danger hover:text-white px-3.5 py-2 font-bold text-danger transition cursor-pointer"
                                    >
                                        Hapus
                                    </button>
                                </form>
                            </div>
                        </div>
                    </div>
                @empty
                    <div class="md:col-span-2 rounded-2xl bg-surface p-10 text-center shadow-card border border-border">
                        <p class="text-sm font-bold text-primary-dark">Belum ada aturan denda terdaftar.</p>
                        <p class="text-xs text-ink-muted mt-1">Klik tombol Tambah Aturan Denda untuk menambahkan aturan keterlambatan atau tidak absen pulang.</p>
                    </div>
                @endforelse
            </div>
        </div>

        {{-- Modal Waive Denda --}}
        <div
            x-show="waiveModal"
            x-cloak
            role="dialog"
            aria-modal="true"
            aria-labelledby="waive-modal-title"
            class="fixed inset-0 z-50 flex items-center justify-center bg-primary-dark/55 backdrop-blur-xs p-4"
            @click.self="waiveModal = false"
        >
            <div class="w-full max-w-md rounded-2xl bg-surface p-6 shadow-float border border-border">
                <h3 id="waive-modal-title" class="text-base font-bold text-primary-dark">Bebaskan Denda (Waive)</h3>
                <p class="text-xs text-ink-muted mt-0.5" x-text="waiveEmployeeName + ' | Nominal ' + waiveAmount"></p>

                <form method="POST" :action="waiveAction" class="mt-4 space-y-4 text-xs">
                    @csrf
                    <input type="hidden" name="month" value="{{ $filters['month'] }}">
                    <input type="hidden" name="division" value="{{ $filters['division'] }}">
                    <input type="hidden" name="status" value="{{ $filters['status'] }}">

                    <div>
                        <label for="waived-reason" class="block font-bold text-primary-dark mb-1">Alasan Pembebasan (waived_reason)</label>
                        <textarea
                            id="waived-reason"
                            name="waived_reason"
                            rows="3"
                            x-model="waiveReason"
                            required
                            minlength="5"
                            placeholder="Contoh: Dispensasi HRD karena tugas luar kantor atau gangguan jaringan"
                            class="w-full rounded-xl bg-surface-muted border border-border px-3.5 py-2.5 text-sm text-ink"
                        ></textarea>
                    </div>
                    <div class="flex justify-end gap-2 pt-1">
                        <button type="button" @click="waiveModal = false" class="min-h-[44px] rounded-xl bg-surface-muted px-4 py-2.5 font-bold text-ink-muted cursor-pointer">Batal</button>
                        <button type="submit" class="min-h-[44px] rounded-xl bg-success hover:opacity-90 px-5 py-2.5 font-bold text-white cursor-pointer">Konfirmasi Bebaskan</button>
                    </div>
                </form>
            </div>
        </div>

        {{-- Modal Tambah Aturan Denda --}}
        <div
            x-show="createRuleModal"
            x-cloak
            role="dialog"
            aria-modal="true"
            aria-labelledby="create-rule-title"
            class="fixed inset-0 z-50 flex items-center justify-center bg-primary-dark/55 backdrop-blur-xs p-4"
            @click.self="createRuleModal = false"
        >
            <div class="w-full max-w-lg rounded-2xl bg-surface p-6 shadow-float border border-border max-h-[90vh] overflow-y-auto">
                <h3 id="create-rule-title" class="text-base font-bold text-primary-dark">Tambah Aturan Denda Baru</h3>
                <form method="POST" action="{{ route('admin.penalties.rules.store') }}" class="mt-4 space-y-3.5 text-xs">
                    @csrf
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label for="new-rule-type" class="block font-bold text-primary-dark mb-1">Jenis Aturan</label>
                            <select id="new-rule-type" name="rule_type" x-model="newRuleType" required class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2 text-sm">
                                @foreach ($ruleTypes as $rt)
                                    <option value="{{ $rt->value }}">{{ $rt->label() }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label for="new-rule-code" class="block font-bold text-primary-dark mb-1">Kode Unik (opsional)</label>
                            <input id="new-rule-code" type="text" name="code" placeholder="contoh: late_tier_4" class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2 text-sm">
                        </div>
                    </div>

                    <div>
                        <label for="new-rule-name" class="block font-bold text-primary-dark mb-1">Nama Aturan</label>
                        <input id="new-rule-name" type="text" name="name" required placeholder="Contoh: Telat 31-60 Menit" class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2 text-sm">
                    </div>

                    <div x-show="newRuleType !== 'no_clock_out'" class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label for="new-rule-min" class="block font-bold text-primary-dark mb-1">Minimal Telat (menit)</label>
                            <input id="new-rule-min" type="number" name="min_late_minutes" min="1" max="1440" value="1" class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2 text-sm">
                        </div>
                        <div x-show="newRuleType === 'late_tiered'">
                            <label for="new-rule-max" class="block font-bold text-primary-dark mb-1">Maksimal Telat (kosong = tak terbatas)</label>
                            <input id="new-rule-max" type="number" name="max_late_minutes" min="1" max="1440" placeholder="Opsional" class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2 text-sm">
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label for="new-rule-amount" class="block font-bold text-primary-dark mb-1" x-text="newRuleType === 'late_per_minute' ? 'Tarif per Menit (Rp)' : 'Nominal Denda (Rp)'"></label>
                            <input id="new-rule-amount" type="number" name="amount" required min="0" step="500" value="25000" class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2 text-sm">
                        </div>
                        <div x-show="newRuleType === 'late_per_minute'">
                            <label for="new-rule-max-amount" class="block font-bold text-primary-dark mb-1">Batas Maksimal Denda (Rp, opsional)</label>
                            <input id="new-rule-max-amount" type="number" name="max_amount" min="0" step="1000" placeholder="Contoh: 100000" class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2 text-sm">
                        </div>
                    </div>

                    <div>
                        <label for="new-rule-desc" class="block font-bold text-primary-dark mb-1">Deskripsi</label>
                        <textarea id="new-rule-desc" name="description" rows="2" class="w-full rounded-xl bg-surface-muted border border-border px-3 py-2 text-sm"></textarea>
                    </div>

                    <label class="inline-flex items-center gap-2 min-h-[44px] cursor-pointer">
                        <input type="checkbox" name="is_active" value="1" checked class="rounded border-border-strong text-primary">
                        <span class="font-semibold text-primary-dark">Aktifkan aturan ini sekarang</span>
                    </label>

                    <div class="flex justify-end gap-2 pt-2">
                        <button type="button" @click="createRuleModal = false" class="min-h-[44px] rounded-xl bg-surface-muted px-4 py-2.5 font-bold text-ink-muted cursor-pointer">Batal</button>
                        <button type="submit" class="min-h-[44px] rounded-xl bg-primary hover:bg-primary-hover px-5 py-2.5 font-bold text-white cursor-pointer">Simpan Aturan</button>
                    </div>
                </form>
            </div>
        </div>

        {{-- Modal Edit Aturan Denda --}}
        <div
            x-show="editRuleModal"
            x-cloak
            role="dialog"
            aria-modal="true"
            aria-labelledby="edit-rule-title"
            class="fixed inset-0 z-50 flex items-center justify-center bg-primary-dark/55 backdrop-blur-xs p-4"
            @click.self="editRuleModal = false"
        >
            <div class="w-full max-w-lg rounded-2xl bg-surface p-6 shadow-float border border-border max-h-[90vh] overflow-y-auto">
                <h3 id="edit-rule-title" class="text-base font-bold text-primary-dark">Edit Aturan Denda</h3>
                <form method="POST" :action="editRuleAction" class="mt-4 space-y-3.5 text-xs">
                    @csrf
                    @method('PUT')
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label for="edit-rule-type" class="block font-bold text-primary-dark mb-1">Jenis Aturan</label>
                            <select id="edit-rule-type" name="rule_type" x-model="editRuleForm.rule_type" required class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2 text-sm">
                                @foreach ($ruleTypes as $rt)
                                    <option value="{{ $rt->value }}">{{ $rt->label() }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label for="edit-rule-code" class="block font-bold text-primary-dark mb-1">Kode Unik</label>
                            <input id="edit-rule-code" type="text" name="code" x-model="editRuleForm.code" required class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2 text-sm">
                        </div>
                    </div>

                    <div>
                        <label for="edit-rule-name" class="block font-bold text-primary-dark mb-1">Nama Aturan</label>
                        <input id="edit-rule-name" type="text" name="name" x-model="editRuleForm.name" required class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2 text-sm">
                    </div>

                    <div x-show="editRuleForm.rule_type !== 'no_clock_out'" class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label for="edit-rule-min" class="block font-bold text-primary-dark mb-1">Minimal Telat (menit)</label>
                            <input id="edit-rule-min" type="number" name="min_late_minutes" x-model="editRuleForm.min_late_minutes" min="1" max="1440" class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2 text-sm">
                        </div>
                        <div x-show="editRuleForm.rule_type === 'late_tiered'">
                            <label for="edit-rule-max" class="block font-bold text-primary-dark mb-1">Maksimal Telat (menit)</label>
                            <input id="edit-rule-max" type="number" name="max_late_minutes" x-model="editRuleForm.max_late_minutes" min="1" max="1440" class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2 text-sm">
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label for="edit-rule-amount" class="block font-bold text-primary-dark mb-1" x-text="editRuleForm.rule_type === 'late_per_minute' ? 'Tarif per Menit (Rp)' : 'Nominal Denda (Rp)'"></label>
                            <input id="edit-rule-amount" type="number" name="amount" x-model="editRuleForm.amount" required min="0" step="500" class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2 text-sm">
                        </div>
                        <div x-show="editRuleForm.rule_type === 'late_per_minute'">
                            <label for="edit-rule-max-amount" class="block font-bold text-primary-dark mb-1">Batas Maksimal Denda (Rp)</label>
                            <input id="edit-rule-max-amount" type="number" name="max_amount" x-model="editRuleForm.max_amount" min="0" step="1000" class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2 text-sm">
                        </div>
                    </div>

                    <div>
                        <label for="edit-rule-desc" class="block font-bold text-primary-dark mb-1">Deskripsi</label>
                        <textarea id="edit-rule-desc" name="description" x-model="editRuleForm.description" rows="2" class="w-full rounded-xl bg-surface-muted border border-border px-3 py-2 text-sm"></textarea>
                    </div>

                    <label class="inline-flex items-center gap-2 min-h-[44px] cursor-pointer">
                        <input type="checkbox" name="is_active" value="1" x-model="editRuleForm.is_active" class="rounded border-border-strong text-primary">
                        <span class="font-semibold text-primary-dark">Aturan Aktif</span>
                    </label>

                    <div class="flex justify-end gap-2 pt-2">
                        <button type="button" @click="editRuleModal = false" class="min-h-[44px] rounded-xl bg-surface-muted px-4 py-2.5 font-bold text-ink-muted cursor-pointer">Batal</button>
                        <button type="submit" class="min-h-[44px] rounded-xl bg-primary hover:bg-primary-hover px-5 py-2.5 font-bold text-white cursor-pointer">Simpan Perubahan</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</x-layouts.app>
