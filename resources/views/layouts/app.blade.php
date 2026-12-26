@props(['title' => null, 'back' => null, 'showNav' => true])

@php
    $bakeryName = \App\Models\BakerySetting::query()->value('bakery_name') ?: 'Confeita';
    $navItems = [
        ['label' => 'Início', 'route' => 'dashboard', 'pattern' => 'dashboard', 'icon' => 'home'],
        ['label' => 'Encomendas', 'route' => 'orders.index', 'pattern' => 'orders.*', 'icon' => 'calendar-days'],
        ['label' => 'Clientes', 'route' => 'customers.index', 'pattern' => 'customers.*', 'icon' => 'users'],
        ['label' => 'Rifa', 'route' => 'raffles.index', 'pattern' => 'raffles.*', 'icon' => 'ticket'],
        ['label' => 'Mais', 'route' => 'more', 'pattern' => 'more|products.*|menu.*|reports.*|bakery.settings|profile.edit|appearance.edit|security.edit', 'icon' => 'squares-2x2'],
    ];
@endphp

<!DOCTYPE html>
<html lang="pt-BR">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-bakery-bg text-bakery-ink antialiased">
        <header class="sticky top-0 z-30 border-b border-bakery-border bg-bakery-bg/95 backdrop-blur-xs">
            <div class="mx-auto flex h-16 max-w-2xl items-center justify-between gap-3 px-4">
                <div class="flex min-w-0 items-center gap-2.5">
                    @if ($back)
                        <a
                            href="{{ $back }}"
                            wire:navigate
                            aria-label="Voltar"
                            class="flex size-12 shrink-0 items-center justify-center rounded-xl text-bakery-ink transition hover:bg-bakery-surface-muted"
                        >
                            <flux:icon.chevron-left variant="solid" class="size-6" />
                        </a>
                    @else
                        <div class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-bakery-accent text-white">
                            <flux:icon.cake variant="solid" class="size-6" />
                        </div>
                    @endif
                    <div class="min-w-0">
                        <p class="truncate text-lg font-bold leading-tight text-bakery-ink">
                            {{ $title ?: $bakeryName }}
                        </p>
                        @if ($title && $title !== $bakeryName)
                            <p class="truncate text-xs text-bakery-muted">{{ $bakeryName }}</p>
                        @endif
                    </div>
                </div>
            </div>
        </header>

        <main class="mx-auto w-full max-w-2xl px-4 pt-5 {{ $showNav ? 'pb-28' : 'pb-10' }}">
            @if (session('status'))
                <div role="status" class="mb-4 flex items-center gap-3 rounded-xl border border-bakery-success/30 bg-bakery-success-soft px-4 py-3 text-sm font-medium text-bakery-success">
                    <flux:icon.check-circle variant="solid" class="size-5 shrink-0" />
                    <span>{{ session('status') }}</span>
                </div>
            @endif

            {{ $slot }}
        </main>

        @if ($showNav)
            <nav
                aria-label="Navegação principal"
                class="fixed inset-x-0 bottom-0 z-40 border-t border-bakery-border bg-bakery-surface"
                style="padding-bottom: env(safe-area-inset-bottom, 0px);"
            >
                <div class="mx-auto grid h-[68px] max-w-2xl grid-cols-5">
                    @foreach ($navItems as $item)
                        @php($isActive = request()->routeIs(...explode('|', $item['pattern'])))
                        <a
                            href="{{ route($item['route']) }}"
                            wire:navigate
                            @if ($isActive) aria-current="page" @endif
                            class="flex min-h-[48px] flex-col items-center justify-center gap-1 px-1 text-[11px] font-semibold transition {{ $isActive ? 'text-bakery-accent' : 'text-bakery-muted hover:text-bakery-ink' }}"
                        >
                            <flux:icon :name="$item['icon']" variant="solid" class="size-6 shrink-0" />
                            <span class="truncate">{{ $item['label'] }}</span>
                        </a>
                    @endforeach
                </div>
            </nav>
        @endif

        <flux:toast position="top center" />
        @fluxScripts
    </body>
</html>
