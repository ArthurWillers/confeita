<div class="flex flex-col gap-5">
    <div class="grid grid-cols-2 gap-2">
        <a
            href="{{ route('profile.edit') }}"
            wire:navigate
            class="flex min-h-[48px] items-center justify-center rounded-xl border text-base font-semibold transition {{ request()->routeIs('profile.edit') ? 'border-bakery-accent bg-bakery-accent text-white' : 'border-bakery-border bg-bakery-surface text-bakery-ink' }}"
        >
            {{ __('Profile') }}
        </a>
        <a
            href="{{ route('security.edit') }}"
            wire:navigate
            class="flex min-h-[48px] items-center justify-center rounded-xl border text-base font-semibold transition {{ request()->routeIs('security.edit') ? 'border-bakery-accent bg-bakery-accent text-white' : 'border-bakery-border bg-bakery-surface text-bakery-ink' }}"
        >
            {{ __('Security') }}
        </a>
    </div>

    <div class="rounded-2xl border border-bakery-border bg-bakery-surface p-5">
        @if (filled($heading ?? null))
            <h2 class="text-xl font-bold text-bakery-ink">{{ $heading }}</h2>
        @endif
        @if (filled($subheading ?? null))
            <p class="mt-1 text-sm text-bakery-muted">{{ $subheading }}</p>
        @endif

        <div class="mt-5">
            {{ $slot }}
        </div>
    </div>
</div>
