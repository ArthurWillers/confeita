@props(['title' => null, 'back' => null, 'showNav' => true])

@php
    $bakerySetting = \App\Models\BakerySetting::query()->first();
    $bakeryName = $bakerySetting?->displayBakeryName() ?? 'Confeita';
    $mobileNavItems = [
        ['label' => 'Início', 'route' => 'dashboard', 'pattern' => 'dashboard', 'icon' => 'home'],
        ['label' => 'Encomendas', 'route' => 'orders.index', 'pattern' => 'orders.*', 'icon' => 'calendar-days'],
        ['label' => 'Clientes', 'route' => 'customers.index', 'pattern' => 'customers.*', 'icon' => 'users'],
        ['label' => 'Rifa', 'route' => 'raffles.index', 'pattern' => 'raffles.*', 'icon' => 'ticket'],
        ['label' => 'Mais', 'route' => 'more', 'pattern' => 'more|products.*|ingredients.*|purchases.*|data.*|backup.*|menu.*|reports.*|bakery.settings|profile.edit|security.edit', 'icon' => 'squares-2x2'],
    ];
    $desktopNavItems = [
        ['label' => 'Início', 'route' => 'dashboard', 'pattern' => 'dashboard', 'icon' => 'home'],
        ['label' => 'Encomendas', 'route' => 'orders.index', 'pattern' => 'orders.*', 'icon' => 'calendar-days'],
        ['label' => 'Clientes', 'route' => 'customers.index', 'pattern' => 'customers.*', 'icon' => 'users'],
        ['label' => 'Produtos', 'route' => 'products.index', 'pattern' => 'products.*', 'icon' => 'cake'],
        ['label' => 'Insumos', 'route' => 'ingredients.index', 'pattern' => 'ingredients.*', 'icon' => 'archive-box'],
        ['label' => 'Compras', 'route' => 'purchases.index', 'pattern' => 'purchases.*', 'icon' => 'shopping-bag'],
        ['label' => 'Rifas', 'route' => 'raffles.index', 'pattern' => 'raffles.*', 'icon' => 'ticket'],
        ['label' => 'Cardápio PDF', 'route' => 'menu.index', 'pattern' => 'menu.*', 'icon' => 'document-arrow-down'],
        ['label' => 'Relatórios', 'route' => 'reports.index', 'pattern' => 'reports.*', 'icon' => 'chart-bar'],
        ['label' => 'Importar CSV', 'route' => 'data.index', 'pattern' => 'data.*', 'icon' => 'arrow-up-tray'],
        ['label' => 'Backup', 'route' => 'backup.index', 'pattern' => 'backup.*', 'icon' => 'arrow-down-tray'],
        ['label' => 'Configurações', 'route' => 'bakery.settings', 'pattern' => 'bakery.settings', 'icon' => 'cog-6-tooth'],
        ['label' => 'Minha conta', 'route' => 'profile.edit', 'pattern' => 'profile.edit|security.edit', 'icon' => 'user-circle'],
    ];
@endphp

