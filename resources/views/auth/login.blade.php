<x-layouts.guest title="Masuk">
    <div class="relative min-h-dvh flex items-center justify-center p-4 sm:p-6 lg:p-10">
        <div class="pointer-events-none fixed inset-0 -z-10 flex" aria-hidden="true">
            <div class="hidden lg:block w-[36%] bg-primary-soft"></div>
            <div class="flex-1 bg-canvas"></div>
        </div>

        <div class="w-full max-w-[960px] rounded-3xl bg-surface shadow-float border border-border overflow-hidden grid grid-cols-1 lg:grid-cols-12">
            {{-- Left Brand & Context Panel (shares Dashboard Slate Navy & Warm Peach palette) --}}
            <div class="lg:col-span-5 bg-[#F2F4F9] dark:bg-[#1B2234] px-6 py-7 sm:px-9 sm:py-10 flex flex-col justify-start">
                <div>
                    <div class="flex justify-center">
                        <a href="{{ route('home') }}" class="inline-flex items-center gap-2.5 min-h-[44px]">
                            <img
                                src="{{ asset('images/logo-gayuh.webp') }}"
                                alt="Logo GayuhNet"
                                width="51"
                                height="44"
                                class="h-11 w-auto shrink-0 object-contain"
                            >
                            <span class="text-lg font-bold tracking-tight text-primary-dark">
                                ABSENSI<span class="text-accent-strong">.</span>
                            </span>
                        </a>
                    </div>

                    <h1 class="mt-7 text-2xl sm:text-[26px] font-bold leading-snug tracking-tight text-primary-dark">
                        Absensi kantor tercatat akurat dan
                        <span class="text-accent-strong">terverifikasi.</span>
                    </h1>

                    <p class="mt-3 text-sm leading-relaxed text-ink-muted">
                        Setiap absen masuk dan pulang diverifikasi dengan koordinat GPS kantor, foto kamera langsung ber-watermark, dan jam server WIB.
                    </p>
                </div>

                <div class="mt-6 hidden lg:flex flex-col items-center">
                    <img
                        src="{{ asset('images/logo-gayuh-rhino.webp') }}"
                        alt="GayuhNet - Trusted internet connection for you"
                        width="260"
                        height="244"
                        decoding="async"
                        class="w-full max-w-[260px] h-auto object-contain select-none"
                    >
                </div>
            </div>

            {{-- Right Login Form Panel --}}
            <div class="lg:col-span-7 bg-surface px-6 py-7 sm:px-12 sm:py-10 flex flex-col justify-between">
                <div class="flex items-center justify-between lg:justify-end gap-2.5 sm:gap-3 text-xs">
                    <span class="font-medium text-ink-muted">Waktu Server (WIB)</span>
                    <div class="flex items-center gap-2">
                        <div
                            x-data="serverClock({{ $serverTimestampMs }})"
                            class="inline-flex items-center gap-2 rounded-xl bg-primary-soft px-3.5 py-2 font-bold text-primary-dark tabular-nums">
                            <span class="h-2 w-2 rounded-full bg-success" aria-hidden="true"></span>
                            <span x-text="formattedTime">{{ now()->format('H:i:s') }}</span>
                            <span class="text-[11px] font-semibold text-primary-dark">WIB</span>
                        </div>
                        <x-theme-toggle />
                    </div>
                </div>

                <div
                    class="w-full max-w-[360px] mx-auto my-8 lg:my-6"
                    x-data="{
                        showPassword: false,
                        email: @js(old('email', '')),
                        password: ''
                    }">
                    <h2 class="text-2xl font-bold tracking-tight text-primary-dark">
                        Masuk ke Portal Absensi
                    </h2>
                    <p class="mt-1.5 text-sm text-ink-muted">
                        Gunakan email kantor atau kode karyawan Anda.
                    </p>

                    @if (session('status'))
                    <div role="status" class="mt-5 rounded-xl bg-success-soft border border-success/25 px-4 py-3 text-sm text-success font-semibold">
                        {{ session('status') }}
                    </div>
                    @endif

                    @if ($errors->any())
                    <div role="alert" class="mt-5 rounded-xl bg-danger-soft border border-danger/25 px-4 py-3 text-sm text-danger font-semibold">
                        {{ $errors->first() }}
                    </div>
                    @endif

                    <form method="POST" action="{{ route('login.store') }}" class="mt-6 space-y-4">
                        @csrf

                        <div>
                            <label for="email" class="block text-xs font-bold text-primary-dark mb-1.5">
                                Email atau Kode Karyawan
                            </label>
                            <input
                                id="email"
                                name="email"
                                type="text"
                                x-model="email"
                                autocomplete="username"
                                required
                                autofocus
                                placeholder="email@perusahaan.co.id atau EMP-001"
                                class="w-full min-h-[46px] rounded-xl bg-surface-muted border border-border px-4 py-3 text-sm text-ink placeholder:text-ink-subtle transition focus:bg-surface focus:border-primary">
                        </div>

                        <div>
                            <label for="password" class="block text-xs font-bold text-primary-dark mb-1.5">
                                Kata Sandi
                            </label>
                            <div class="relative">
                                <input
                                    id="password"
                                    name="password"
                                    :type="showPassword ? 'text' : 'password'"
                                    x-model="password"
                                    autocomplete="current-password"
                                    required
                                    placeholder="Masukkan kata sandi"
                                    class="w-full min-h-[46px] rounded-xl bg-surface-muted border border-border px-4 py-3 pr-12 text-sm text-ink placeholder:text-ink-subtle transition focus:bg-surface focus:border-primary">
                                <button
                                    type="button"
                                    @click="showPassword = !showPassword"
                                    class="absolute inset-y-0 right-0 flex w-11 items-center justify-center text-ink-muted hover:text-primary-dark transition cursor-pointer"
                                    :aria-label="showPassword ? 'Sembunyikan kata sandi' : 'Lihat kata sandi'">
                                    <svg x-show="!showPassword" class="h-4.5 w-4.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                        <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7Z" />
                                        <circle cx="12" cy="12" r="3" />
                                    </svg>
                                    <svg x-show="showPassword" x-cloak class="h-4.5 w-4.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                        <path d="M9.88 9.88a3 3 0 1 0 4.24 4.24" />
                                        <path d="M10.73 5.08A10.43 10.43 0 0 1 12 5c7 0 10 7 10 7a13.16 13.16 0 0 1-1.67 2.68" />
                                        <path d="M6.61 6.61A13.526 13.526 0 0 0 2 12s3 7 10 7a9.74 9.74 0 0 0 5.39-1.61" />
                                        <line x1="2" x2="22" y1="2" y2="22" />
                                    </svg>
                                </button>
                            </div>
                        </div>

                        <div class="flex items-center justify-between pt-1">
                            <label class="inline-flex items-center gap-2.5 min-h-[44px] cursor-pointer select-none">
                                <input
                                    type="checkbox"
                                    name="remember"
                                    value="1"
                                    @checked(old('remember'))
                                    class="h-4 w-4 rounded border-border-strong text-primary">
                                <span class="text-xs font-medium text-ink-muted">Ingat sesi saya</span>
                            </label>
                            <span class="text-xs font-medium text-ink-muted">Portal Internal</span>
                        </div>

                        <button
                            type="submit"
                            class="w-full min-h-[48px] rounded-xl bg-primary hover:bg-primary-hover active:scale-[0.99] px-4 py-3 text-sm font-bold text-white transition cursor-pointer">
                            Masuk ke Dashboard
                        </button>
                    </form>
                </div>

                <div class="text-center text-xs text-ink-muted">
                    Kendala akses akun? Hubungi <span class="font-bold text-primary-dark">Tim HRD atau Team NOC</span>
                </div>
            </div>
        </div>
    </div>
</x-layouts.guest>