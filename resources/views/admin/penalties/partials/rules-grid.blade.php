<div x-show="activeTab === 'rules'" x-cloak class="space-y-4">
    <div class="rounded-2xl bg-surface p-5 border border-border flex flex-wrap items-center justify-between gap-4">
        <div>
            <h2 class="text-base font-bold text-primary-dark">Master Aturan Denda (penalty_rules)</h2>
            <p class="text-xs text-ink-muted mt-0.5">Aturan denda aktif berlaku merata untuk semua divisi berdasarkan catatan absen masuk terakhir yang melewati batas toleransi shift (absen lebih awal atau tepat waktu tidak dikenakan denda). Skema Telat Berjenjang diprioritaskan; jika tidak ada tier yang cocok, skema Telat Per Menit aktif akan dipakai.</p>
        </div>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
        @forelse ($rules as $rule)
            @php
                $deleteRulePrompt = "Hapus aturan denda {$rule->name}?";
                $rulePayload = [
                    'code' => $rule->code,
                    'rule_type' => $rule->rule_type->value,
                    'sanction_mode' => $rule->sanctionMode(),
                    'name' => $rule->name,
                    'description' => $rule->description,
                    'min_late_minutes' => $rule->min_late_minutes,
                    'max_late_minutes' => $rule->max_late_minutes,
                    'amount' => $rule->amount,
                    'max_amount' => $rule->max_amount,
                    'leave_deduction_days' => (int) $rule->leave_deduction_days,
                    'is_active' => $rule->is_active,
                ];
            @endphp
            <div class="rounded-2xl bg-surface p-5 border border-border flex flex-col justify-between gap-4">
                <div class="space-y-2.5">
                    <div class="flex items-start justify-between gap-2">
                        <div>
                            <div class="flex flex-wrap items-center gap-1.5">
                                <span class="inline-flex rounded-md bg-primary-soft px-2 py-0.5 text-[11px] font-bold text-primary-dark">
                                    {{ $rule->rule_type->label() }}
                                </span>
                                @if ($rule->deductsLeave())
                                    <span class="inline-flex rounded-md bg-accent-soft px-2 py-0.5 text-[11px] font-bold text-accent-strong">
                                        Potong Cuti {{ $rule->leave_deduction_days }} Hari
                                    </span>
                                @endif
                            </div>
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
                            <span class="block text-[11px] font-semibold text-accent-strong">Bentuk Sanksi</span>
                            <span class="font-bold text-primary-dark">
                                {{ $rule->formattedSanction() }}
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
            <div class="md:col-span-2 rounded-2xl bg-surface p-10 text-center border border-border space-y-3">
                <p class="text-sm font-bold text-primary-dark">Belum ada aturan denda terdaftar.</p>
                <p class="text-xs text-ink-muted">Tambahkan aturan keterlambatan, potong cuti, atau tidak absen pulang agar perhitungan sanksi berjalan otomatis.</p>
                <button
                    type="button"
                    @click="createRuleModal = true"
                    class="inline-flex items-center justify-center min-h-[44px] rounded-xl bg-primary hover:bg-primary-hover px-4 py-2 text-xs font-bold text-white transition cursor-pointer"
                >
                    + Tambah Aturan Pertama
                </button>
            </div>
        @endforelse
    </div>
</div>
