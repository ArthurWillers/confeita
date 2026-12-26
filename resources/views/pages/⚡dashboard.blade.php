<?php

use App\Enums\OrderStatus;
use App\Models\BakerySetting;
use App\Models\Order;
use App\Services\OrderCapacityChecker;
use App\Support\Money;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts::app')] #[Title('Início')] class extends Component
{
    public function with(OrderCapacityChecker $capacityChecker): array
    {
        $todayOrders = Order::query()
            ->with(['customer', 'items'])
            ->whereDate('delivery_at', today())
            ->where('status', '!=', OrderStatus::Cancelled->value)
            ->orderBy('delivery_at')
            ->get();

        $pendingDepositsCents = (int) Order::query()
            ->where('status', '!=', OrderStatus::Cancelled->value)
            ->where('deposit_cents', '>', 0)
            ->whereNull('deposit_paid_at')
            ->sum('deposit_cents');

        return [
            'setting' => BakerySetting::current(),
            'todayOrders' => $todayOrders,
            'todayCapacity' => $capacityChecker->check(today()),
            'pendingDepositsCents' => $pendingDepositsCents,
            'money' => Money::class,
        ];
    }
};
?>

<div class="flex flex-col gap-5">
    <section class="flex flex-col gap-3 rounded-2xl border border-bakery-border bg-bakery-surface p-5">
        <div>
            <h1 class="text-2xl font-bold leading-tight text-bakery-ink">
                Olá{{ filled($setting->owner_name) ? ', '.$setting->owner_name : '' }}!
            </h1>
            <p class="mt-1 text-base text-bakery-muted tabular-nums">
                Hoje: {{ $todayCapacity['count'] }} de {{ $todayCapacity['limit'] }} encomendas.
                @if ($pendingDepositsCents > 0)
                    Sinais pendentes: {{ $money::format($pendingDepositsCents) }}.
                @endif
            </p>
        </div>

        <a
            href="{{ route('orders.create') }}"
            wire:navigate
            class="flex min-h-[52px] w-full items-center justify-center gap-2 rounded-xl bg-bakery-accent px-4 text-base font-semibold text-white transition hover:bg-bakery-accent-dark"
        >
            <flux:icon.plus variant="solid" class="size-5" />
            Nova encomenda
        </a>
    </section>

    <section class="flex flex-col gap-3">
        <div class="flex items-center justify-between">
            <h2 class="text-base font-bold text-bakery-ink">Para hoje</h2>
            <a href="{{ route('orders.index') }}" wire:navigate class="text-sm font-semibold text-bakery-accent hover:underline">
                Ver agenda
            </a>
        </div>

        @if ($todayOrders->isEmpty())
            <div class="rounded-2xl border border-bakery-border bg-bakery-surface p-5 text-sm text-bakery-muted">
                Nenhuma encomenda marcada para hoje.
            </div>
        @else
            <div class="divide-y divide-bakery-border overflow-hidden rounded-2xl border border-bakery-border bg-bakery-surface">
                @foreach ($todayOrders as $order)
                    <a
                        wire:key="home-order-{{ $order->id }}"
                        href="{{ route('orders.show', $order) }}"
                        wire:navigate
                        class="flex min-h-[64px] items-center justify-between gap-3 px-4 py-3 hover:bg-bakery-surface-muted"
                    >
                        <div class="min-w-0">
                            <p class="truncate text-base font-bold text-bakery-ink">{{ $order->customer->name }}</p>
                            <p class="truncate text-sm text-bakery-muted tabular-nums">
                                {{ $order->delivery_at->format('H:i') }} · {{ $order->items->pluck('product_name')->implode(', ') }}
                            </p>
                        </div>
                        <span class="shrink-0 rounded-full px-2.5 py-1 text-xs font-bold {{ $order->status->badgeClasses() }}">
                            {{ $order->status->label() }}
                        </span>
                    </a>
                @endforeach
            </div>
        @endif
    </section>

    <section class="grid grid-cols-2 gap-3">
        <a href="{{ route('customers.index') }}" wire:navigate class="flex min-h-[56px] items-center gap-3 rounded-2xl border border-bakery-border bg-bakery-surface px-4 text-sm font-bold text-bakery-ink hover:bg-bakery-surface-muted">
            <flux:icon.users variant="solid" class="size-5 shrink-0 text-bakery-success" />
            Clientes
        </a>
        <a href="{{ route('raffles.index') }}" wire:navigate class="flex min-h-[56px] items-center gap-3 rounded-2xl border border-bakery-border bg-bakery-surface px-4 text-sm font-bold text-bakery-ink hover:bg-bakery-surface-muted">
            <flux:icon.ticket variant="solid" class="size-5 shrink-0 text-bakery-warning" />
            Rifa
        </a>
    </section>
</div>
