<x-layouts.app title="Denda &amp; Pelanggaran">
    <div
        x-data="{
            activeTab: @js($activeTab),
            waiveModal: false,
            waiveAction: '',
            waiveEmployeeName: '',
            waiveAmount: '',
            waiveLeaveDays: 0,
            waiveReason: '',
            deductLeaveModal: false,
            deductLeaveAction: '',
            deductEmployeeName: '',
            deductCurrentAmount: '',
            deductLeaveDays: 1,
            deductClearMonetary: true,
            deductNotes: '',
            createRuleModal: false,
            editRuleModal: false,
            editRuleAction: '',
            newRuleType: 'late_tiered',
            newSanctionMode: 'monetary',
            newLeaveDeductionDays: 1,
            editRuleForm: {
                code: '',
                rule_type: 'late_tiered',
                sanction_mode: 'monetary',
                name: '',
                description: '',
                min_late_minutes: 1,
                max_late_minutes: '',
                amount: 15000,
                max_amount: '',
                leave_deduction_days: 0,
                is_active: true
            },
            openWaive(item, actionUrl) {
                this.waiveAction = actionUrl;
                this.waiveEmployeeName = item.employee_name;
                this.waiveAmount = item.amount;
                this.waiveLeaveDays = Number(item.leave_deduction_days || 0);
                this.waiveReason = '';
                this.waiveModal = true;
            },
            openDeductLeave(item, actionUrl) {
                this.deductLeaveAction = actionUrl;
                this.deductEmployeeName = item.employee_name;
                this.deductCurrentAmount = item.amount;
                this.deductLeaveDays = 1;
                this.deductClearMonetary = true;
                this.deductNotes = '';
                this.deductLeaveModal = true;
            },
            openEditRule(rule, actionUrl) {
                this.editRuleAction = actionUrl;
                this.editRuleForm = {
                    code: rule.code,
                    rule_type: rule.rule_type,
                    sanction_mode: rule.sanction_mode || 'monetary',
                    name: rule.name,
                    description: rule.description || '',
                    min_late_minutes: rule.min_late_minutes ?? '',
                    max_late_minutes: rule.max_late_minutes ?? '',
                    amount: Number(rule.amount),
                    max_amount: rule.max_amount !== null ? Number(rule.max_amount) : '',
                    leave_deduction_days: Number(rule.leave_deduction_days || 0),
                    is_active: Boolean(rule.is_active)
                };
                this.editRuleModal = true;
            }
        }"
        @keydown.escape.window="waiveModal = false; deductLeaveModal = false; createRuleModal = false; editRuleModal = false"
        class="space-y-6"
    >
        <div class="grid grid-cols-2 lg:grid-cols-6 gap-3 sm:gap-4">
            <div class="col-span-2 lg:col-span-2 rounded-2xl bg-primary p-4 sm:p-5 text-white border border-primary-dark/20">
                <p class="text-xs font-semibold text-white/80">Total Denda Aktif ({{ $selectedMonth->translatedFormat('M Y') }})</p>
                <p class="mt-1.5 text-2xl sm:text-3xl font-bold text-accent tabular-nums">{{ $stats['formatted_active_amount'] }}</p>
            </div>
            <div class="rounded-2xl bg-surface p-4 shadow-card border border-border">
                <p class="text-xs font-semibold text-ink-muted">Potong Cuti</p>
                <p class="mt-1.5 text-2xl font-bold text-accent-strong tabular-nums">{{ $stats['active_leave_deduction_days'] }} <span class="text-xs font-medium text-ink-muted">hari</span></p>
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

        @include('admin.penalties.partials.penalties-table')
        @include('admin.penalties.partials.rules-grid')
        @include('admin.penalties.partials.modals')
    </div>
</x-layouts.app>
