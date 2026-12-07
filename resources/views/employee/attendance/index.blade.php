<x-layouts.app :title="$pageTitle ?? 'Absensi Live Selfie'">
    @push('head-scripts')
    @vite('resources/js/attendance-capture.js')
    @endpush

    @php
    $captureConfig = [
    'mode' => $mode,
    'hasOpenSession' => (bool) ($hasOpenSession ?? false),
    'clockInCount' => (int) ($clockInCount ?? 0),
    'employeeName' => $user->name,
    'employeeCode' => $user->employee_code,
    'isFlexibleLocation' => (bool) $user->is_flexible_location,
    'isDynamicShift' => (bool) ($isDynamicShift ?? false),
    'shiftOptions' => $shiftOptions ?? [],
    'selectedShiftId' => $shift?->id,
    'minClockOutTimestampMs' => $minClockOutTimestampMs ?? null,
    'minClockOutLabel' => $minClockOutLabel ?? null,
    'serverTimestampMs' => $now->timestamp * 1000,
    'clockInUrl' => $clockInRoute,
    'clockOutUrl' => $clockOutRoute,
    'csrfToken' => csrf_token(),
    'office' => $office ? [
    'name' => $office->name,
    'address' => $office->address,
    'latitude' => (float) $office->latitude,
    'longitude' => (float) $office->longitude,
    'radiusMeters' => (int) $office->radius_meters,
    ] : null,
    ];
    @endphp

    <div
        x-data="attendanceCapture(@js($captureConfig))"
        class="grid grid-cols-1 lg:grid-cols-12 gap-6">
        <div class="lg:col-span-7 space-y-5">
            <div class="rounded-2xl bg-primary p-5 text-white border border-primary-dark/20 flex flex-wrap items-center justify-between gap-4">
                <div>
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="rounded-lg bg-white/15 px-3 py-1 text-xs font-semibold">
                            Tanggal Kerja: {{ $workDate->translatedFormat('d M Y') }}
                        </span>
                        @if ($isDynamicShift ?? false)
                        <span class="rounded-lg bg-white/15 px-2.5 py-1 text-xs font-semibold">
                            Shift Dinamis
                        </span>
                        @endif
                        @if ($isDynamicShift ?? false)
                        <span
                            x-show="mode === 'clock_in' ? selectedShift?.is_overnight : (lastResponseData ? lastResponseData.is_overnight : {{ ($shift?->isOvernightShift() ?? false) ? 'true' : 'false' }})"
                            x-cloak
                            class="rounded-lg bg-accent px-2.5 py-1 text-xs font-bold text-primary-dark">
                            Shift Lintas Hari
                        </span>
                        @elseif ($shift?->isOvernightShift())
                        <span class="rounded-lg bg-accent px-2.5 py-1 text-xs font-bold text-primary-dark">
                            Shift Lintas Hari
                        </span>
                        @endif
                    </div>
                    <p class="mt-2 text-2xl sm:text-3xl font-bold tracking-tight tabular-nums text-accent" x-text="formattedServerTime">
                        {{ $now->format('H:i:s') }}
                    </p>
                    <p class="text-xs text-white/90 mt-0.5" x-text="formattedServerDate">
                        {{ $now->translatedFormat('l, d F Y') }}
                    </p>
                </div>

                <div class="text-left sm:text-right space-y-2">
                    <div>
                        <span class="block text-xs font-semibold text-white/80">Status Sesi</span>
                        <span
                            class="mt-1 inline-flex items-center rounded-xl bg-white/15 px-3.5 py-1.5 text-xs font-bold"
                            x-text="mode === 'clock_in' ? 'Menunggu Absen Masuk' : (mode === 'clock_out' ? 'Sedang Bekerja (Siap Pulang)' : 'Absensi Selesai')"></span>
                    </div>
                    <div>
                        <a
                            href="{{ $historyRoute }}"
                            class="inline-flex items-center gap-1.5 min-h-[44px] rounded-xl bg-white/12 hover:bg-white/20 px-3.5 py-2 text-xs font-bold text-white transition">
                            <x-nav-icon name="history" class="h-4 w-4 text-accent" aria-hidden="true" />
                            <span>Riwayat Absensi Saya</span>
                        </a>
                    </div>
                </div>
            </div>

            <div class="rounded-2xl bg-surface p-5 border border-border">
                <div class="flex items-center justify-between gap-3 mb-4">
                    <div>
                        <h2 class="text-base font-bold text-primary-dark">Kamera Selfie Langsung</h2>
                        <p class="text-xs text-ink-muted mt-0.5">Foto diambil langsung dari kamera depan dan diberi watermark otomatis.</p>
                    </div>
                    <button
                        type="button"
                        x-show="mode !== 'completed'"
                        @click="startCamera()"
                        class="inline-flex items-center gap-1.5 min-h-[44px] rounded-xl bg-surface-muted hover:bg-primary-soft border border-border px-3.5 py-2 text-xs font-bold text-primary-dark transition cursor-pointer shrink-0">
                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true">
                            <path d="M21 12a9 9 0 1 1-9-9c2.52 0 4.93 1 6.74 2.74L21 8" />
                            <path d="M21 3v5h-5" />
                        </svg>
                        <span>Muat Ulang</span>
                    </button>
                </div>

                <template x-if="mode === 'completed'">
                    <div class="rounded-2xl bg-success-soft border border-success/25 p-6 text-center space-y-2">
                        <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-full bg-success text-white">
                            <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true">
                                <path d="M20 6 9 17l-5-5" />
                            </svg>
                        </div>
                        <h3 class="text-base font-bold text-primary-dark">Absensi Hari Ini Sudah Lengkap</h3>
                        <p class="text-xs text-ink-muted">Anda telah menyelesaikan Clock-In dan Clock-Out untuk sesi kerja ini.</p>
                        <div class="pt-2 flex flex-wrap items-center justify-center gap-2.5">
                            <a href="{{ $historyRoute }}" class="inline-flex items-center min-h-[44px] rounded-xl bg-primary hover:bg-primary-hover px-4 py-2.5 text-xs font-bold text-white transition">
                                Lihat Riwayat Absensi
                            </a>
                            <button
                                type="button"
                                @click="enterReclockInMode()"
                                class="inline-flex items-center min-h-[44px] rounded-xl bg-surface hover:bg-surface-muted border border-border px-4 py-2.5 text-xs font-bold text-primary-dark transition cursor-pointer">
                                Absen Masuk Ulang
                            </button>
                        </div>
                    </div>
                </template>

                <div x-show="mode !== 'completed'" class="space-y-4">
                    <div class="relative aspect-[4/3] w-full overflow-hidden rounded-2xl bg-primary-dark flex items-center justify-center">
                        <video
                            x-ref="videoEl"
                            autoplay
                            playsinline
                            muted
                            class="h-full w-full object-cover -scale-x-100"
                            x-show="cameraStatus === 'ready'"></video>

                        <canvas x-ref="canvasEl" class="hidden"></canvas>

                        <div x-show="cameraStatus === 'ready'" class="pointer-events-none absolute inset-0 flex flex-col justify-between p-3.5">
                            <div class="flex items-center justify-between gap-2">
                                <span class="inline-flex items-center gap-1.5 rounded-lg bg-primary-dark/85 px-3 py-1 text-[11px] font-bold text-white">
                                    <span class="h-2 w-2 rounded-full bg-accent" aria-hidden="true"></span>
                                    KAMERA AKTIF
                                </span>
                                <span class="rounded-lg bg-primary-dark/85 px-3 py-1 text-[11px] font-bold text-accent tabular-nums" x-text="formattedServerTime + ' WIB'"></span>
                            </div>

                            <div class="mx-auto h-36 w-28 sm:h-44 sm:w-32 rounded-full border-2 border-dashed border-white/60" aria-hidden="true"></div>

                            <div class="rounded-lg bg-primary-dark/85 px-3 py-1.5 text-xs text-white flex items-center justify-between gap-2">
                                <span class="truncate font-semibold">{{ $user->name }} ({{ $user->employee_code }})</span>
                                <span class="shrink-0 font-bold text-accent tabular-nums" x-text="office ? (distanceMeters !== null ? distanceMeters + 'm' : 'Menghitung...') : '-'"></span>
                            </div>
                        </div>

                        <div x-show="cameraStatus === 'loading'" role="status" class="text-center px-6 text-white space-y-2">
                            <div class="mx-auto h-8 w-8 rounded-full border-2 border-accent border-t-transparent animate-spin" aria-hidden="true"></div>
                            <p class="text-xs font-semibold">Mengaktifkan kamera depan...</p>
                        </div>

                        <div x-show="cameraStatus === 'error'" x-cloak role="alert" class="text-center px-6 text-white space-y-3 max-w-md">
                            <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-full bg-danger text-white">
                                <x-nav-icon name="camera" class="h-6 w-6" aria-hidden="true" />
                            </div>
                            <p class="text-xs leading-relaxed text-white" x-text="cameraError"></p>
                            <button
                                type="button"
                                @click="startCamera()"
                                class="min-h-[44px] rounded-xl bg-accent px-4 py-2 text-xs font-bold text-primary-dark cursor-pointer">
                                Coba Aktifkan Kamera Lagi
                            </button>
                        </div>
                    </div>

                    <div x-show="submitError" x-cloak role="alert" class="rounded-xl bg-danger-soft border border-danger/25 px-4 py-3 text-sm text-danger font-semibold" x-text="submitError"></div>

                    <div x-show="submitSuccess" x-cloak role="status" class="rounded-xl bg-success-soft border border-success/25 px-4 py-3 text-sm text-success space-y-1">
                        <p class="font-bold" x-text="submitSuccess"></p>
                        <template x-if="lastResponseData">
                            <p class="text-xs text-primary-dark">
                                Tercatat pukul <strong x-text="lastResponseData.clock_out_at || lastResponseData.clock_in_at"></strong> WIB
                                <span x-show="lastResponseData.shift_name"> &middot; Shift: <strong x-text="lastResponseData.shift_name"></strong></span>
                                <span x-show="lastResponseData.status_label"> &middot; Status: <strong x-text="lastResponseData.status_label"></strong></span>
                                <span x-show="lastResponseData.work_duration"> &middot; Durasi: <strong x-text="lastResponseData.work_duration"></strong></span>
                            </p>
                        </template>
                    </div>

                    <button
                        type="button"
                        @click="submitAttendance()"
                        :disabled="!canSubmit"
                        :class="mode === 'clock_in'
                            ? 'bg-primary hover:bg-primary-hover text-white disabled:opacity-50'
                            : 'bg-accent hover:bg-accent-hover text-primary-dark disabled:opacity-50'"
                        class="w-full min-h-[52px] rounded-2xl px-5 py-3.5 text-sm font-bold transition flex items-center justify-center gap-2.5 cursor-pointer disabled:cursor-not-allowed">
                        <template x-if="submitting">
                            <span class="h-4 w-4 rounded-full border-2 border-current border-t-transparent animate-spin" aria-hidden="true"></span>
                        </template>
                        <template x-if="!submitting">
                            <x-nav-icon name="camera" class="h-5 w-5" aria-hidden="true" />
                        </template>
                        <span x-text="submitting
                            ? 'Memproses Foto Selfie dan Verifikasi GPS...'
                            : (mode === 'clock_in'
                                ? (isReclockInMode ? 'Ambil Selfie & Simpan Absen Masuk Ulang' : 'Ambil Selfie & Absen Masuk (Clock-In)')
                                : (isBeforeMinClockOut
                                    ? 'Belum Waktunya Pulang (Mulai ' + minClockOutLabel + ' WIB)'
                                    : 'Ambil Selfie & Absen Pulang (Clock-Out)'))">
                        </span>
                    </button>

                    <div x-show="mode === 'clock_out' && !submitting" x-cloak class="flex justify-center">
                        <button
                            type="button"
                            @click="enterReclockInMode()"
                            class="inline-flex items-center justify-center min-h-[44px] rounded-xl bg-surface-muted hover:bg-primary-soft border border-border px-4 py-2 text-xs font-bold text-primary-dark transition cursor-pointer">
                            Absen Masuk Ulang (Perbarui Jam / Shift Masuk)
                        </button>
                    </div>

                    <div x-show="isReclockInMode && !submitting" x-cloak class="rounded-xl bg-primary-soft border border-primary/25 px-4 py-3 text-xs text-primary-dark flex flex-wrap items-center justify-between gap-2">
                        <span>Mode absen masuk ulang aktif. Data absen masuk terbaru akan menggantikan catatan sebelumnya sebagai data resmi hari ini.</span>
                        <button
                            type="button"
                            @click="cancelReclockInMode()"
                            class="inline-flex items-center min-h-[44px] rounded-lg bg-surface border border-border px-3 py-1.5 font-bold text-primary-dark hover:bg-surface-muted transition cursor-pointer shrink-0">
                            Kembali
                        </button>
                    </div>

                    <p x-show="isBeforeMinClockOut && !submitting" x-cloak class="text-xs text-center font-semibold text-warning">
                        Absen pulang hanya dapat dilakukan mulai pukul <span x-text="minClockOutLabel"></span> WIB sesuai jam selesai shift Anda.
                    </p>

                    <p x-show="!canSubmit && !submitting && !isBeforeMinClockOut" class="text-xs text-center text-ink-muted">
                        Pastikan kamera depan aktif, akurasi GPS &le; 100 meter, dan posisi Anda valid sebelum menekan tombol absensi.
                    </p>
                </div>

                <div x-show="lastPhotoPreviewUrl" x-cloak class="mt-5 rounded-2xl bg-surface-muted p-4 border border-border flex flex-col sm:flex-row items-center gap-4">
                    <img
                        :src="lastPhotoPreviewUrl"
                        alt="Pratinjau foto selfie ber-watermark"
                        class="h-28 w-36 rounded-xl object-cover border border-border shrink-0">
                    <div class="text-xs space-y-1 text-center sm:text-left">
                        <p class="font-bold text-primary-dark">Bukti Foto Selfie Terkirim (<span x-text="lastPhotoFormatLabel"></span>)</p>
                        <p class="text-ink-muted">
                            Kompresi otomatis <span x-text="lastPhotoFormatLabel"></span>: <strong class="text-primary-dark" x-text="lastPhotoSizeKb + ' KB'"></strong>
                        </p>
                        <p class="text-xs text-ink-muted">Watermark nama, jam server WIB, koordinat GPS, dan lokasi kantor tertanam permanen.</p>
                    </div>
                </div>
            </div>
        </div>

        <div class="lg:col-span-5 space-y-5">
            <div class="rounded-2xl bg-surface p-5 border border-border">
                <div class="flex items-center justify-between gap-2">
                    <h2 class="text-sm font-bold text-primary-dark">Jadwal Shift &amp; Sesi</h2>
                    @if ($isDynamicShift ?? false)
                    <span class="rounded-lg bg-accent-soft px-2.5 py-0.5 text-[11px] font-bold text-accent-strong">
                        Rotasi NOC, Admin &amp; Helpdesk
                    </span>
                    @endif
                </div>

                @if ($shift)
                <div class="mt-3.5 grid grid-cols-2 gap-3 text-xs">
                    <div class="rounded-xl bg-surface-muted p-3">
                        <span class="block text-xs text-ink-muted">Nama Shift</span>
                        <span
                            class="mt-0.5 block font-bold text-primary-dark"
                            x-text="(isDynamicShift && mode === 'clock_in' && selectedShift) ? selectedShift.name : (lastResponseData?.shift_name || @js($shift->name))">
                            {{ $shift->name }}
                        </span>
                    </div>
                    <div class="rounded-xl bg-surface-muted p-3">
                        <span class="block text-xs text-ink-muted">Jam Kerja</span>
                        <span
                            class="mt-0.5 block font-bold text-primary-dark tabular-nums"
                            x-text="(isDynamicShift && mode === 'clock_in' && selectedShift) ? selectedShift.time_range : (lastResponseData?.shift_range || @js($shift->formattedTimeRange()))">
                            {{ $shift->formattedTimeRange() }}
                        </span>
                    </div>
                    <div class="rounded-xl bg-surface-muted p-3">
                        <span class="block text-xs text-ink-muted">Toleransi Telat</span>
                        <span
                            class="mt-0.5 block font-bold text-primary-dark"
                            x-text="((isDynamicShift && mode === 'clock_in' && selectedShift) ? selectedShift.late_tolerance_minutes : {{ $shift->late_tolerance_minutes }}) + ' menit'">
                            {{ $shift->late_tolerance_minutes }} menit
                        </span>
                    </div>
                    <div class="rounded-xl bg-surface-muted p-3">
                        <span class="block text-xs text-ink-muted">Mode Lokasi</span>
                        <span class="mt-0.5 block font-bold {{ $user->is_flexible_location ? 'text-accent-strong' : 'text-primary-dark' }}">
                            {{ $user->is_flexible_location ? 'Tim Lapangan' : 'Geofence Kantor' }}
                        </span>
                    </div>
                </div>
                @else
                <p class="mt-2 text-xs font-semibold text-danger">Belum ada konfigurasi shift kerja. Hubungi HRD.</p>
                @endif

                @if (($isDynamicShift ?? false) && count($shiftOptions ?? []) > 0)
                <div x-show="mode === 'clock_in'" x-cloak class="mt-4 pt-4 border-t border-border space-y-2.5">
                    <div>
                        <p class="text-xs font-bold text-primary-dark">Pilih Shift Masuk (Otomatis / Manual)</p>
                        <p class="text-[11px] text-ink-muted mt-0.5">
                            Pilih Shift Pagi, Siang, atau Malam yang sedang Anda jalani. Sistem memilihkan rekomendasi otomatis sesuai jam saat ini.
                        </p>
                    </div>
                    <div class="space-y-2" role="radiogroup" aria-label="Pilihan Shift Kerja Divisi NOC, Admin, dan Helpdesk">
                        <template x-for="option in shiftOptions" :key="option.id">
                            <button
                                type="button"
                                role="radio"
                                :aria-checked="(Number(selectedShiftId) === Number(option.id)).toString()"
                                @click="selectShift(option)"
                                :class="Number(selectedShiftId) === Number(option.id)
                                    ? 'border-primary bg-primary-soft text-primary-dark ring-1 ring-primary'
                                    : 'border-border bg-surface-muted text-primary-dark hover:bg-primary-soft/60'"
                                class="w-full min-h-[48px] rounded-xl border px-3.5 py-2.5 text-left transition flex items-center justify-between gap-2 cursor-pointer">
                                <div class="min-w-0">
                                    <div class="flex flex-wrap items-center gap-1.5">
                                        <span class="text-xs font-bold" x-text="'Shift ' + option.name"></span>
                                        <span
                                            x-show="option.recommended"
                                            class="rounded-md bg-accent px-2 py-0.5 text-[10px] font-bold text-primary-dark">
                                            Otomatis
                                        </span>
                                        <span
                                            x-show="option.is_overnight"
                                            class="rounded-md bg-primary px-2 py-0.5 text-[10px] font-bold text-white">
                                            Lintas Hari
                                        </span>
                                    </div>
                                    <p class="text-[11px] text-ink-muted tabular-nums mt-0.5" x-text="option.time_range"></p>
                                </div>
                                <span
                                    class="text-[11px] font-bold shrink-0"
                                    :class="Number(selectedShiftId) === Number(option.id)
                                        ? 'text-accent-strong'
                                        : 'text-ink-muted'"
                                    x-text="Number(selectedShiftId) === Number(option.id) ? 'Dipilih' : 'Pilih'"></span>
                            </button>
                        </template>
                    </div>
                </div>
                @endif

                @if ($activeAttendance && $activeAttendance->clock_in_at)
                <div class="mt-4 pt-4 border-t border-border space-y-2 text-xs">
                    <div class="flex items-center justify-between">
                        <div>
                            <span class="text-ink-muted">Masuk:</span>
                            <strong class="text-primary-dark tabular-nums">{{ $activeAttendance->clock_in_at->format('H:i:s') }}</strong>
                        </div>
                        <div>
                            <span class="text-ink-muted">Pulang:</span>
                            <strong class="text-primary-dark tabular-nums">{{ $activeAttendance->clock_out_at?->format('H:i:s') ?? '--:--:--' }}</strong>
                        </div>
                    </div>
                    <div x-show="mode === 'clock_out' && minClockOutLabel" x-cloak>
                        <p
                            x-show="isBeforeMinClockOut"
                            class="rounded-xl bg-warning-soft border border-warning/30 px-3 py-2 text-xs font-semibold text-warning">
                            Belum waktunya pulang: Absen pulang dibuka mulai pukul <strong x-text="minClockOutLabel"></strong> WIB sesuai jadwal shift.
                        </p>
                        <p
                            x-show="!isBeforeMinClockOut"
                            class="rounded-xl bg-success-soft border border-success/25 px-3 py-2 text-xs font-semibold text-success">
                            Waktu pulang telah tiba (mulai <strong x-text="minClockOutLabel"></strong> WIB). Anda dapat melakukan Clock-Out sekarang.
                        </p>
                    </div>
                </div>
                @endif
            </div>

            <div class="rounded-2xl bg-surface p-5 border border-border space-y-4">
                <div class="flex items-center justify-between gap-2">
                    <div>
                        <h2 class="text-sm font-bold text-primary-dark">Verifikasi GPS &amp; Geofencing</h2>
                        <p class="text-xs text-ink-muted mt-0.5">High Accuracy, batas akurasi &le; 100 meter</p>
                    </div>
                    <button
                        type="button"
                        @click="refreshLocation()"
                        class="inline-flex items-center gap-1.5 min-h-[44px] rounded-xl bg-primary-soft hover:bg-primary hover:text-white px-3.5 py-2 text-xs font-bold text-primary-dark transition cursor-pointer shrink-0">
                        <x-nav-icon name="map-pin" class="h-4 w-4" aria-hidden="true" />
                        <span>Perbarui GPS</span>
                    </button>
                </div>

                @if ($office)
                <div class="rounded-xl bg-surface-muted p-3.5 text-xs space-y-1 border border-border">
                    <div class="flex items-center justify-between gap-2">
                        <span class="font-bold text-primary-dark">{{ $office->name }}</span>
                        <span class="rounded-lg bg-surface px-2.5 py-0.5 text-xs font-bold text-primary-dark border border-border">
                            Radius {{ $office->radius_meters }}m
                        </span>
                    </div>
                    <p class="text-ink-muted leading-relaxed">{{ $office->address }}</p>
                </div>
                @endif

                <div x-show="gpsStatus === 'loading'" role="status" class="rounded-xl bg-primary-soft px-4 py-3 text-xs font-semibold text-primary-dark flex items-center gap-2.5">
                    <span class="h-4 w-4 rounded-full border-2 border-primary-dark border-t-transparent animate-spin shrink-0" aria-hidden="true"></span>
                    <span>Mengunci koordinat satelit GPS (High Accuracy)...</span>
                </div>

                <div x-show="gpsStatus === 'rejected' || gpsStatus === 'error'" x-cloak role="alert" class="rounded-xl bg-danger-soft border border-danger/25 px-4 py-3 text-xs text-danger font-semibold leading-relaxed" x-text="gpsError"></div>

                <div x-show="latitude !== null && longitude !== null" x-cloak class="space-y-3">
                    <div class="grid grid-cols-2 gap-3 text-xs">
                        <div class="rounded-xl border border-border p-3">
                            <span class="block text-xs text-ink-muted">Jarak ke Kantor</span>
                            <span
                                class="mt-0.5 block text-base font-bold tabular-nums"
                                :class="locationAllowed ? 'text-success' : 'text-danger'"
                                x-text="distanceMeters !== null ? distanceMeters + ' m' : '-'"></span>
                        </div>
                        <div class="rounded-xl border border-border p-3">
                            <span class="block text-xs text-ink-muted">Akurasi Sinyal</span>
                            <span
                                class="mt-0.5 block text-base font-bold tabular-nums"
                                :class="accuracy <= 100 ? 'text-primary-dark' : 'text-danger'"
                                x-text="accuracy !== null ? '±' + accuracy + ' m' : '-'"></span>
                        </div>
                    </div>

                    <div
                        x-show="gpsStatus === 'ready'"
                        :class="withinRadius
                            ? 'bg-success-soft text-success border-success/25'
                            : (isFlexibleLocation ? 'bg-primary-soft text-primary-dark border-primary/25' : 'bg-danger-soft text-danger border-danger/25')"
                        class="rounded-xl border px-3.5 py-2.5 text-xs font-bold">
                        <span x-show="withinRadius">Anda berada di dalam radius kantor. Siap melakukan absensi.</span>
                        <span x-show="!withinRadius && isFlexibleLocation">Di luar radius kantor, diizinkan sebagai Dinas Luar (Tim Lapangan).</span>
                        <span x-show="!withinRadius && !isFlexibleLocation">
                            Anda berada di luar radius kantor (<span x-text="distanceMeters"></span>m &gt; <span x-text="office?.radiusMeters"></span>m). Absensi tidak diizinkan.
                        </span>
                    </div>

                    <div class="flex items-center justify-between text-xs text-ink-muted tabular-nums">
                        <span>Koordinat: <strong class="text-primary-dark" x-text="latitude.toFixed(6) + ', ' + longitude.toFixed(6)"></strong></span>
                        <a
                            :href="'https://www.google.com/maps?q=' + latitude + ',' + longitude"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="font-bold text-primary-dark hover:text-accent-strong underline underline-offset-2">
                            Buka Peta
                        </a>
                    </div>

                    <div class="overflow-hidden rounded-xl border border-border bg-surface-muted h-44">
                        <iframe
                            x-show="mapEmbedUrl"
                            :src="mapEmbedUrl"
                            title="Peta lokasi GPS Anda"
                            class="h-full w-full border-0"
                            loading="lazy"
                            referrerpolicy="no-referrer-when-downgrade"></iframe>
                    </div>
                </div>
            </div>
        </div>
    </div>
</x-layouts.app>