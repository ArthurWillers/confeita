<?php

use App\Models\BakerySetting;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts::app')] #[Title('Início')] class extends Component
{
    public function with(): array
    {
        return [
            'setting' => BakerySetting::current(),
        ];
    }
};
?>

<div class="flex flex-col gap-5">
    <section class="rounded-2xl border border-bakery-border bg-bakery-surface p-5">
        <h1 class="text-2xl font-bold leading-tight text-bakery-ink">
            Olá{{ filled($setting->owner_name) ? ', '.$setting->owner_name : '' }}!
        </h1>
        <p class="mt-1 text-base text-bakery-muted">
            Limite configurado: {{ $setting->daily_order_limit }} encomendas por dia.
        </p>
    </section>

    <section class="flex flex-col gap-3">
        <h2 class="text-base font-bold text-bakery-ink">Atalhos rápidos</h2>

        <a
            href="{{ route('orders.index') }}"
            wire:navigate
            class="flex min-h-[64px] items-center justify-between gap-4 rounded-2xl border border-bakery-border bg-bakery-surface px-4 transition hover:bg-bakery-surface-muted"
        >
            <div class="flex items-center gap-3.5">
                <div class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-bakery-accent-soft text-bakery-accent">
                    <flux:icon.calendar-days variant="solid" class="size-6" />
                </div>
                <div>
                    <p class="text-base font-bold text-bakery-ink">Encomendas</p>
                    <p class="text-sm text-bakery-muted">Agenda do dia e da semana</p>
                </div>
            </div>
            <flux:icon.chevron-right variant="solid" class="size-5 shrink-0 text-bakery-muted" />
        </a>

        <a
            href="{{ route('customers.index') }}"
            wire:navigate
            class="flex min-h-[64px] items-center justify-between gap-4 rounded-2xl border border-bakery-border bg-bakery-surface px-4 transition hover:bg-bakery-surface-muted"
        >
            <div class="flex items-center gap-3.5">
                <div class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-bakery-success-soft text-bakery-success">
                    <flux:icon.users variant="solid" class="size-6" />
                </div>
                <div>
                    <p class="text-base font-bold text-bakery-ink">Clientes</p>
                    <p class="text-sm text-bakery-muted">Contatos e histórico de pedidos</p>
                </div>
            </div>
            <flux:icon.chevron-right variant="solid" class="size-5 shrink-0 text-bakery-muted" />
        </a>

        <a
            href="{{ route('raffles.index') }}"
            wire:navigate
            class="flex min-h-[64px] items-center justify-between gap-4 rounded-2xl border border-bakery-border bg-bakery-surface px-4 transition hover:bg-bakery-surface-muted"
        >
            <div class="flex items-center gap-3.5">
                <div class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-bakery-warning-soft text-bakery-warning">
                    <flux:icon.ticket variant="solid" class="size-6" />
                </div>
                <div>
                    <p class="text-base font-bold text-bakery-ink">Rifa e Pix premiado</p>
                    <p class="text-sm text-bakery-muted">Vender números e sortear</p>
                </div>
            </div>
            <flux:icon.chevron-right variant="solid" class="size-5 shrink-0 text-bakery-muted" />
        </a>
    </section>
</div>
