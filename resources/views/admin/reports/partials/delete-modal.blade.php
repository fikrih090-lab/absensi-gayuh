<div
    x-show="deleteOpen"
    x-cloak
    role="dialog"
    aria-modal="true"
    aria-labelledby="delete-report-record-title"
    class="fixed inset-0 z-50 flex items-center justify-center bg-primary-dark/60 p-4"
    @click.self="deleteOpen = false">
    <div class="w-full max-w-md rounded-2xl bg-surface p-5 sm:p-6 shadow-float border border-border">
        <div class="flex items-start justify-between gap-3">
            <div>
                <h3 id="delete-report-record-title" class="text-base font-bold text-danger">Hapus Data Rekap Absensi</h3>
                <p class="text-xs text-ink-muted mt-0.5">Tindakan ini akan menghapus catatan masuk, absen pulang terkait, log percobaan masuk, dan denda terkait secara permanen.</p>
            </div>
            <button
                type="button"
                @click="deleteOpen = false"
                aria-label="Tutup dialog hapus satuan"
                class="flex h-11 w-11 items-center justify-center rounded-xl text-ink-muted hover:bg-surface-muted transition cursor-pointer shrink-0">
                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                    <path d="M18 6 6 18M6 6l12 12" />
                </svg>
            </button>
        </div>

        <div class="mt-4 rounded-xl bg-danger-soft/70 border border-danger/25 p-3.5 text-xs space-y-1">
            <p class="font-bold text-primary-dark" x-text="deleteTarget.employeeName"></p>
            <p class="text-ink-muted">
                Tanggal: <strong class="text-ink" x-text="deleteTarget.workDateLabel"></strong> &middot;
                Shift: <strong class="text-ink" x-text="deleteTarget.shiftName"></strong>
            </p>
            <p class="text-ink-muted tabular-nums">
                Masuk: <strong class="text-ink" x-text="deleteTarget.clockInLabel"></strong> &middot;
                Pulang: <strong class="text-ink" x-text="deleteTarget.clockOutLabel"></strong>
            </p>
        </div>

        <form method="POST" :action="deleteTarget.deleteUrl" class="mt-5 flex items-center justify-end gap-2">
            @csrf
            @method('DELETE')
            <input type="hidden" name="filter_start_date" value="{{ $filters['start_date'] }}">
            <input type="hidden" name="filter_end_date" value="{{ $filters['end_date'] }}">
            <input type="hidden" name="filter_division" value="{{ $filters['division'] }}">
            <input type="hidden" name="filter_user_id" value="{{ $filters['user_id'] }}">
            <input type="hidden" name="filter_condition" value="{{ $filters['condition'] }}">

            <button
                type="button"
                @click="deleteOpen = false"
                class="min-h-[44px] rounded-xl bg-surface-muted hover:bg-border/60 border border-border px-4 py-2 text-xs font-bold text-ink transition cursor-pointer">
                Batal
            </button>
            <button
                type="submit"
                class="min-h-[44px] rounded-xl bg-danger hover:opacity-90 px-4 py-2 text-xs font-bold text-white transition cursor-pointer">
                Hapus Permanen
            </button>
        </form>
    </div>
</div>
