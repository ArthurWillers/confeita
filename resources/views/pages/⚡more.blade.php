<?php

use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts::app')] #[Title('Mais')] class extends Component {};
?>

<div class="flex flex-col gap-4">
    <x-pwa-install />

    <section class="flex flex-col gap-1.5">
        <h2 class="px-1 text-xs font-semibold uppercase tracking-wide text-bakery-muted">Catálogo e estoque</h2>
        <div class="divide-y divide-bakery-border overflow-hidden rounded-2xl border border-bakery-border bg-bakery-surface">
            <a
                href="{{ route('products.index') }}"
                wire:navigate
                class="flex min-h-[52px] items-center justify-between gap-3 px-4 py-2.5 text-base font-semibold text-bakery-ink transition hover:bg-bakery-surface-muted active:bg-bakery-surface-muted"
            >
                <span class="flex min-w-0 items-center gap-3">
                    <flux:icon.cake variant="solid" class="size-5 shrink-0 text-bakery-accent" />
                    <span class="truncate">Produtos e receitas</span>
                </span>
                <flux:icon.chevron-right variant="solid" class="size-5 shrink-0 text-bakery-muted" />
            </a>

            <a
                href="{{ route('ingredients.index') }}"
                wire:navigate
                class="flex min-h-[52px] items-center justify-between gap-3 px-4 py-2.5 text-base font-semibold text-bakery-ink transition hover:bg-bakery-surface-muted active:bg-bakery-surface-muted"
            >
                <span class="flex min-w-0 items-center gap-3">
                    <flux:icon.archive-box variant="solid" class="size-5 shrink-0 text-bakery-accent" />
                    <span class="truncate">Insumos (preço da embalagem)</span>
                </span>
                <flux:icon.chevron-right variant="solid" class="size-5 shrink-0 text-bakery-muted" />
            </a>

            <a
                href="{{ route('purchases.index') }}"
                wire:navigate
                class="flex min-h-[52px] items-center justify-between gap-3 px-4 py-2.5 text-base font-semibold text-bakery-ink transition hover:bg-bakery-surface-muted active:bg-bakery-surface-muted"
            >
                <span class="flex min-w-0 items-center gap-3">
                    <flux:icon.shopping-bag variant="solid" class="size-5 shrink-0 text-bakery-accent" />
                    <span class="truncate">Compras de insumos</span>
                </span>
                <flux:icon.chevron-right variant="solid" class="size-5 shrink-0 text-bakery-muted" />
            </a>
        </div>
    </section>

    <section class="flex flex-col gap-1.5">
        <h2 class="px-1 text-xs font-semibold uppercase tracking-wide text-bakery-muted">Vendas e arquivos</h2>
        <div class="divide-y divide-bakery-border overflow-hidden rounded-2xl border border-bakery-border bg-bakery-surface">
            <a
                href="{{ route('menu.index') }}"
                wire:navigate
                class="flex min-h-[52px] items-center justify-between gap-3 px-4 py-2.5 text-base font-semibold text-bakery-ink transition hover:bg-bakery-surface-muted active:bg-bakery-surface-muted"
            >
                <span class="flex min-w-0 items-center gap-3">
                    <flux:icon.document-arrow-down variant="solid" class="size-5 shrink-0 text-bakery-accent" />
                    <span class="truncate">Cardápio em PDF</span>
                </span>
                <flux:icon.chevron-right variant="solid" class="size-5 shrink-0 text-bakery-muted" />
            </a>

            <a
                href="{{ route('reports.index') }}"
                wire:navigate
                class="flex min-h-[52px] items-center justify-between gap-3 px-4 py-2.5 text-base font-semibold text-bakery-ink transition hover:bg-bakery-surface-muted active:bg-bakery-surface-muted"
            >
                <span class="flex min-w-0 items-center gap-3">
                    <flux:icon.chart-bar variant="solid" class="size-5 shrink-0 text-bakery-success" />
                    <span class="truncate">Relatórios</span>
                </span>
                <flux:icon.chevron-right variant="solid" class="size-5 shrink-0 text-bakery-muted" />
            </a>

            <a
                href="{{ route('data.index') }}"
                wire:navigate
                class="flex min-h-[52px] items-center justify-between gap-3 px-4 py-2.5 text-base font-semibold text-bakery-ink transition hover:bg-bakery-surface-muted active:bg-bakery-surface-muted"
            >
                <span class="flex min-w-0 items-center gap-3">
                    <flux:icon.arrow-up-tray variant="solid" class="size-5 shrink-0 text-bakery-accent" />
                    <span class="truncate">Importar e exportar CSV</span>
                </span>
                <flux:icon.chevron-right variant="solid" class="size-5 shrink-0 text-bakery-muted" />
            </a>

            <a
                href="{{ route('backup.index') }}"
                wire:navigate
                class="flex min-h-[52px] items-center justify-between gap-3 px-4 py-2.5 text-base font-semibold text-bakery-ink transition hover:bg-bakery-surface-muted active:bg-bakery-surface-muted"
            >
                <span class="flex min-w-0 items-center gap-3">
                    <flux:icon.arrow-down-tray variant="solid" class="size-5 shrink-0 text-bakery-accent" />
                    <span class="truncate">Backup</span>
                </span>
                <flux:icon.chevron-right variant="solid" class="size-5 shrink-0 text-bakery-muted" />
            </a>
        </div>
    </section>

    <section class="flex flex-col gap-1.5">
        <h2 class="px-1 text-xs font-semibold uppercase tracking-wide text-bakery-muted">Conta e ajustes</h2>
        <div class="divide-y divide-bakery-border overflow-hidden rounded-2xl border border-bakery-border bg-bakery-surface">
            <a
                href="{{ route('bakery.settings') }}"
                wire:navigate
                class="flex min-h-[52px] items-center justify-between gap-3 px-4 py-2.5 text-base font-semibold text-bakery-ink transition hover:bg-bakery-surface-muted active:bg-bakery-surface-muted"
            >
                <span class="flex min-w-0 items-center gap-3">
                    <flux:icon.cog-6-tooth variant="solid" class="size-5 shrink-0 text-bakery-muted" />
                    <span class="truncate">Configurações da confeitaria</span>
                </span>
                <flux:icon.chevron-right variant="solid" class="size-5 shrink-0 text-bakery-muted" />
            </a>

            <a
                href="{{ route('profile.edit') }}"
                wire:navigate
                class="flex min-h-[52px] items-center justify-between gap-3 px-4 py-2.5 text-base font-semibold text-bakery-ink transition hover:bg-bakery-surface-muted active:bg-bakery-surface-muted"
            >
                <span class="flex min-w-0 items-center gap-3">
                    <flux:icon.user-circle variant="solid" class="size-5 shrink-0 text-bakery-muted" />
                    <span class="truncate">Minha conta</span>
                </span>
                <flux:icon.chevron-right variant="solid" class="size-5 shrink-0 text-bakery-muted" />
            </a>
        </div>
    </section>

    <form method="POST" action="{{ route('logout') }}" class="pt-1">
        @csrf
        <flux:button type="submit" icon="arrow-right-start-on-rectangle" icon:variant="solid" class="w-full !text-bakery-danger font-semibold">
            Sair
        </flux:button>
    </form>
</div>
