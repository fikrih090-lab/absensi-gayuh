@props(['class' => ''])

<button
    type="button"
    x-data
    @click="$store.theme.toggle()"
    :aria-pressed="$store.theme.isDark.toString()"
    :aria-label="$store.theme.isDark ? 'Ganti ke mode terang' : 'Ganti ke mode gelap'"
    :title="$store.theme.isDark ? 'Ganti ke mode terang' : 'Ganti ke mode gelap'"
    {{ $attributes->merge([
        'class' => trim('flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-surface-muted border border-border text-primary-dark hover:bg-primary-soft transition cursor-pointer ' . $class),
    ]) }}
>
    <svg
        x-show="!$store.theme.isDark"
        class="h-[18px] w-[18px]"
        viewBox="0 0 24 24"
        fill="none"
        stroke="currentColor"
        stroke-width="2"
        stroke-linecap="round"
        stroke-linejoin="round"
        aria-hidden="true"
    >
        <path d="M12 3a6 6 0 0 0 9 9 9 9 0 1 1-9-9Z" />
    </svg>

    <svg
        x-show="$store.theme.isDark"
        x-cloak
        class="h-[18px] w-[18px] text-accent"
        viewBox="0 0 24 24"
        fill="none"
        stroke="currentColor"
        stroke-width="2"
        stroke-linecap="round"
        stroke-linejoin="round"
        aria-hidden="true"
    >
        <circle cx="12" cy="12" r="4" />
        <path d="M12 2v2" />
        <path d="M12 20v2" />
        <path d="m4.93 4.93 1.41 1.41" />
        <path d="m17.66 17.66 1.41 1.41" />
        <path d="M2 12h2" />
        <path d="M20 12h2" />
        <path d="m6.34 17.66-1.41 1.41" />
        <path d="m19.07 4.93-1.41 1.41" />
    </svg>
</button>
