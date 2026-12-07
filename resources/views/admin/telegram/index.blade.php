<x-layouts.app title="Notifikasi Telegram per Divisi">
    <div
        x-data="{
            createModal: false,
            editModal: false,
            editAction: '',
            editForm: {
                id: null,
                name: '',
                telegram_chat_id: '',
                telegram_message_thread_id: '',
                is_active: true,
                divisions: []
            },
            openEdit(group, actionUrl) {
                this.editAction = actionUrl;
                this.editForm = {
                    id: Number(group.id),
                    name: group.name,
                    telegram_chat_id: group.telegram_chat_id,
                    telegram_message_thread_id: group.telegram_message_thread_id || '',
                    is_active: Boolean(group.is_active),
                    divisions: Array.isArray(group.divisions) ? [...group.divisions] : []
                };
                this.editModal = true;
            }
        }"
        @keydown.escape.window="createModal = false; editModal = false"
        class="space-y-6"
    >
        <div class="rounded-2xl bg-surface p-5 sm:p-6 border border-border space-y-4">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div class="space-y-1 max-w-2xl">
                    <div class="flex flex-wrap items-center gap-2">
                        <h2 class="text-base font-bold text-primary-dark">Manajemen Grup Telegram per Divisi</h2>
                        @if ($botConfigured)
                            <span class="inline-flex items-center rounded-full bg-success-soft px-2.5 py-0.5 text-[11px] font-bold text-success">
                                Bot Telegram Aktif
                            </span>
                        @else
                            <span class="inline-flex items-center rounded-full bg-warning-soft px-2.5 py-0.5 text-[11px] font-bold text-warning">
                                Bot Belum Aktif (.env)
                            </span>
                        @endif
                    </div>
                    <p class="text-xs text-ink-muted leading-relaxed">
                        Kelola daftar grup Telegram beserta divisi karyawan yang terhubung. Satu grup dapat menerima notifikasi absen masuk dan pulang dari satu atau beberapa divisi sekaligus.
                    </p>
                </div>

                <button
                    type="button"
                    @click="createModal = true"
                    class="inline-flex items-center justify-center gap-1.5 min-h-[44px] rounded-xl bg-primary hover:bg-primary-hover px-4 py-2.5 text-xs font-bold text-white transition cursor-pointer shrink-0"
                >
                    <span>+ Tambah Grup Telegram</span>
                </button>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 text-xs">
                <div class="rounded-xl bg-surface-muted border border-border px-3.5 py-2.5">
                    <span class="block text-[11px] font-semibold text-ink-muted">Grup Cadangan (.env)</span>
                    <span class="mt-0.5 block font-bold text-primary-dark tabular-nums truncate">
                        {{ $defaultChatId ?? 'Belum diatur' }}
                        @if ($defaultThreadId)
                            <span class="text-ink-muted font-medium">(Topic #{{ $defaultThreadId }})</span>
                        @endif
                    </span>
                </div>
                <div class="rounded-xl bg-surface-muted border border-border px-3.5 py-2.5">
                    <span class="block text-[11px] font-semibold text-ink-muted">Mode Pengiriman</span>
                    <span class="mt-0.5 block font-bold text-primary-dark">
                        {{ $useQueue ? 'Antrean Queue (Asinkron)' : 'Setelah Respons (Non-Blocking)' }}
                    </span>
                </div>
                <div class="rounded-xl bg-surface-muted border border-border px-3.5 py-2.5">
                    <span class="block text-[11px] font-semibold text-ink-muted">Cakupan Divisi</span>
                    <span class="mt-0.5 block font-bold text-primary-dark tabular-nums">
                        {{ $groups->count() }} grup &middot; {{ $availableDivisions->count() - $unmappedDivisions->count() }}/{{ $availableDivisions->count() }} divisi terhubung
                    </span>
                </div>
            </div>

            @if (! $botConfigured)
                <div role="status" class="rounded-xl bg-warning-soft border border-warning/30 px-4 py-3 text-xs font-semibold text-warning">
                    Isi <code class="font-bold">TELEGRAM_ENABLED=true</code> dan <code class="font-bold">TELEGRAM_BOT_TOKEN</code> pada file <code class="font-bold">.env</code> server agar bot dapat mengirim notifikasi dan pesan uji.
                </div>
            @endif
        </div>

        @if ($errors->any())
            <div role="alert" class="rounded-xl bg-danger-soft border border-danger/25 px-4 py-3 text-xs text-danger space-y-1">
                @foreach ($errors->all() as $error)
                    <p class="font-semibold">{{ $error }}</p>
                @endforeach
            </div>
        @endif

        @if ($unmappedDivisions->isNotEmpty())
            <div class="rounded-2xl bg-surface p-4 sm:p-5 border border-border space-y-2">
                <p class="text-xs font-bold text-primary-dark">
                    Divisi Karyawan Belum Terhubung ke Grup Khusus ({{ $unmappedDivisions->count() }})
                </p>
                <p class="text-xs text-ink-muted">
                    @if ($defaultChatId)
                        Notifikasi absensi divisi di bawah ini sementara dikirim ke grup cadangan <code class="font-semibold text-primary-dark">{{ $defaultChatId }}</code>.
                    @else
                        Notifikasi absensi divisi di bawah ini dilewati sementara hingga dihubungkan ke grup Telegram atau <code class="font-semibold text-primary-dark">TELEGRAM_CHAT_ID</code> cadangan diisi.
                    @endif
                </p>
                <div class="flex flex-wrap gap-1.5 pt-1">
                    @foreach ($unmappedDivisions as $div)
                        <span class="inline-flex items-center gap-1 rounded-lg bg-surface-muted border border-border px-2.5 py-1 text-xs font-semibold text-primary-dark">
                            <span>{{ $div['name'] }}</span>
                            <span class="text-[11px] text-ink-muted tabular-nums">({{ $div['employee_count'] }})</span>
                        </span>
                    @endforeach
                </div>
            </div>
        @endif

        <div class="rounded-2xl bg-surface border border-border overflow-hidden">
            @if ($groups->isEmpty())
                <div class="p-10 text-center space-y-3">
                    <p class="text-sm font-bold text-primary-dark">Belum ada konfigurasi grup Telegram khusus divisi.</p>
                    <p class="text-xs text-ink-muted max-w-md mx-auto leading-relaxed">
                        Tambahkan grup Telegram dan pilih satu atau beberapa divisi karyawan agar notifikasi absen masuk dan pulang dikirim langsung ke grup tujuan.
                    </p>
                    <button
                        type="button"
                        @click="createModal = true"
                        class="inline-flex items-center justify-center min-h-[44px] rounded-xl bg-primary hover:bg-primary-hover px-4 py-2.5 text-xs font-bold text-white transition cursor-pointer"
                    >
                        + Tambah Grup Pertama
                    </button>
                </div>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead class="bg-surface-muted text-xs font-semibold text-ink-muted">
                            <tr>
                                <th class="px-5 py-3.5 font-bold">Nama Grup &amp; Status</th>
                                <th class="px-4 py-3.5 font-bold">Chat ID &amp; Topic</th>
                                <th class="px-4 py-3.5 font-bold">Divisi Terhubung</th>
                                <th class="px-5 py-3.5 font-bold text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-border">
                            @foreach ($groups as $group)
                                @php
                                    $divisionNames = $group->divisionNames();
                                    $coveredEmployees = $group->divisions->sum(
                                        fn ($d): int => (int) ($employeeCountMap[$d->division_key] ?? 0)
                                    );
                                    $editPayload = [
                                        'id' => $group->id,
                                        'name' => $group->name,
                                        'telegram_chat_id' => $group->telegram_chat_id,
                                        'telegram_message_thread_id' => $group->telegram_message_thread_id,
                                        'is_active' => $group->is_active,
                                        'divisions' => $divisionNames,
                                    ];
                                    $deletePrompt = "Yakin ingin menghapus grup Telegram {$group->name}?";
                                @endphp
                                <tr class="hover:bg-surface-subtle transition align-top">
                                    <td class="px-5 py-4">
                                        <p class="font-bold text-primary-dark">{{ $group->name }}</p>
                                        <div class="mt-1.5 flex flex-wrap items-center gap-1.5">
                                            <span @class([
                                                'inline-flex rounded-full px-2.5 py-0.5 text-[11px] font-bold',
                                                'bg-success-soft text-success' => $group->is_active,
                                                'bg-danger-soft text-danger' => ! $group->is_active,
                                            ])>
                                                {{ $group->is_active ? 'Aktif' : 'Nonaktif (Fallback)' }}
                                            </span>
                                            <span class="text-[11px] font-medium text-ink-muted tabular-nums">
                                                {{ $coveredEmployees }} akun tercakup
                                            </span>
                                        </div>
                                    </td>
                                    <td class="px-4 py-4 text-xs tabular-nums">
                                        <p class="font-bold text-primary-dark">{{ $group->telegram_chat_id }}</p>
                                        <p class="text-ink-muted mt-0.5">
                                            {{ $group->telegram_message_thread_id ? 'Topic #' . $group->telegram_message_thread_id : 'Grup biasa (tanpa topic)' }}
                                        </p>
                                    </td>
                                    <td class="px-4 py-4">
                                        <div class="flex flex-wrap gap-1.5">
                                            @forelse ($divisionNames as $divName)
                                                <span class="inline-flex rounded-md bg-primary-soft px-2.5 py-1 text-xs font-bold text-primary-dark">
                                                    {{ $divName }}
                                                </span>
                                            @empty
                                                <span class="text-xs text-ink-muted">Belum ada divisi</span>
                                            @endforelse
                                        </div>
                                    </td>
                                    <td class="px-5 py-4 text-right whitespace-nowrap">
                                        <div class="inline-flex flex-wrap items-center justify-end gap-2">
                                            <form
                                                method="POST"
                                                action="{{ route('admin.telegram.test', $group) }}"
                                                class="inline"
                                                x-data="{ sending: false }"
                                                @submit="sending = true"
                                            >
                                                @csrf
                                                <button
                                                    type="submit"
                                                    :disabled="sending"
                                                    class="inline-flex items-center gap-1.5 min-h-[44px] rounded-xl bg-accent hover:bg-accent-hover disabled:opacity-60 disabled:cursor-wait px-3.5 py-2 text-xs font-bold text-primary-dark transition cursor-pointer"
                                                >
                                                    <x-nav-icon name="send" class="h-3.5 w-3.5" aria-hidden="true" />
                                                    <span x-text="sending ? 'Mengirim...' : 'Test Kirim'">Test Kirim</span>
                                                </button>
                                            </form>
                                            <button
                                                type="button"
                                                @click="openEdit(@js($editPayload), '{{ route('admin.telegram.update', $group) }}')"
                                                class="min-h-[44px] rounded-xl bg-primary-soft hover:bg-primary hover:text-white px-3.5 py-2 text-xs font-bold text-primary-dark transition cursor-pointer"
                                            >
                                                Edit
                                            </button>
                                            <form
                                                method="POST"
                                                action="{{ route('admin.telegram.destroy', $group) }}"
                                                class="inline"
                                                x-on:submit="if (!window.confirm(@js($deletePrompt))) $event.preventDefault()"
                                            >
                                                @csrf
                                                @method('DELETE')
                                                <button
                                                    type="submit"
                                                    class="min-h-[44px] rounded-xl bg-danger-soft hover:bg-danger hover:text-white px-3.5 py-2 text-xs font-bold text-danger transition cursor-pointer"
                                                >
                                                    Hapus
                                                </button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        <div
            x-show="createModal"
            x-cloak
            role="dialog"
            aria-modal="true"
            aria-labelledby="create-tg-group-title"
            class="fixed inset-0 z-50 flex items-center justify-center bg-primary-dark/60 p-4"
            @click.self="createModal = false"
        >
            <div class="w-full max-w-lg rounded-2xl bg-surface p-6 shadow-float border border-border max-h-[90vh] overflow-y-auto">
                <h3 id="create-tg-group-title" class="text-base font-bold text-primary-dark">Tambah Grup Telegram</h3>
                <p class="text-xs text-ink-muted mt-0.5">Hubungkan satu atau beberapa divisi karyawan ke satu grup Telegram tujuan.</p>

                <form method="POST" action="{{ route('admin.telegram.store') }}" x-data="{ submitting: false }" @submit="submitting = true" class="mt-4 space-y-4 text-xs">
                    @csrf
                    <div>
                        <label for="create-tg-name" class="block font-bold text-primary-dark mb-1">Nama / Label Grup</label>
                        <input
                            id="create-tg-name"
                            type="text"
                            name="name"
                            required
                            placeholder="Contoh: Grup Operasional NOC & Helpdesk"
                            class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3.5 py-2.5 text-sm text-ink placeholder:text-ink-subtle"
                        >
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label for="create-tg-chat" class="block font-bold text-primary-dark mb-1">Chat ID Grup Telegram</label>
                            <input
                                id="create-tg-chat"
                                type="text"
                                name="telegram_chat_id"
                                required
                                placeholder="-1001234567890"
                                class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3.5 py-2.5 text-sm text-ink placeholder:text-ink-subtle tabular-nums"
                            >
                        </div>
                        <div>
                            <label for="create-tg-thread" class="block font-bold text-primary-dark mb-1">Topic / Thread ID (Opsional)</label>
                            <input
                                id="create-tg-thread"
                                type="text"
                                name="telegram_message_thread_id"
                                inputmode="numeric"
                                placeholder="Kosongkan jika grup biasa"
                                class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3.5 py-2.5 text-sm text-ink placeholder:text-ink-subtle tabular-nums"
                            >
                        </div>
                    </div>

                    <div>
                        <span class="block font-bold text-primary-dark mb-1.5">Pilih Divisi Terhubung (dari Data Karyawan)</span>
                        @if ($availableDivisions->isEmpty())
                            <p class="rounded-xl bg-surface-muted border border-border px-3.5 py-3 text-xs text-ink-muted">
                                Belum ada data divisi pada tabel karyawan. Tambahkan karyawan terlebih dahulu.
                            </p>
                        @else
                            <div class="max-h-52 overflow-y-auto rounded-xl bg-surface-muted border border-border p-2.5 space-y-1.5">
                                @foreach ($availableDivisions as $div)
                                    @php $isTaken = $div['assigned_group_id'] !== null; @endphp
                                    <label @class([
                                        'flex items-center justify-between gap-2 rounded-lg px-3 py-2 min-h-[44px] border transition',
                                        'bg-surface border-border cursor-pointer hover:bg-primary-soft/50' => ! $isTaken,
                                        'bg-surface-subtle border-border/60 opacity-65 cursor-not-allowed' => $isTaken,
                                    ])>
                                        <span class="inline-flex items-center gap-2.5 min-w-0">
                                            <input
                                                type="checkbox"
                                                name="divisions[]"
                                                value="{{ $div['name'] }}"
                                                @disabled($isTaken)
                                                class="h-4 w-4 rounded border-border-strong text-primary shrink-0"
                                            >
                                            <span class="font-semibold text-primary-dark truncate">{{ $div['name'] }}</span>
                                            <span class="text-[11px] text-ink-muted tabular-nums shrink-0">({{ $div['employee_count'] }} akun)</span>
                                        </span>
                                        @if ($isTaken)
                                            <span class="rounded-md bg-warning-soft px-2 py-0.5 text-[10px] font-bold text-warning shrink-0">
                                                Terpakai: {{ $div['assigned_group_name'] }}
                                            </span>
                                        @endif
                                    </label>
                                @endforeach
                            </div>
                        @endif
                    </div>

                    <label class="inline-flex items-center gap-2 min-h-[44px] cursor-pointer select-none">
                        <input type="hidden" name="is_active" value="0">
                        <input type="checkbox" name="is_active" value="1" checked class="h-4 w-4 rounded border-border-strong text-primary">
                        <span class="font-semibold text-primary-dark">Aktifkan routing notifikasi untuk grup ini</span>
                    </label>

                    <div class="flex justify-end gap-2 pt-2">
                        <button type="button" @click="createModal = false" class="min-h-[44px] rounded-xl bg-surface-muted px-4 py-2.5 font-bold text-ink-muted cursor-pointer">Batal</button>
                        <button type="submit" :disabled="submitting" class="min-h-[44px] rounded-xl bg-primary hover:bg-primary-hover disabled:opacity-60 px-5 py-2.5 font-bold text-white cursor-pointer">
                            <span x-text="submitting ? 'Menyimpan...' : 'Simpan Grup'">Simpan Grup</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <div
            x-show="editModal"
            x-cloak
            role="dialog"
            aria-modal="true"
            aria-labelledby="edit-tg-group-title"
            class="fixed inset-0 z-50 flex items-center justify-center bg-primary-dark/60 p-4"
            @click.self="editModal = false"
        >
            <div class="w-full max-w-lg rounded-2xl bg-surface p-6 shadow-float border border-border max-h-[90vh] overflow-y-auto">
                <h3 id="edit-tg-group-title" class="text-base font-bold text-primary-dark">Edit Grup Telegram</h3>
                <p class="text-xs text-ink-muted mt-0.5">Perbarui nama grup, Chat ID, status aktif, atau daftar divisi yang terhubung.</p>

                <form method="POST" :action="editAction" x-data="{ submitting: false }" @submit="submitting = true" class="mt-4 space-y-4 text-xs">
                    @csrf
                    @method('PUT')

                    <div>
                        <label for="edit-tg-name" class="block font-bold text-primary-dark mb-1">Nama / Label Grup</label>
                        <input
                            id="edit-tg-name"
                            type="text"
                            name="name"
                            x-model="editForm.name"
                            required
                            class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3.5 py-2.5 text-sm text-ink"
                        >
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label for="edit-tg-chat" class="block font-bold text-primary-dark mb-1">Chat ID Grup Telegram</label>
                            <input
                                id="edit-tg-chat"
                                type="text"
                                name="telegram_chat_id"
                                x-model="editForm.telegram_chat_id"
                                required
                                class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3.5 py-2.5 text-sm text-ink tabular-nums"
                            >
                        </div>
                        <div>
                            <label for="edit-tg-thread" class="block font-bold text-primary-dark mb-1">Topic / Thread ID (Opsional)</label>
                            <input
                                id="edit-tg-thread"
                                type="text"
                                name="telegram_message_thread_id"
                                x-model="editForm.telegram_message_thread_id"
                                inputmode="numeric"
                                placeholder="Kosongkan jika grup biasa"
                                class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3.5 py-2.5 text-sm text-ink tabular-nums"
                            >
                        </div>
                    </div>

                    <div>
                        <span class="block font-bold text-primary-dark mb-1.5">Pilih Divisi Terhubung</span>
                        <div class="max-h-52 overflow-y-auto rounded-xl bg-surface-muted border border-border p-2.5 space-y-1.5">
                            @foreach ($availableDivisions as $div)
                                @php
                                    $ownerGroupId = $div['assigned_group_id'];
                                    $ownerGroupName = $div['assigned_group_name'];
                                @endphp
                                <label
                                    :class="({{ $ownerGroupId ? 'true' : 'false' }} && Number({{ $ownerGroupId ?? 0 }}) !== Number(editForm.id))
                                        ? 'bg-surface-subtle border-border/60 opacity-65 cursor-not-allowed'
                                        : 'bg-surface border-border cursor-pointer hover:bg-primary-soft/50'"
                                    class="flex items-center justify-between gap-2 rounded-lg px-3 py-2 min-h-[44px] border transition"
                                >
                                    <span class="inline-flex items-center gap-2.5 min-w-0">
                                        <input
                                            type="checkbox"
                                            name="divisions[]"
                                            value="{{ $div['name'] }}"
                                            x-model="editForm.divisions"
                                            :disabled="{{ $ownerGroupId ? 'true' : 'false' }} && Number({{ $ownerGroupId ?? 0 }}) !== Number(editForm.id)"
                                            class="h-4 w-4 rounded border-border-strong text-primary shrink-0"
                                        >
                                        <span class="font-semibold text-primary-dark truncate">{{ $div['name'] }}</span>
                                        <span class="text-[11px] text-ink-muted tabular-nums shrink-0">({{ $div['employee_count'] }} akun)</span>
                                    </span>
                                    @if ($ownerGroupId !== null)
                                        <span
                                            x-show="Number({{ $ownerGroupId }}) !== Number(editForm.id)"
                                            class="rounded-md bg-warning-soft px-2 py-0.5 text-[10px] font-bold text-warning shrink-0"
                                        >
                                            Terpakai: {{ $ownerGroupName }}
                                        </span>
                                    @endif
                                </label>
                            @endforeach
                        </div>
                    </div>

                    <label class="inline-flex items-center gap-2 min-h-[44px] cursor-pointer select-none">
                        <input type="hidden" name="is_active" value="0">
                        <input type="checkbox" name="is_active" value="1" x-model="editForm.is_active" class="h-4 w-4 rounded border-border-strong text-primary">
                        <span class="font-semibold text-primary-dark">Aktifkan routing notifikasi untuk grup ini</span>
                    </label>

                    <div class="flex justify-end gap-2 pt-2">
                        <button type="button" @click="editModal = false" class="min-h-[44px] rounded-xl bg-surface-muted px-4 py-2.5 font-bold text-ink-muted cursor-pointer">Batal</button>
                        <button type="submit" :disabled="submitting" class="min-h-[44px] rounded-xl bg-primary hover:bg-primary-hover disabled:opacity-60 px-5 py-2.5 font-bold text-white cursor-pointer">
                            <span x-text="submitting ? 'Menyimpan...' : 'Simpan Perubahan'">Simpan Perubahan</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</x-layouts.app>
