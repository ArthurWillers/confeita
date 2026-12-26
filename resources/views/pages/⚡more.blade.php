<?php

use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts::app')] #[Title('Mais')] class extends Component {};
?>

<div class="flex flex-col gap-3">
    <x-pwa-install />

    <a
        href="{{ route('products.index') }}"
        wire:navigate
        class="flex min-h-[60px] items-center justify-between rounded-2xl border border-bakery-border bg-bakery-surface px-4 text-base font-semibold text-bakery-ink transition hover:bg-bakery-surface-muted"
    >
        <span class="flex items-center gap-3">
            <flux:icon.cake variant="solid" class="size-6 text-bakery-accent" />
            Produtos e receitas
        </span>
        <flux:icon.chevron-right variant="solid" class="size-5 text-bakery-muted" />
    </a>

    <a
        href="{{ route('ingredients.index') }}"
        wire:navigate
        class="flex min-h-[60px] items-center justify-between rounded-2xl border border-bakery-border bg-bakery-surface px-4 text-base font-semibold text-bakery-ink transition hover:bg-bakery-surface-muted"
    >
        <span class="flex items-center gap-3">
            <flux:icon.archive-box variant="solid" class="size-6 text-bakery-accent" />
            Insumos (preço da embalagem)
        </span>
        <flux:icon.chevron-right variant="solid" class="size-5 text-bakery-muted" />
    </a>

    <a
        href="{{ route('purchases.index') }}"
        wire:navigate
        class="flex min-h-[60px] items-center justify-between rounded-2xl border border-bakery-border bg-bakery-surface px-4 text-base font-semibold text-bakery-ink transition hover:bg-bakery-surface-muted"
    >
        <span class="flex items-center gap-3">
            <flux:icon.shopping-bag variant="solid" class="size-6 text-bakery-accent" />
            Compras de insumos
        </span>
        <flux:icon.chevron-right variant="solid" class="size-5 text-bakery-muted" />
    </a>

    <a
        href="{{ route('menu.index') }}"
        wire:navigate
        class="flex min-h-[60px] items-center justify-between rounded-2xl border border-bakery-border bg-bakery-surface px-4 text-base font-semibold text-bakery-ink transition hover:bg-bakery-surface-muted"
    >
        <span class="flex items-center gap-3">
            <flux:icon.document-arrow-down variant="solid" class="size-6 text-bakery-accent" />
            Cardápio em PDF
        </span>
        <flux:icon.chevron-right variant="solid" class="size-5 text-bakery-muted" />
    </a>

    <a
        href="{{ route('reports.index') }}"
        wire:navigate
        class="flex min-h-[60px] items-center justify-between rounded-2xl border border-bakery-border bg-bakery-surface px-4 text-base font-semibold text-bakery-ink transition hover:bg-bakery-surface-muted"
    >
        <span class="flex items-center gap-3">
            <flux:icon.chart-bar variant="solid" class="size-6 text-bakery-success" />
            Relatórios
        </span>
        <flux:icon.chevron-right variant="solid" class="size-5 text-bakery-muted" />
    </a>

    <a
        href="{{ route('data.index') }}"
        wire:navigate
        class="flex min-h-[60px] items-center justify-between rounded-2xl border border-bakery-border bg-bakery-surface px-4 text-base font-semibold text-bakery-ink transition hover:bg-bakery-surface-muted"
    >
        <span class="flex items-center gap-3">
            <flux:icon.arrow-up-tray variant="solid" class="size-6 text-bakery-accent" />
            Importar e exportar CSV
        </span>
        <flux:icon.chevron-right variant="solid" class="size-5 text-bakery-muted" />
    </a>

    <a
        href="{{ route('backup.index') }}"
        wire:navigate
        class="flex min-h-[60px] items-center justify-between rounded-2xl border border-bakery-border bg-bakery-surface px-4 text-base font-semibold text-bakery-ink transition hover:bg-bakery-surface-muted"
    >
        <span class="flex items-center gap-3">
            <flux:icon.arrow-down-tray variant="solid" class="size-6 text-bakery-accent" />
            Backup
        </span>
        <flux:icon.chevron-right variant="solid" class="size-5 text-bakery-muted" />
    </a>

    <a
        href="{{ route('bakery.settings') }}"
        wire:navigate
        class="flex min-h-[60px] items-center justify-between rounded-2xl border border-bakery-border bg-bakery-surface px-4 text-base font-semibold text-bakery-ink transition hover:bg-bakery-surface-muted"
    >
        <span class="flex items-center gap-3">
            <flux:icon.cog-6-tooth variant="solid" class="size-6 text-bakery-muted" />
            Configurações da confeitaria
        </span>
        <flux:icon.chevron-right variant="solid" class="size-5 text-bakery-muted" />
    </a>

    <a
        href="{{ route('profile.edit') }}"
        wire:navigate
        class="flex min-h-[60px] items-center justify-between rounded-2xl border border-bakery-border bg-bakery-surface px-4 text-base font-semibold text-bakery-ink transition hover:bg-bakery-surface-muted"
    >
        <span class="flex items-center gap-3">
            <flux:icon.user-circle variant="solid" class="size-6 text-bakery-muted" />
            Minha conta
        </span>
        <flux:icon.chevron-right variant="solid" class="size-5 text-bakery-muted" />
    </a>

    <form method="POST" action="{{ route('logout') }}" class="pt-3">
        @csrf
        <flux:button type="submit" icon="arrow-right-start-on-rectangle" icon:variant="solid" class="w-full !text-bakery-danger font-semibold">
            Sair
        </flux:button>
    </form>
</div>
