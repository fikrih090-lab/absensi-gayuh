<x-layouts.app :title="$pageTitle ?? 'Absensi Live Selfie'">
    @push('head-scripts')
    @vite('resources/js/attendance-capture.js')
    @endpush

    @php
    $allowedOfficesPayload = collect($allowedOffices ?? ($office ? [$office] : []))
    ->values()
    ->map(fn ($loc, int $idx): array => [
    'id' => (int) $loc->id,
    'name' => $loc->name,
    'address' => $loc->address,
    'latitude' => (float) $loc->latitude,
    'longitude' => (float) $loc->longitude,
    'radiusMeters' => (int) $loc->radius_meters,
    'slotLabel' => $idx === 0 ? 'Lokasi 1 (Utama)' : 'Lokasi 2',
    ])
    ->all();

    $captureConfig = [
    'mode' => $mode,
    'hasOpenSession' => (bool) ($hasOpenSession ?? false),
    'clockInCount' => (int) ($clockInCount ?? 0),
    'employeeName' => $user->name,
    'employeeCode' => $user->employee_code,
    'employeeDivision' => $user->division,
    'isFlexibleLocation' => (bool) $user->is_flexible_location,
    'isDynamicShift' => (bool) ($isDynamicShift ?? false),
    'shiftOptions' => $shiftOptions ?? [],
    'selectedShiftId' => $shift?->id,
    'activeShiftName' => $shift?->name,
    'activeShiftRange' => $shift?->formattedTimeRange(),
    'activeShiftIsNight' => (bool) ($shift?->isNightShift() ?? false),
    'activeWorkDateLabel' => $workDate->translatedFormat('d M Y'),
    'activeClockInAt' => $activeAttendance?->clock_in_at?->format('H:i:s'),
    'activeClockOutAt' => $activeAttendance?->resolvedClockOutAt()?->format('H:i:s'),
    'activeClockOutOfficeName' => ($activeAttendance?->resolvedClockOutOffice() ?? $activeAttendance?->office)?->name,
    'minClockOutTimestampMs' => $minClockOutTimestampMs ?? null,
    'minClockOutLabel' => $minClockOutLabel ?? null,
    'hasMidnightDivision' => $user->hasMidnightCheckpoints(),
    'midnightTargets' => $user->midnightCheckpointTargets(),
    'midnightCheckpoints' => $midnightCheckpoints ?? null,
    'serverTimestampMs' => $now->timestamp * 1000,
    'clockInUrl' => $clockInRoute,
    'clockOutUrl' => $clockOutRoute,
    'midnightCheckUrl' => $midnightCheckRoute ?? null,
    'enrollFaceUrl' => $enrollFaceRoute ?? null,
    'faceEnrolled' => (bool) ($faceEnrolled ?? false),
    'faceEnrolledAtLabel' => $faceEnrolledAtLabel ?? null,
    'faceDescriptors' => $faceDescriptors ?? [],
    'csrfToken' => csrf_token(),
    'brandLogoUrl' => $brandLogoUrl ?? asset('images/logo-gayuh.png'),
    'brandLogoFallbackUrl' => $brandLogoFallbackUrl ?? asset('images/logo-gayuh.webp'),
    'faceModelUrl' => asset('models/face-api'),
    'offices' => $allowedOfficesPayload,
    'office' => $allowedOfficesPayload[0] ?? null,
    ];
    @endphp

    <div
        x-data="attendanceCapture(@js($captureConfig))"
        @keydown.escape.window="if (cameraOpen) closeCamera()"
        class="grid grid-cols-1 lg:grid-cols-12 gap-6">
        <div class="lg:col-span-7 space-y-5">
            <div class="rounded-2xl bg-primary p-5 text-white border border-primary-dark/20 flex flex-wrap items-center justify-between gap-4">
                <div>
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="rounded-lg bg-white/15 px-3 py-1 text-xs font-semibold" x-text="'Tanggal Kerja: ' + activeWorkDateLabel">
                            Tanggal Kerja: {{ $workDate->translatedFormat('d M Y') }}
                        </span>
                        @if ($isDynamicShift ?? false)
                        <span class="rounded-lg bg-white/15 px-2.5 py-1 text-xs font-semibold">
                            Shift Dinamis
                        </span>
                        @endif
                        @if ($isDynamicShift ?? false)
                        <span
                            x-show="(selectedAction === 'clock_in' || !hasOpenSession) ? selectedShift?.is_overnight : (lastResponseData ? lastResponseData.is_overnight : {{ ($shift?->isOvernightShift() ?? false) ? 'true' : 'false' }})"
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
                            x-text="sessionState === 'clock_in' ? 'Menunggu Absen Masuk' : (sessionState === 'clock_out' ? 'Sedang Bekerja (Sesi Aktif)' : 'Absensi Selesai')"></span>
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

            <div class="rounded-2xl bg-surface p-5 border border-border space-y-4">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h2 class="text-base font-bold text-primary-dark">Kamera Selfie Langsung</h2>
                        <p class="text-xs text-ink-muted mt-0.5">
                            Pilih <strong>Absen Masuk</strong> atau <strong>Absen Pulang</strong> terlebih dahulu. Kamera layar penuh hanya aktif saat Anda siap mengambil foto.
                        </p>
                    </div>
                    <span class="inline-flex items-center gap-1.5 rounded-xl bg-surface-muted border border-border px-2.5 py-1.5 shrink-0">
                        <img
                            src="{{ $brandLogoUrl ?? asset('images/logo-gayuh.png') }}"
                            alt="Logo GayuhNet"
                            width="24"
                            height="20"
                            class="h-5 w-auto object-contain">
                        <span class="text-[11px] font-bold text-primary-dark">Stamp GayuhNet</span>
                    </span>
                </div>

                <div x-show="!faceEnrolled" class="rounded-2xl bg-accent-soft border border-accent/50 p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                    <div class="space-y-0.5">
                        <p class="text-xs font-bold text-primary-dark">Daftar Wajah 1 Kali (Verifikasi Pemilik Akun)</p>
                        <p class="text-[11px] text-ink-muted leading-relaxed">
                            Daftarkan wajah Anda <strong>cukup 1 kali</strong> agar absensi berikutnya otomatis mengenali wajah Anda dan mencegah titip absen.
                        </p>
                    </div>
                    <button
                        type="button"
                        @click="openFaceEnrollment()"
                        :disabled="submitting || enrollingFace"
                        class="min-h-[44px] rounded-xl bg-primary hover:bg-primary-hover px-4 py-2.5 text-xs font-bold text-white transition cursor-pointer shrink-0 disabled:opacity-50">
                        Daftar Wajah Sekarang
                    </button>
                </div>

                <div x-show="faceEnrolled" x-cloak class="rounded-xl bg-success-soft border border-success/25 px-3.5 py-2.5 text-xs text-success flex flex-wrap items-center justify-between gap-2">
                    <span class="font-bold">Wajah Terdaftar (Pencocokan 1:1 Aktif)</span>
                    <span class="text-[11px] text-ink-muted" x-show="faceEnrolledAtLabel" x-text="'Terdaftar: ' + faceEnrolledAtLabel"></span>
                </div>

                <div x-show="sessionState === 'completed'" x-cloak class="rounded-xl bg-success-soft border border-success/25 px-4 py-3 text-xs text-success font-semibold flex flex-wrap items-center justify-between gap-2">
                    <span>Absensi masuk dan pulang hari ini sudah lengkap. Anda tetap dapat memilih Absen Masuk jika perlu memperbarui catatan masuk.</span>
                    <a href="{{ $historyRoute }}" class="font-bold underline underline-offset-2 text-success shrink-0">
                        Lihat Riwayat
                    </a>
                </div>

                @if ($isCrossDayOpenSession ?? false)
                <div x-show="hasOpenSession && sessionState === 'clock_out'" class="rounded-xl bg-accent-soft border border-accent/40 px-4 py-3 text-xs text-primary-dark font-semibold">
                    Sesi absensi <strong>{{ $shift?->name ?? 'Kerja' }}</strong> tanggal <strong>{{ $workDate->translatedFormat('d M Y') }}</strong> masih aktif (lembur / lintas hari). Pilih <strong>Absen Pulang</strong> di bawah untuk menyelesaikan sesi tersebut.
                </div>
                @endif

                <div x-show="submitError && !cameraOpen" x-cloak role="alert" class="rounded-xl bg-danger-soft border border-danger/25 px-4 py-3 text-sm text-danger font-semibold" x-text="submitError"></div>

                <div x-show="submitSuccess" x-cloak role="status" class="rounded-xl bg-success-soft border border-success/25 px-4 py-3 text-sm text-success space-y-1">
                    <p class="font-bold" x-text="submitSuccess"></p>
                    <template x-if="lastResponseData">
                        <p class="text-xs text-primary-dark">
                            Tercatat pukul <strong x-text="lastResponseData.recorded_at || lastResponseData.clock_out_at || lastResponseData.clock_in_at"></strong> WIB
                            <span x-show="lastResponseData.slot"> &middot; Checkpoint <strong x-text="lastResponseData.slot"></strong> (Bebas Denda Rp 0)</span>
                            <span x-show="lastResponseData.shift_name"> &middot; Shift: <strong x-text="lastResponseData.shift_name"></strong></span>
                            <span x-show="lastResponseData.status_label"> &middot; Status: <strong x-text="lastResponseData.status_label"></strong></span>
                            <span x-show="lastResponseData.office_name"> &middot; Lokasi: <strong x-text="lastResponseData.office_name"></strong></span>
                            <span x-show="lastResponseData.work_duration"> &middot; Durasi: <strong x-text="lastResponseData.work_duration"></strong></span>
                        </p>
                    </template>
                </div>

                <div
                    x-show="hasMidnightDivision && !midnightCheckpoints?.eligible && nightShiftOption && (!hasOpenSession || selectedAction === 'clock_in') && !isSelectedShiftNight"
                    x-cloak
                    class="rounded-xl bg-primary-soft/70 border border-primary/25 px-4 py-3 text-xs flex flex-wrap items-center justify-between gap-2.5">
                    <div class="min-w-0">
                        <p class="font-bold text-primary-dark">Mode Absen Tengah Malam (Shift Malam)</p>
                        <p class="text-ink-muted mt-0.5">
                            Target <strong class="text-primary-dark tabular-nums" x-text="midnightTargetTime(1) + ' & ' + midnightTargetTime(2) + ' WIB'"></strong> (bebas denda). Pilih Shift Malam jika Anda bertugas malam ini atau ingin mengoreksi shift saat Absen Masuk Ulang.
                        </p>
                    </div>
                    <button
                        type="button"
                        @click="selectNightShift()"
                        class="min-h-[44px] rounded-xl bg-primary hover:bg-primary-hover px-3.5 py-2 text-xs font-bold text-white transition cursor-pointer shrink-0">
                        Pilih Shift Malam
                    </button>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3" role="radiogroup" aria-label="Pilih jenis absensi sebelum menyalakan kamera">
                    <button
                        type="button"
                        role="radio"
                        :aria-checked="(selectedAction === 'clock_in').toString()"
                        @click="chooseAction('clock_in')"
                        :class="selectedAction === 'clock_in'
                            ? 'border-primary bg-primary-soft ring-2 ring-primary'
                            : 'border-border bg-surface-muted hover:bg-primary-soft/50'"
                        class="min-h-[96px] rounded-2xl border p-4 text-left transition cursor-pointer flex flex-col justify-between gap-2">
                        <div class="flex items-center justify-between gap-2">
                            <span class="inline-flex items-center gap-2 text-sm font-bold text-primary-dark">
                                <x-nav-icon name="camera" class="h-4.5 w-4.5 text-accent-strong" aria-hidden="true" />
                                <span x-text="clockInCount > 0 ? 'Absen Masuk Ulang' : 'Absen Masuk'">Absen Masuk</span>
                            </span>
                            <span
                                class="rounded-md px-2 py-0.5 text-[11px] font-bold"
                                :class="selectedAction === 'clock_in' ? 'bg-primary text-white' : 'bg-surface text-ink-muted border border-border'"
                                x-text="selectedAction === 'clock_in' ? 'Dipilih' : 'Pilih'"></span>
                        </div>
                        <p class="text-xs text-ink-muted leading-relaxed" x-text="clockInCount > 0
                            ? 'Sudah tercatat masuk (' + clockInCount + 'x). Absen masuk ulang akan menggantikan catatan sebelumnya sebagai data resmi.'
                            : 'Catat jam masuk kerja hari ini beserta foto selfie ber-watermark dan verifikasi GPS.'"></p>
                    </button>

                    <button
                        type="button"
                        role="radio"
                        x-show="showMidnightSlots"
                        x-cloak
                        :aria-checked="(selectedAction === 'midnight_1').toString()"
                        :disabled="!canSelectMidnight(1)"
                        @click="chooseAction('midnight_1')"
                        :class="selectedAction === 'midnight_1'
                            ? 'border-primary bg-primary-soft ring-2 ring-primary'
                            : (isMidnightRecorded(1)
                                ? 'border-success/35 bg-success-soft/50 cursor-default'
                                : (canSelectMidnight(1)
                                    ? 'border-border bg-surface-muted hover:bg-primary-soft/50 cursor-pointer'
                                    : 'border-border bg-surface-subtle opacity-70 cursor-not-allowed'))"
                        class="min-h-[96px] rounded-2xl border p-4 text-left transition flex flex-col justify-between gap-2">
                        <div class="flex items-start justify-between gap-2">
                            <div class="min-w-0">
                                <span class="inline-flex items-center gap-2 text-sm font-bold text-primary-dark">
                                    <x-nav-icon name="clock" class="h-4.5 w-4.5 text-accent-strong shrink-0" aria-hidden="true" />
                                    <span>Absen Tengah Malam 1</span>
                                </span>
                                <span class="mt-0.5 block text-[11px] font-semibold text-ink-muted tabular-nums">
                                    Target <span x-text="midnightTargetTime(1)"></span> WIB &middot; Bebas Denda
                                </span>
                            </div>
                            <span
                                class="rounded-md px-2 py-0.5 text-[11px] font-bold shrink-0"
                                :class="selectedAction === 'midnight_1'
                                    ? 'bg-primary text-white'
                                    : (isMidnightRecorded(1)
                                        ? 'bg-success-soft text-success'
                                        : (canSelectMidnight(1) ? 'bg-accent text-primary-dark' : 'bg-surface text-ink-muted border border-border'))"
                                x-text="midnightSlotBadge(1)"></span>
                        </div>
                        <p class="text-xs text-ink-muted leading-relaxed" x-text="midnightSlotDescription(1)"></p>
                    </button>

                    <button
                        type="button"
                        role="radio"
                        x-show="showMidnightSlots"
                        x-cloak
                        :aria-checked="(selectedAction === 'midnight_2').toString()"
                        :disabled="!canSelectMidnight(2)"
                        @click="chooseAction('midnight_2')"
                        :class="selectedAction === 'midnight_2'
                            ? 'border-primary bg-primary-soft ring-2 ring-primary'
                            : (isMidnightRecorded(2)
                                ? 'border-success/35 bg-success-soft/50 cursor-default'
                                : (canSelectMidnight(2)
                                    ? 'border-border bg-surface-muted hover:bg-primary-soft/50 cursor-pointer'
                                    : 'border-border bg-surface-subtle opacity-70 cursor-not-allowed'))"
                        class="min-h-[96px] rounded-2xl border p-4 text-left transition flex flex-col justify-between gap-2">
                        <div class="flex items-start justify-between gap-2">
                            <div class="min-w-0">
                                <span class="inline-flex items-center gap-2 text-sm font-bold text-primary-dark">
                                    <x-nav-icon name="clock" class="h-4.5 w-4.5 text-accent-strong shrink-0" aria-hidden="true" />
                                    <span>Absen Tengah Malam 2</span>
                                </span>
                                <span class="mt-0.5 block text-[11px] font-semibold text-ink-muted tabular-nums">
                                    Target <span x-text="midnightTargetTime(2)"></span> WIB &middot; Bebas Denda
                                </span>
                            </div>
                            <span
                                class="rounded-md px-2 py-0.5 text-[11px] font-bold shrink-0"
                                :class="selectedAction === 'midnight_2'
                                    ? 'bg-primary text-white'
                                    : (isMidnightRecorded(2)
                                        ? 'bg-success-soft text-success'
                                        : (canSelectMidnight(2) ? 'bg-accent text-primary-dark' : 'bg-surface text-ink-muted border border-border'))"
                                x-text="midnightSlotBadge(2)"></span>
                        </div>
                        <p class="text-xs text-ink-muted leading-relaxed" x-text="midnightSlotDescription(2)"></p>
                    </button>

                    <button
                        type="button"
                        role="radio"
                        :aria-checked="(selectedAction === 'clock_out').toString()"
                        :disabled="!canSelectClockOut"
                        @click="chooseAction('clock_out')"
                        :class="selectedAction === 'clock_out'
                            ? 'border-primary bg-accent-soft ring-2 ring-primary'
                            : (canSelectClockOut
                                ? 'border-border bg-surface-muted hover:bg-accent-soft/60 cursor-pointer'
                                : 'border-border bg-surface-subtle opacity-65 cursor-not-allowed')"
                        class="min-h-[96px] rounded-2xl border p-4 text-left transition flex flex-col justify-between gap-2">
                        <div class="flex items-center justify-between gap-2">
                            <span class="inline-flex items-center gap-2 text-sm font-bold text-primary-dark">
                                <x-nav-icon name="clock" class="h-4.5 w-4.5 text-primary" aria-hidden="true" />
                                <span>Absen Pulang</span>
                            </span>
                            <span
                                class="rounded-md px-2 py-0.5 text-[11px] font-bold"
                                :class="selectedAction === 'clock_out'
                                    ? 'bg-accent text-primary-dark'
                                    : (canSelectClockOut ? 'bg-success-soft text-success' : 'bg-surface text-ink-muted border border-border')"
                                x-text="selectedAction === 'clock_out' ? 'Dipilih' : (canSelectClockOut ? 'Tersedia' : (isBeforeMinClockOut ? 'Belum Waktunya' : 'Belum Masuk'))"></span>
                        </div>
                        <p class="text-xs text-ink-muted leading-relaxed" x-text="!hasOpenSession
                            ? 'Lakukan Absen Masuk terlebih dahulu sebelum melakukan Absen Pulang.'
                            : (isBeforeMinClockOut
                                ? 'Absen pulang dibuka mulai pukul ' + minClockOutLabel + ' WIB sesuai jadwal shift aktif.'
                                : 'Waktu pulang sudah tiba. Pilih aksi ini lalu buka kamera untuk menyelesaikan sesi kerja.')"></p>
                    </button>
                </div>

                <div class="pt-1 space-y-2.5">
                    <button
                        type="button"
                        @click="openCameraForSelectedAction()"
                        :disabled="!canOpenCamera"
                        :class="selectedAction === 'clock_out'
                            ? 'bg-accent hover:bg-accent-hover text-primary-dark disabled:opacity-50'
                            : 'bg-primary hover:bg-primary-hover text-white disabled:opacity-50'"
                        class="w-full min-h-[52px] rounded-2xl px-5 py-3.5 text-sm font-bold transition flex items-center justify-center gap-2.5 cursor-pointer disabled:cursor-not-allowed">
                        <x-nav-icon name="camera" class="h-5 w-5" aria-hidden="true" />
                        <span x-text="openCameraButtonLabel">Pilih Absen Masuk atau Absen Pulang Terlebih Dahulu</span>
                    </button>

                    <p x-show="!selectedAction" class="text-xs text-center text-ink-muted">
                        Kamera belum diaktifkan. Pilih salah satu jenis absensi di atas untuk membuka layar kamera penuh.
                    </p>
                    <p x-show="selectedAction && !locationAllowed && gpsStatus !== 'loading'" x-cloak class="text-xs text-center font-semibold text-warning">
                        Pastikan posisi GPS Anda valid (akurasi &le; 100m dan dalam radius kantor) sebelum mengambil foto di kamera.
                    </p>
                </div>

                <div x-show="lastPhotoPreviewUrl" x-cloak class="mt-4 rounded-2xl bg-surface-muted p-4 border border-border flex flex-col sm:flex-row items-center gap-4">
                    <img
                        :src="lastPhotoPreviewUrl"
                        alt="Pratinjau foto selfie ber-watermark GayuhNet"
                        class="h-28 w-36 rounded-xl object-cover border border-border shrink-0">
                    <div class="text-xs space-y-1 text-center sm:text-left">
                        <p class="font-bold text-primary-dark">Bukti Foto Selfie Terkirim (<span x-text="lastPhotoFormatLabel"></span>)</p>
                        <p class="text-ink-muted">
                            Kompresi otomatis <span x-text="lastPhotoFormatLabel"></span>: <strong class="text-primary-dark" x-text="lastPhotoSizeKb + ' KB'"></strong>
                        </p>
                        <p class="text-xs text-ink-muted">Watermark logo GayuhNet, jam server WIB, lokasi kantor, dan koordinat GPS tertanam permanen.</p>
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
                            x-text="(isDynamicShift && selectedAction !== 'clock_out' && selectedAction !== 'midnight_1' && selectedAction !== 'midnight_2' && selectedShift) ? selectedShift.name : (activeShiftName || @js($shift->name))">
                            {{ $shift->name }}
                        </span>
                    </div>
                    <div class="rounded-xl bg-surface-muted p-3">
                        <span class="block text-xs text-ink-muted">Jam Kerja</span>
                        <span
                            class="mt-0.5 block font-bold text-primary-dark tabular-nums"
                            x-text="(isDynamicShift && selectedAction !== 'clock_out' && selectedAction !== 'midnight_1' && selectedAction !== 'midnight_2' && selectedShift) ? selectedShift.time_range : (activeShiftRange || @js($shift->formattedTimeRange()))">
                            {{ $shift->formattedTimeRange() }}
                        </span>
                    </div>
                    <div class="rounded-xl bg-surface-muted p-3">
                        <span class="block text-xs text-ink-muted">Toleransi Telat</span>
                        <span
                            class="mt-0.5 block font-bold text-primary-dark"
                            x-text="((isDynamicShift && selectedAction !== 'clock_out' && selectedAction !== 'midnight_1' && selectedAction !== 'midnight_2' && selectedShift) ? selectedShift.late_tolerance_minutes : {{ $shift->late_tolerance_minutes }}) + ' menit'">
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
                <div x-show="selectedAction !== 'clock_out' && selectedAction !== 'midnight_1' && selectedAction !== 'midnight_2'" class="mt-4 pt-4 border-t border-border space-y-2.5">
                    <div>
                        <p class="text-xs font-bold text-primary-dark">Pilih Shift Masuk (Otomatis / Manual)</p>
                        <p class="text-[11px] text-ink-muted mt-0.5">
                            Pilih Shift Pagi, Siang, atau Malam sebelum membuka kamera untuk Absen Masuk.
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

                <div x-show="activeClockInAt" x-cloak class="mt-4 pt-4 border-t border-border space-y-2 text-xs">
                    <div class="flex items-center justify-between gap-2">
                        <div>
                            <span class="text-ink-muted">Masuk Resmi:</span>
                            <strong class="text-primary-dark tabular-nums" x-text="activeClockInAt || '--:--:--'">{{ $activeAttendance?->clock_in_at?->format('H:i:s') ?? '--:--:--' }}</strong>
                        </div>
                        <div class="text-right">
                            <span class="text-ink-muted">Pulang:</span>
                            <strong class="text-primary-dark tabular-nums" x-text="activeClockOutAt || '--:--:--'">{{ $activeAttendance?->resolvedClockOutAt()?->format('H:i:s') ?? '--:--:--' }}</strong>
                        </div>
                    </div>
                    <p x-show="activeClockOutAt && activeClockOutOfficeName" x-cloak class="text-[11px] text-ink-muted">
                        Lokasi pulang tercatat: <strong class="text-primary-dark" x-text="activeClockOutOfficeName"></strong>
                    </p>
                    <div x-show="midnightCheckpoints?.eligible" x-cloak class="grid grid-cols-2 gap-2 pt-1">
                        <div class="rounded-xl bg-surface-muted px-3 py-2 border border-border">
                            <span class="block text-[11px] text-ink-muted">Tengah Malam 1 (<span x-text="midnightTargetTime(1)"></span>)</span>
                            <strong class="text-primary-dark tabular-nums" x-text="midnightSlot(1)?.recorded_at || 'Belum diisi'"></strong>
                        </div>
                        <div class="rounded-xl bg-surface-muted px-3 py-2 border border-border">
                            <span class="block text-[11px] text-ink-muted">Tengah Malam 2 (<span x-text="midnightTargetTime(2)"></span>)</span>
                            <strong class="text-primary-dark tabular-nums" x-text="midnightSlot(2)?.recorded_at || 'Belum diisi'"></strong>
                        </div>
                    </div>
                    <div x-show="hasOpenSession && minClockOutLabel" x-cloak>
                        <p
                            x-show="isBeforeMinClockOut"
                            class="rounded-xl bg-warning-soft border border-warning/30 px-3 py-2 text-xs font-semibold text-warning">
                            Belum waktunya pulang: Absen pulang dibuka mulai pukul <strong x-text="minClockOutLabel"></strong> WIB sesuai jadwal shift.
                        </p>
                        <p
                            x-show="!isBeforeMinClockOut"
                            class="rounded-xl bg-success-soft border border-success/25 px-3 py-2 text-xs font-semibold text-success">
                            Waktu pulang telah tiba (mulai <strong x-text="minClockOutLabel"></strong> WIB). Anda dapat melakukan Absen Pulang sekarang.
                        </p>
                    </div>
                </div>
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

                @if (count($allowedOfficesPayload) > 0)
                <div class="space-y-2.5">
                    @foreach ($allowedOfficesPayload as $allowedLoc)
                    <div
                        class="rounded-xl p-3.5 text-xs space-y-1 border transition"
                        :class="office && Number(office.id) === {{ $allowedLoc['id'] }} && withinRadius
                            ? 'bg-success-soft/50 border-success/40'
                            : 'bg-surface-muted border-border'">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div class="flex items-center gap-1.5 min-w-0">
                                <span class="font-bold text-primary-dark truncate">{{ $allowedLoc['name'] }}</span>
                                @if (count($allowedOfficesPayload) > 1)
                                <span class="rounded-md bg-primary-soft px-1.5 py-0.5 text-[10px] font-bold text-primary-dark shrink-0">
                                    {{ $allowedLoc['slotLabel'] }}
                                </span>
                                @endif
                            </div>
                            <div class="flex items-center gap-1.5 shrink-0">
                                <span
                                    x-show="officeEvaluationById({{ $allowedLoc['id'] }})"
                                    x-cloak
                                    class="rounded-lg px-2 py-0.5 text-[11px] font-bold tabular-nums"
                                    :class="officeEvaluationById({{ $allowedLoc['id'] }})?.withinRadius ? 'bg-success-soft text-success' : 'bg-surface text-ink-muted border border-border'"
                                    x-text="officeEvaluationById({{ $allowedLoc['id'] }}) ? (officeEvaluationById({{ $allowedLoc['id'] }}).distanceMeters + 'm') : ''"></span>
                                <span class="rounded-lg bg-surface px-2.5 py-0.5 text-xs font-bold text-primary-dark border border-border">
                                    Radius {{ $allowedLoc['radiusMeters'] }}m
                                </span>
                            </div>
                        </div>
                        <p class="text-ink-muted leading-relaxed">{{ $allowedLoc['address'] }}</p>
                    </div>
                    @endforeach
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
                        <span x-show="withinRadius">Anda berada di dalam radius <span x-text="office?.name || 'kantor'"></span> (<span x-text="distanceMeters"></span>m). Siap melakukan absensi.</span>
                        <span x-show="!withinRadius && isFlexibleLocation">Di luar radius kantor, diizinkan sebagai Dinas Luar (Tim Lapangan).</span>
                        <span x-show="!withinRadius && !isFlexibleLocation">
                            Anda berada di luar radius lokasi yang diizinkan (terdekat <span x-text="office?.name || 'kantor'"></span>: <span x-text="distanceMeters"></span>m &gt; <span x-text="office?.radiusMeters"></span>m). Absensi tidak diizinkan.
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

                    <div class="relative overflow-hidden rounded-xl border border-border bg-surface-muted h-44">
                        <iframe
                            x-show="mapEmbedUrl"
                            :src="mapEmbedUrl"
                            title="Peta lokasi GPS Anda"
                            class="h-full w-full border-0"
                            loading="lazy"
                            referrerpolicy="no-referrer-when-downgrade"></iframe>
                        <div class="pointer-events-none absolute top-2.5 left-2.5 inline-flex items-center gap-1.5 rounded-lg bg-white/95 border border-border px-2 py-1 shadow-float">
                            <img
                                src="{{ $brandLogoUrl ?? asset('images/logo-gayuh.png') }}"
                                alt="Logo GayuhNet"
                                width="22"
                                height="18"
                                class="h-4.5 w-auto object-contain">
                            <span class="text-[10px] font-bold text-slate-900">Lokasi Terverifikasi</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <canvas x-ref="canvasEl" class="hidden"></canvas>

        <div
            x-show="cameraOpen"
            x-cloak
            role="dialog"
            aria-modal="true"
            aria-labelledby="fullscreen-camera-title"
            class="fixed inset-0 z-[70] w-screen h-dvh bg-slate-950 text-white flex flex-col overflow-hidden">
            <video
                x-ref="videoEl"
                autoplay
                playsinline
                muted
                :class="facingMode === 'user' ? '-scale-x-100' : ''"
                class="absolute inset-0 h-full w-full object-contain bg-slate-950"
                x-show="cameraStatus === 'ready'"></video>
            <canvas
                x-ref="faceOverlayEl"
                class="absolute inset-0 h-full w-full pointer-events-none"
                x-show="cameraStatus === 'ready'"
                aria-hidden="true"></canvas>

            <div class="relative z-10 flex items-center justify-between gap-3 px-4 pt-[max(1rem,env(safe-area-inset-top))] pb-3 bg-gradient-to-b from-slate-950/90 via-slate-950/55 to-transparent">
                <div class="flex items-center gap-2.5 min-w-0">
                    <span class="inline-flex items-center rounded-xl bg-white/95 px-2.5 py-1.5 shrink-0">
                        <img
                            src="{{ $brandLogoUrl ?? asset('images/logo-gayuh.png') }}"
                            alt="Logo GayuhNet"
                            width="28"
                            height="22"
                            class="h-5 w-auto object-contain">
                    </span>
                    <div class="min-w-0">
                        <h3 id="fullscreen-camera-title" class="text-xs sm:text-sm font-bold text-white truncate" x-text="activeActionTitle"></h3>
                        <p class="text-[11px] text-accent font-semibold tabular-nums truncate">
                            <span x-text="formattedServerTime + ' WIB'"></span>
                            <span x-show="activeActionShiftLabel"> &middot; <span x-text="activeActionShiftLabel"></span></span>
                        </p>
                    </div>
                </div>

                <button
                    type="button"
                    @click="closeCamera()"
                    :disabled="submitting"
                    aria-label="Tutup kamera layar penuh"
                    class="inline-flex items-center gap-1.5 min-h-[44px] rounded-xl bg-slate-900/85 hover:bg-slate-800 border border-white/20 px-3.5 py-2 text-xs font-bold text-white transition cursor-pointer shrink-0">
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true">
                        <path d="M18 6 6 18M6 6l12 12" />
                    </svg>
                    <span>Tutup</span>
                </button>
            </div>

            <div class="relative z-10 flex-1 flex flex-col items-center justify-center p-6 pointer-events-none gap-3">
                <div
                    x-show="cameraStatus === 'ready'"
                    x-cloak
                    role="status"
                    aria-live="polite"
                    :class="faceDetectorStatus === 'ready' && livenessReadyForCapture
                        ? 'bg-emerald-500/95 border-emerald-300/70 text-slate-950'
                        : (livenessWarning || enrollError || faceMatchStatus === 'mismatch' || faceCount > 1
                            ? 'bg-rose-600/95 border-rose-300/70 text-white'
                            : (faceDetectorStatus === 'fallback'
                                ? 'bg-slate-900/90 border-amber-300/60 text-amber-200'
                                : 'bg-slate-900/90 border-white/25 text-white'))"
                    class="inline-flex items-center gap-2 rounded-full border px-3.5 py-1.5 text-xs font-bold shadow-float">
                    <span
                        x-show="faceDetectorStatus === 'loading' || enrollingFace || faceMatchStatus === 'matching'"
                        class="h-3 w-3 rounded-full border-2 border-accent border-t-transparent animate-spin"
                        aria-hidden="true"></span>
                    <span
                        x-show="faceDetectorStatus === 'ready' && !enrollingFace && faceMatchStatus !== 'matching'"
                        :class="livenessReadyForCapture ? 'bg-slate-950' : (livenessWarning || enrollError || faceMatchStatus === 'mismatch' || faceCount > 1 ? 'bg-white' : 'bg-amber-400')"
                        class="h-2.5 w-2.5 rounded-full"
                        aria-hidden="true"></span>
                    <span
                        x-show="faceDetectorStatus === 'fallback'"
                        class="h-2.5 w-2.5 rounded-full bg-amber-300"
                        aria-hidden="true"></span>
                    <span x-text="faceStatusLabel">Arahkan wajah ke kamera</span>
                </div>

                <div
                    x-show="cameraStatus === 'ready' && faceDetectorStatus === 'ready'"
                    x-cloak
                    class="pointer-events-auto w-full max-w-xs rounded-2xl border px-4 py-2.5 text-center shadow-float transition-colors"
                    :class="livenessReadyForCapture
                        ? 'bg-emerald-950/85 border-emerald-400/70 text-emerald-100'
                        : (livenessWarning || enrollError || faceMatchStatus === 'mismatch' || faceCount > 1
                            ? 'bg-rose-950/90 border-rose-400/70 text-rose-100'
                            : 'bg-slate-950/85 border-accent/60 text-white')">
                    <div class="flex items-center justify-center gap-2">
                        <p
                            class="text-xs sm:text-sm font-bold leading-snug"
                            x-text="cameraBannerMessage"></p>
                        <button
                            x-show="!livenessVerified && faceHasLandmarks && !enrollingFace"
                            type="button"
                            @click="resetLivenessChallenge()"
                            aria-label="Ganti gerakan verifikasi"
                            class="rounded-lg bg-white/15 hover:bg-white/25 px-2 py-1 text-[11px] font-bold text-white transition cursor-pointer shrink-0">
                            Ganti
                        </button>
                        <button
                            x-show="faceMatchStatus === 'mismatch' || enrollError"
                            type="button"
                            @click="retryFaceMatch()"
                            aria-label="Coba cocokkan wajah ulang"
                            class="rounded-lg bg-white/20 hover:bg-white/30 px-2.5 py-1 text-[11px] font-bold text-white transition cursor-pointer shrink-0">
                            Coba Ulang
                        </button>
                    </div>
                    <div class="mt-2 h-1.5 w-full overflow-hidden rounded-full bg-white/15">
                        <div
                            class="h-full rounded-full transition-all duration-300"
                            :class="livenessReadyForCapture ? 'bg-emerald-400' : (faceMatchStatus === 'mismatch' || enrollError ? 'bg-rose-400' : 'bg-accent')"
                            :style="`width: ${cameraMode === 'enroll' && enrollingFace ? Math.round((enrollSamplesCollected / enrollTotalSamples) * 100) : livenessProgressPercent}%`"></div>
                    </div>
                </div>

                <div
                    x-show="cameraStatus === 'ready'"
                    :class="faceDetectorStatus === 'ready' && livenessReadyForCapture
                        ? 'border-emerald-400'
                        : (livenessWarning || enrollError || faceMatchStatus === 'mismatch' || faceCount > 1 ? 'border-rose-400' : 'border-white/65')"
                    class="h-56 w-44 sm:h-64 sm:w-52 rounded-full border-2 border-dashed transition-colors duration-200"
                    aria-hidden="true"></div>

                <div x-show="cameraStatus === 'loading'" role="status" class="pointer-events-auto text-center px-6 text-white space-y-2.5 rounded-2xl bg-slate-900/90 border border-white/15 py-5">
                    <div class="mx-auto h-9 w-9 rounded-full border-2 border-accent border-t-transparent animate-spin" aria-hidden="true"></div>
                    <p class="text-xs font-semibold">Mengaktifkan kamera layar penuh...</p>
                </div>

                <div x-show="cameraStatus === 'error'" x-cloak role="alert" class="pointer-events-auto text-center px-6 py-5 rounded-2xl bg-slate-900/95 border border-danger/40 text-white space-y-3 max-w-md">
                    <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-full bg-danger text-white">
                        <x-nav-icon name="camera" class="h-6 w-6" aria-hidden="true" />
                    </div>
                    <p class="text-xs leading-relaxed text-white" x-text="cameraError"></p>
                    <div class="flex flex-wrap items-center justify-center gap-2">
                        <button
                            type="button"
                            @click="startCamera()"
                            class="min-h-[44px] rounded-xl bg-accent px-4 py-2 text-xs font-bold text-slate-900 cursor-pointer">
                            Coba Aktifkan Lagi
                        </button>
                        <button
                            type="button"
                            @click="closeCamera()"
                            class="min-h-[44px] rounded-xl bg-white/15 hover:bg-white/25 px-4 py-2 text-xs font-bold text-white cursor-pointer">
                            Batal
                        </button>
                    </div>
                </div>
            </div>

            <div class="relative z-10 px-4 pt-4 pb-[max(1.25rem,env(safe-area-inset-bottom))] bg-gradient-to-t from-slate-950/95 via-slate-950/75 to-transparent space-y-3">
                <div x-show="submitError" x-cloak role="alert" class="max-w-lg mx-auto rounded-xl bg-danger px-4 py-2.5 text-xs font-bold text-white text-center" x-text="submitError"></div>

                <div
                    x-show="zoomSupported && cameraStatus === 'ready'"
                    x-cloak
                    class="max-w-lg mx-auto rounded-xl bg-slate-900/85 border border-white/15 px-3 py-2 flex items-center gap-2.5">
                    <button
                        type="button"
                        @click="stepZoom(-1)"
                        :disabled="submitting || zoomValue <= zoomMin"
                        aria-label="Perkecil zoom kamera"
                        class="flex h-11 w-11 items-center justify-center rounded-xl bg-white/10 hover:bg-white/20 text-sm font-bold text-white cursor-pointer disabled:opacity-40 shrink-0">
                        -
                    </button>
                    <div class="flex-1 flex items-center gap-2.5 min-w-0">
                        <label for="camera-zoom-slider" class="text-[11px] font-bold text-accent tabular-nums shrink-0" x-text="formattedZoomLabel"></label>
                        <input
                            id="camera-zoom-slider"
                            type="range"
                            :min="zoomMin"
                            :max="zoomMax"
                            :step="zoomStep"
                            :value="zoomValue"
                            @input="applyZoom($event.target.value)"
                            aria-label="Atur zoom kamera"
                            class="w-full accent-accent cursor-pointer">
                    </div>
                    <button
                        type="button"
                        @click="stepZoom(1)"
                        :disabled="submitting || zoomValue >= zoomMax"
                        aria-label="Perbesar zoom kamera"
                        class="flex h-11 w-11 items-center justify-center rounded-xl bg-white/10 hover:bg-white/20 text-sm font-bold text-white cursor-pointer disabled:opacity-40 shrink-0">
                        +
                    </button>
                </div>

                <div x-show="cameraMode !== 'enroll'" class="max-w-lg mx-auto rounded-xl bg-slate-900/85 border border-white/15 px-3.5 py-2 text-xs flex flex-wrap items-center justify-between gap-2">
                    <span class="font-semibold text-white truncate">{{ $user->name }} ({{ $user->employee_code }})</span>
                    <span class="font-bold tabular-nums" :class="locationAllowed ? 'text-accent' : 'text-warning'">
                        <span x-show="gpsStatus === 'loading'">Mengunci GPS...</span>
                        <span x-show="gpsStatus === 'ready'" x-text="office ? (distanceMeters !== null ? office.name + ' · ' + distanceMeters + 'm (±' + accuracy + 'm)' : 'GPS Siap') : 'GPS Siap'"></span>
                        <span x-show="gpsStatus === 'error' || gpsStatus === 'rejected'">GPS belum valid</span>
                    </span>
                </div>

                <p x-show="cameraMode === 'enroll'" x-cloak class="max-w-lg mx-auto rounded-xl bg-slate-900/85 border border-white/15 px-3.5 py-2 text-xs text-center text-white">
                    Lakukan 1 gerakan singkat sesuai instruksi di atas. Setelah lulus, wajah Anda otomatis direkam 3 sampel dan tersimpan 1 kali.
                </p>

                <p x-show="cameraSubmitHint" x-cloak class="max-w-lg mx-auto rounded-xl bg-warning/20 border border-warning/40 px-3.5 py-2 text-xs font-semibold text-warning text-center" x-text="cameraSubmitHint"></p>

                <div class="max-w-lg mx-auto grid items-center gap-3" :class="cameraMode === 'enroll' ? 'grid-cols-2' : 'grid-cols-3'">
                    <button
                        type="button"
                        @click="closeCamera()"
                        :disabled="submitting || enrollingFace"
                        class="min-h-[48px] rounded-2xl bg-white/15 hover:bg-white/25 border border-white/20 px-3 py-2.5 text-xs font-bold text-white transition cursor-pointer disabled:opacity-50">
                        Batal
                    </button>

                    <button
                        x-show="cameraMode !== 'enroll'"
                        type="button"
                        @click="submitAttendance()"
                        :disabled="!canSubmit"
                        class="min-h-[56px] rounded-2xl bg-accent hover:bg-accent-hover disabled:opacity-45 px-4 py-3 text-xs sm:text-sm font-bold text-slate-900 transition flex items-center justify-center gap-2 cursor-pointer disabled:cursor-not-allowed">
                        <template x-if="submitting">
                            <span class="h-4 w-4 rounded-full border-2 border-slate-900 border-t-transparent animate-spin" aria-hidden="true"></span>
                        </template>
                        <template x-if="!submitting">
                            <x-nav-icon name="camera" class="h-5 w-5 shrink-0" aria-hidden="true" />
                        </template>
                        <span x-text="submitting ? 'Menyimpan...' : 'Ambil Foto'"></span>
                    </button>

                    <button
                        type="button"
                        @click="switchCamera()"
                        :disabled="submitting || enrollingFace || switchingCamera || !canSwitchCamera"
                        :class="canSwitchCamera ? 'bg-white/15 hover:bg-white/25 border-white/20 cursor-pointer' : 'bg-white/10 border-white/10 opacity-45 cursor-not-allowed'"
                        aria-label="Ganti kamera depan atau belakang"
                        class="min-h-[48px] rounded-2xl border px-3 py-2.5 text-xs font-bold text-white transition flex items-center justify-center gap-1.5 disabled:opacity-45">
                        <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M21 12a9 9 0 0 0-9-9 9.75 9.75 0 0 0-6.74 2.74L3 8" />
                            <path d="M3 3v5h5" />
                            <path d="M3 12a9 9 0 0 0 9 9 9.75 9.75 0 0 0 6.74-2.74L21 16" />
                            <path d="M16 16h5v5" />
                        </svg>
                        <span x-text="facingMode === 'user' ? 'Belakang' : 'Depan'">Belakang</span>
                    </button>
                </div>
            </div>
        </div>
    </div>
</x-layouts.app>