<!DOCTYPE html>
<html lang="pt-BR">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-dvh bg-bakery-surface-muted/60 text-bakery-ink antialiased {{ $showNav ? 'lg:h-dvh lg:overflow-hidden' : '' }}">
        <div class="flex min-h-dvh flex-col {{ $showNav ? 'lg:h-dvh lg:flex-row lg:gap-2 lg:overflow-hidden lg:p-2' : '' }}">
            @if ($showNav)
                <aside class="hidden lg:flex lg:w-60 lg:shrink-0 lg:flex-col lg:justify-between lg:px-2 lg:py-3">
                    <div class="flex flex-col gap-5">
                        <a href="{{ route('dashboard') }}" wire:navigate class="flex items-center gap-2.5 rounded-xl px-2.5 py-1.5">
                            <div class="flex size-9 shrink-0 items-center justify-center rounded-xl bg-bakery-accent text-white">
                                <flux:icon.cake variant="solid" class="size-5" />
                            </div>
                            <div class="min-w-0">
                                <p class="truncate text-base font-bold leading-tight text-bakery-ink">{{ $bakeryName }}</p>
                                <p class="truncate text-xs text-bakery-muted">Confeita</p>
                            </div>
                        </a>

                        <nav aria-label="Menu principal" class="flex flex-col gap-0.5">
                            @foreach ($desktopNavItems as $item)
                                @php($isActive = request()->routeIs(...explode('|', $item['pattern'])))
                                <a
                                    href="{{ route($item['route']) }}"
                                    wire:navigate
                                    @if ($isActive) aria-current="page" @endif
                                    class="flex min-h-[42px] items-center gap-3 rounded-xl px-3 text-sm font-semibold transition {{ $isActive ? 'bg-bakery-surface text-bakery-accent shadow-xs ring-1 ring-bakery-border' : 'text-bakery-muted hover:bg-bakery-surface/70 hover:text-bakery-ink' }}"
                                >
                                    <flux:icon :name="$item['icon']" variant="solid" class="size-5 shrink-0" />
                                    <span class="truncate">{{ $item['label'] }}</span>
                                </a>
                            @endforeach
                        </nav>
                    </div>

                    <form method="POST" action="{{ route('logout') }}" class="px-1 pt-2">
                        @csrf
                        <button
                            type="submit"
                            class="flex min-h-[42px] w-full items-center gap-3 rounded-xl px-3 text-sm font-semibold text-bakery-muted transition hover:bg-bakery-danger-soft hover:text-bakery-danger"
                        >
                            <flux:icon.arrow-right-start-on-rectangle variant="solid" class="size-5 shrink-0" />
                            <span>Sair</span>
                        </button>
                    </form>
                </aside>
            @endif

            <header
                class="sticky top-0 z-30 border-b border-bakery-border bg-bakery-bg/95 backdrop-blur-xs {{ $showNav ? 'lg:hidden' : '' }}"
                style="padding-top: env(safe-area-inset-top, 0px); padding-left: env(safe-area-inset-left, 0px); padding-right: env(safe-area-inset-right, 0px);"
            >
                <div class="mx-auto flex h-14 max-w-2xl items-center justify-between gap-2.5 px-3.5 sm:px-4">
                    <div class="flex min-w-0 items-center gap-2.5">
                        @if ($back)
                            <a
                                href="{{ $back }}"
                                wire:navigate
                                aria-label="Voltar"
                                class="-ml-1.5 flex size-11 shrink-0 items-center justify-center rounded-xl text-bakery-ink transition hover:bg-bakery-surface-muted active:scale-95"
                            >
                                <flux:icon.chevron-left variant="solid" class="size-6" />
                            </a>
                        @else
                            <div class="flex size-9 shrink-0 items-center justify-center rounded-xl bg-bakery-accent text-white">
                                <flux:icon.cake variant="solid" class="size-5" />
                            </div>
                        @endif
                        <div class="min-w-0">
                            <p class="truncate text-base font-bold leading-tight text-bakery-ink">
                                {{ $title ?: $bakeryName }}
                            </p>
                            @if ($title && $title !== $bakeryName)
                                <p class="truncate text-xs leading-tight text-bakery-muted">{{ $bakeryName }}</p>
                            @endif
                        </div>
                    </div>
                </div>
            </header>

            <main
                id="main-content"
                class="px-safe-mobile flex-1 min-w-0 min-h-0 overflow-x-clip bg-bakery-bg pt-3.5 sm:pt-5 {{ $showNav ? 'pb-mobile-nav lg:overflow-y-auto lg:rounded-xl lg:border lg:border-bakery-border lg:px-8 lg:py-7 lg:pb-8' : 'pb-safe-standalone' }}"
            >
                <div class="mx-auto w-full {{ $showNav ? 'max-w-7xl' : 'max-w-2xl' }}">
                    @if (session('status'))
                        <div
                            role="status"
                            x-data="{ show: true }"
                            x-init="setTimeout(() => show = false, 4500)"
                            x-show="show"
                            x-transition.opacity.duration.300ms
                            class="mb-4 flex items-center justify-between gap-3 rounded-xl border border-bakery-success/30 bg-bakery-success-soft px-4 py-3 text-sm font-medium text-bakery-success"
                        >
                            <span class="flex items-center gap-2.5">
                                <flux:icon.check-circle variant="solid" class="size-5 shrink-0" />
                                <span>{{ session('status') }}</span>
                            </span>
                            <button type="button" x-on:click="show = false" aria-label="Fechar aviso" class="text-bakery-success/80 hover:text-bakery-success">
                                <flux:icon.x-mark variant="solid" class="size-4" />
                            </button>
                        </div>
                    @endif

                    {{ $slot }}
                </div>
            </main>
        </div>

        @if ($showNav)
            <nav
                aria-label="Navegação principal"
                class="fixed inset-x-0 bottom-0 z-40 border-t border-bakery-border bg-bakery-surface lg:hidden"
                style="padding-bottom: env(safe-area-inset-bottom, 0px); padding-left: env(safe-area-inset-left, 0px); padding-right: env(safe-area-inset-right, 0px);"
            >
                <div class="mx-auto grid h-[60px] max-w-2xl grid-cols-5">
                    @foreach ($mobileNavItems as $item)
                        @php($isActive = request()->routeIs(...explode('|', $item['pattern'])))
                        <a
                            href="{{ route($item['route']) }}"
                            wire:navigate
                            @if ($isActive) aria-current="page" @endif
                            class="relative flex min-h-[48px] flex-col items-center justify-center gap-0.5 px-1 text-[11px] font-semibold transition active:scale-95 {{ $isActive ? 'text-bakery-accent' : 'text-bakery-muted hover:text-bakery-ink' }}"
                        >
                            @if ($isActive)
                                <span aria-hidden="true" class="absolute inset-x-4 top-0 h-0.5 rounded-b-full bg-bakery-accent"></span>
                            @endif
                            <flux:icon :name="$item['icon']" variant="solid" class="size-5 shrink-0" />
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
