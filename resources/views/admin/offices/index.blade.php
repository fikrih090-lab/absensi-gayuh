<x-layouts.app title="Lokasi Kantor & Geofence">
    <div
        x-data="{
            createModal: false,
            editModal: false,
            editAction: '',
            editForm: { name: '', address: '', latitude: '', longitude: '', radius_meters: 100, is_active: true },
            openEdit(office, actionUrl) {
                this.editAction = actionUrl;
                this.editForm = {
                    name: office.name,
                    address: office.address,
                    latitude: office.latitude,
                    longitude: office.longitude,
                    radius_meters: office.radius_meters,
                    is_active: Boolean(office.is_active),
                };
                this.editModal = true;
            }
        }"
        @keydown.escape.window="createModal = false; editModal = false"
        class="space-y-6">
        <div class="rounded-2xl bg-surface p-5 border border-border flex flex-wrap items-center justify-between gap-4">
            <div>
                <h2 class="text-base font-bold text-primary-dark">Daftar Titik Lokasi &amp; Radius Geofencing</h2>
                <p class="text-xs text-ink-muted mt-0.5">Koordinat ini menjadi acuan validasi jarak Haversine saat karyawan absen.</p>
            </div>
            <button
                type="button"
                @click="createModal = true"
                class="min-h-[44px] rounded-xl bg-primary hover:bg-primary-hover px-4 py-2.5 text-xs font-bold text-white transition cursor-pointer">
                + Tambah Lokasi Kantor
            </button>
        </div>

        @if ($errors->any())
        <div role="alert" class="rounded-xl bg-danger-soft border border-danger/25 px-4 py-3 text-xs font-semibold text-danger">
            {{ $errors->first() }}
        </div>
        @endif

        <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
            @foreach ($offices as $office)
            @php $deleteOfficePrompt = "Hapus lokasi {$office->name}?"; @endphp
            <div class="rounded-2xl bg-surface p-5 border border-border flex flex-col justify-between gap-4">
                <div class="space-y-2">
                    <div class="flex items-start justify-between gap-2">
                        <div>
                            <h3 class="text-base font-bold text-primary-dark">{{ $office->name }}</h3>
                            <p class="text-xs text-ink-muted mt-0.5 leading-relaxed">{{ $office->address }}</p>
                        </div>
                        <span @class([ 'rounded-full px-2.5 py-1 text-[11px] font-bold shrink-0' , 'bg-success-soft text-success'=> $office->is_active,
                            'bg-danger-soft text-danger' => ! $office->is_active,
                            ])>
                            {{ $office->is_active ? 'Aktif' : 'Nonaktif' }}
                        </span>
                    </div>

                    <div class="grid grid-cols-3 gap-2 pt-2 text-xs tabular-nums">
                        <div class="rounded-xl bg-surface-muted p-2.5">
                            <span class="block text-[11px] text-ink-muted">Latitude</span>
                            <span class="font-bold text-primary-dark">{{ $office->latitude }}</span>
                        </div>
                        <div class="rounded-xl bg-surface-muted p-2.5">
                            <span class="block text-[11px] text-ink-muted">Longitude</span>
                            <span class="font-bold text-primary-dark">{{ $office->longitude }}</span>
                        </div>
                        <div class="rounded-xl bg-accent-soft p-2.5">
                            <span class="block text-[11px] font-semibold text-accent-strong">Radius</span>
                            <span class="font-bold text-primary-dark">{{ $office->radius_meters }} meter</span>
                        </div>
                    </div>
                </div>

                <div class="flex flex-wrap items-center justify-between gap-2 pt-3 border-t border-border text-xs">
                    <div class="flex items-center gap-3">
                        <span class="font-medium text-ink-muted">
                            {{ $office->users_count }} utama
                            @if (($office->secondary_users_count ?? 0) > 0)
                                &middot; {{ $office->secondary_users_count }} lokasi 2
                            @endif
                        </span>
                        <a
                            href="https://www.google.com/maps?q={{ $office->latitude }},{{ $office->longitude }}"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="font-bold text-primary-dark hover:text-accent-strong underline underline-offset-2">
                            Lihat Peta
                        </a>
                    </div>

                    <div class="flex items-center gap-2">
                        <button
                            type="button"
                            @click="openEdit(@js($office), '{{ route('admin.offices.update', $office) }}')"
                            class="min-h-[44px] rounded-xl bg-primary-soft hover:bg-primary hover:text-white px-3.5 py-2 font-bold text-primary-dark transition cursor-pointer">
                            Edit
                        </button>
                        <form
                            method="POST"
                            action="{{ route('admin.offices.destroy', $office) }}"
                            x-on:submit="if (!window.confirm(@js($deleteOfficePrompt))) $event.preventDefault()">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="min-h-[44px] rounded-xl bg-danger-soft hover:bg-danger hover:text-white px-3.5 py-2 font-bold text-danger transition cursor-pointer">
                                Hapus
                            </button>
                        </form>
                    </div>
                </div>
            </div>
            @endforeach
        </div>

        <div x-show="createModal" x-cloak role="dialog" aria-modal="true" aria-labelledby="create-office-title" class="fixed inset-0 z-50 flex items-center justify-center bg-primary-dark/55 p-4" @click.self="createModal = false">
            <div class="w-full max-w-lg rounded-2xl bg-surface p-6 shadow-float border border-border">
                <h3 id="create-office-title" class="text-base font-bold text-primary-dark">Tambah Lokasi Kantor</h3>
                <form method="POST" action="{{ route('admin.offices.store') }}" class="mt-4 space-y-3.5 text-xs">
                    @csrf
                    <div>
                        <label for="new-office-name" class="block font-bold text-primary-dark mb-1">Nama Lokasi</label>
                        <input id="new-office-name" type="text" name="name" required placeholder="Kantor Cabang Surabaya" class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2.5 text-sm">
                    </div>
                    <div>
                        <label for="new-office-addr" class="block font-bold text-primary-dark mb-1">Alamat Lengkap</label>
                        <textarea id="new-office-addr" name="address" rows="2" required class="w-full rounded-xl bg-surface-muted border border-border px-3 py-2.5 text-sm"></textarea>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                        <div>
                            <label for="new-office-lat" class="block font-bold text-primary-dark mb-1">Latitude</label>
                            <input id="new-office-lat" type="number" step="0.00000001" name="latitude" required placeholder="-6.18648600" class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2.5 text-sm">
                        </div>
                        <div>
                            <label for="new-office-lng" class="block font-bold text-primary-dark mb-1">Longitude</label>
                            <input id="new-office-lng" type="number" step="0.00000001" name="longitude" required placeholder="106.82299500" class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2.5 text-sm">
                        </div>
                        <div>
                            <label for="new-office-rad" class="block font-bold text-primary-dark mb-1">Radius (meter)</label>
                            <input id="new-office-rad" type="number" name="radius_meters" required min="10" max="50000" value="100" class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2.5 text-sm">
                        </div>
                    </div>
                    <label class="inline-flex items-center gap-2 min-h-[44px] cursor-pointer">
                        <input type="checkbox" name="is_active" value="1" checked class="rounded border-border-strong text-primary">
                        <span class="font-semibold text-primary-dark">Lokasi Aktif</span>
                    </label>
                    <div class="flex justify-end gap-2 pt-2">
                        <button type="button" @click="createModal = false" class="min-h-[44px] rounded-xl bg-surface-muted px-4 py-2.5 font-bold text-ink-muted cursor-pointer">Batal</button>
                        <button type="submit" class="min-h-[44px] rounded-xl bg-primary hover:bg-primary-hover px-5 py-2.5 font-bold text-white cursor-pointer">Simpan Lokasi</button>
                    </div>
                </form>
            </div>
        </div>

        <div x-show="editModal" x-cloak role="dialog" aria-modal="true" aria-labelledby="edit-office-title" class="fixed inset-0 z-50 flex items-center justify-center bg-primary-dark/55 p-4" @click.self="editModal = false">
            <div class="w-full max-w-lg rounded-2xl bg-surface p-6 shadow-float border border-border">
                <h3 id="edit-office-title" class="text-base font-bold text-primary-dark">Edit Lokasi Kantor</h3>
                <form method="POST" :action="editAction" class="mt-4 space-y-3.5 text-xs">
                    @csrf
                    @method('PUT')
                    <div>
                        <label for="edit-office-name" class="block font-bold text-primary-dark mb-1">Nama Lokasi</label>
                        <input id="edit-office-name" type="text" name="name" x-model="editForm.name" required class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2.5 text-sm">
                    </div>
                    <div>
                        <label for="edit-office-addr" class="block font-bold text-primary-dark mb-1">Alamat Lengkap</label>
                        <textarea id="edit-office-addr" name="address" rows="2" x-model="editForm.address" required class="w-full rounded-xl bg-surface-muted border border-border px-3 py-2.5 text-sm"></textarea>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                        <div>
                            <label for="edit-office-lat" class="block font-bold text-primary-dark mb-1">Latitude</label>
                            <input id="edit-office-lat" type="number" step="0.00000001" name="latitude" x-model="editForm.latitude" required class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2.5 text-sm">
                        </div>
                        <div>
                            <label for="edit-office-lng" class="block font-bold text-primary-dark mb-1">Longitude</label>
                            <input id="edit-office-lng" type="number" step="0.00000001" name="longitude" x-model="editForm.longitude" required class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2.5 text-sm">
                        </div>
                        <div>
                            <label for="edit-office-rad" class="block font-bold text-primary-dark mb-1">Radius (meter)</label>
                            <input id="edit-office-rad" type="number" name="radius_meters" x-model="editForm.radius_meters" required min="10" max="50000" class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2.5 text-sm">
                        </div>
                    </div>
                    <label class="inline-flex items-center gap-2 min-h-[44px] cursor-pointer">
                        <input type="checkbox" name="is_active" value="1" x-model="editForm.is_active" class="rounded border-border-strong text-primary">
                        <span class="font-semibold text-primary-dark">Lokasi Aktif</span>
                    </label>
                    <div class="flex justify-end gap-2 pt-2">
                        <button type="button" @click="editModal = false" class="min-h-[44px] rounded-xl bg-surface-muted px-4 py-2.5 font-bold text-ink-muted cursor-pointer">Batal</button>
                        <button type="submit" class="min-h-[44px] rounded-xl bg-primary hover:bg-primary-hover px-5 py-2.5 font-bold text-white cursor-pointer">Simpan Perubahan</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</x-layouts.app>