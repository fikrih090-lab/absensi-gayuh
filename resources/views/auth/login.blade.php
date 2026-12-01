<x-layouts.guest title="Masuk">
    <div class="relative min-h-screen flex items-center justify-center p-4 sm:p-6 lg:p-10">
        <div class="pointer-events-none fixed inset-0 -z-10 flex" aria-hidden="true">
            <div class="hidden lg:block w-[36%] bg-primary-soft"></div>
            <div class="flex-1 bg-canvas"></div>
        </div>

        <div class="w-full max-w-[960px] rounded-3xl bg-surface shadow-float border border-border overflow-hidden grid grid-cols-1 lg:grid-cols-12">
            {{-- Left Brand & Context Panel (shares Dashboard Slate Navy & Warm Peach palette) --}}
            <div class="lg:col-span-5 bg-[#F2F4F9] px-6 py-7 sm:px-9 sm:py-10 flex flex-col justify-between">
                <div>
                    <a href="{{ route('home') }}" class="inline-flex items-center gap-2.5 min-h-[44px]">
                        <span class="flex h-10 w-10 items-center justify-center rounded-xl bg-accent-soft border border-accent/50">
                            <svg class="h-5 w-5 text-accent-strong" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M12 21s-6-5.33-6-10a6 6 0 1 1 12 0c0 4.67-6 10-6 10Z" />
                                <circle cx="12" cy="11" r="2.2" fill="currentColor" />
                            </svg>
                        </span>
                        <span class="text-lg font-bold tracking-tight text-primary-dark">
                            ABSENSI<span class="text-accent-strong">.</span>
                        </span>
                    </a>

                    <h1 class="mt-7 text-2xl sm:text-[26px] font-bold leading-snug tracking-tight text-primary-dark">
                        Absensi kantor tercatat akurat dan
                        <span class="text-accent-strong">terverifikasi.</span>
                    </h1>

                    <p class="mt-3 text-sm leading-relaxed text-ink-muted">
                        Setiap absen masuk dan pulang diverifikasi dengan koordinat GPS kantor, foto kamera langsung ber-watermark, dan jam server WIB.
                    </p>
                </div>

                {{-- Product-specific GPS & live selfie diagram matching Dashboard palette --}}
                <div class="mt-8 hidden lg:flex flex-col items-center">
                    <svg class="w-full max-w-[260px] h-auto" viewBox="0 0 300 220" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
                        <path d="M18 192C18 175.431 31.4315 162 48 162C53.6 162 58.8 163.5 63.3 166.2C70.4 151.8 85.2 142 102.3 142C122.4 142 139.4 155.5 144.6 174C149.2 171.4 154.6 170 160.3 170C173.4 170 184.5 177.9 189.4 189.3C194.2 186.5 199.9 185 206 185C221.5 185 234.4 195.7 237.8 210H28C22.4 205.5 18 199.2 18 192Z" fill="#FFFFFF" />
                        <path d="M72 210C76.5 194.5 90.8 183 108 183C118.4 183 127.8 187.2 134.5 194C141.6 180.2 156 171 172.5 171C194.2 171 212.1 187.2 214.8 208.2C219.8 203.7 226.4 201 233.7 201C249.3 201 262 213.6 262 220H66C66 216.2 68.4 212.9 72 210Z" fill="#FFFFFF" />

                        <circle cx="150" cy="104" r="76" stroke="#4A5578" stroke-opacity="0.14" stroke-width="2" stroke-dasharray="5 5" />
                        <circle cx="150" cy="104" r="52" fill="#F5B195" fill-opacity="0.22" />

                        <rect x="96" y="24" width="108" height="156" rx="20" fill="#4A5578" />
                        <rect x="103" y="32" width="94" height="140" rx="14" fill="#FFFFFF" />
                        <rect x="136" y="38" width="28" height="4" rx="2" fill="#E2E6EE" />

                        <circle cx="150" cy="78" r="24" fill="#FDF0EA" />
                        <circle cx="150" cy="72" r="9" fill="#4A5578" />
                        <path d="M135 94C137.5 86.5 143 83 150 83C157 83 162.5 86.5 165 94" fill="#4A5578" />

                        <rect x="119" y="112" width="62" height="10" rx="5" fill="#EEF0F6" />
                        <rect x="128" y="128" width="44" height="7" rx="3.5" fill="#E2E6EE" />
                        <rect x="117" y="144" width="66" height="18" rx="9" fill="#F5B195" />
                        <path d="M144 153L148 157L156 149" stroke="#2D3652" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" />

                        <rect x="184" y="44" width="46" height="46" rx="12" fill="#2D3652" />
                        <path d="M207 78C207 78 197 69.8 197 62.5C197 57.25 201.48 53 207 53C212.52 53 217 57.25 217 62.5C217 69.8 207 78 207 78Z" fill="#F5B195" />
                        <circle cx="207" cy="62.5" r="3.5" fill="#2D3652" />

                        <rect x="64" y="110" width="46" height="46" rx="12" fill="#FFFFFF" stroke="#E2E6EE" stroke-width="1.5" />
                        <circle cx="87" cy="133" r="12" fill="#FDF0EA" stroke="#A84422" stroke-width="2" />
                        <path d="M87 127V133L91 136" stroke="#2D3652" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                    </svg>
                </div>
            </div>

            {{-- Right Login Form Panel --}}
            <div class="lg:col-span-7 bg-surface px-6 py-7 sm:px-12 sm:py-10 flex flex-col justify-between">
                <div class="flex items-center justify-between lg:justify-end gap-3 text-xs">
                    <span class="font-medium text-ink-muted">Waktu Server (WIB)</span>
                    <div
                        x-data="serverClock({{ $serverTimestampMs }})"
                        class="inline-flex items-center gap-2 rounded-xl bg-primary-soft px-3.5 py-2 font-bold text-primary-dark tabular-nums">
                        <span class="h-2 w-2 rounded-full bg-success" aria-hidden="true"></span>
                        <span x-text="formattedTime">{{ now()->format('H:i:s') }}</span>
                        <span class="text-[11px] font-semibold text-primary-dark">WIB</span>
                    </div>
                </div>

                <div
                    class="w-full max-w-[360px] mx-auto my-8 lg:my-6"
                    x-data="{
                        showPassword: false,
                        email: @js(old('email', '')),
                        password: '',
                        showDemo: false,
                        fillDemo(email) {
                            this.email = email;
                            this.password = 'password';
                        }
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

                    @if (app()->isLocal())
                    <div class="mt-6 border-t border-border pt-4">
                        <button
                            type="button"
                            @click="showDemo = !showDemo"
                            :aria-expanded="showDemo.toString()"
                            class="flex w-full items-center justify-between min-h-[44px] text-xs font-bold text-primary-dark hover:text-accent-strong transition cursor-pointer">
                            <span>Akses Cepat Akun Demo (Local)</span>
                            <svg class="h-4 w-4 transition-transform" :class="{ 'rotate-180': showDemo }" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                <path d="m6 9 6 6 6-6" />
                            </svg>
                        </button>

                        <div x-show="showDemo" x-cloak class="mt-2 grid grid-cols-1 gap-2">
                            @php
                            $demoAccounts = [
                            ['label' => 'Admin Sistem', 'email' => 'admin@absensi.test', 'tag' => 'Admin'],
                            ['label' => 'HRD Approver', 'email' => 'hrd@absensi.test', 'tag' => 'HRD'],
                            ['label' => 'Andi (Reguler)', 'email' => 'andi@absensi.test', 'tag' => 'EMP-001'],
                            ['label' => 'Rizky (Shift Malam)', 'email' => 'rizky@absensi.test', 'tag' => 'EMP-003'],
                            ['label' => 'Hendra (Lapangan)', 'email' => 'hendra@absensi.test', 'tag' => 'EMP-004'],
                            ];
                            @endphp
                            @foreach ($demoAccounts as $acc)
                            <button
                                type="button"
                                @click="fillDemo('{{ $acc['email'] }}')"
                                class="flex items-center justify-between min-h-[44px] rounded-xl bg-surface-muted hover:bg-accent-soft px-3.5 py-2 text-left text-xs transition cursor-pointer">
                                <span class="font-semibold text-primary-dark">{{ $acc['label'] }}</span>
                                <span class="rounded-md bg-surface px-2 py-0.5 text-[11px] font-bold text-primary-dark border border-border">
                                    {{ $acc['tag'] }}
                                </span>
                            </button>
                            @endforeach
                            <p class="mt-1 text-xs text-ink-muted text-center">
                                Kata sandi akun demo: <code class="font-bold text-primary-dark">password</code>
                            </p>
                        </div>
                    </div>
                    @endif
                </div>

                <div class="text-center text-xs text-ink-muted">
                    Kendala akses akun? Hubungi <span class="font-bold text-primary-dark">Tim HRD atau IT Support</span>
                </div>
            </div>
        </div>
    </div>
</x-layouts.guest>