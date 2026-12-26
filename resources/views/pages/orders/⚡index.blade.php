<?php

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Services\OrderCapacityChecker;
use App\Support\Money;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts::app')] #[Title('Encomendas')] class extends Component
{
    public string $period = 'week';

    public string $status = 'active';

    /**
     * @return Collection<int, Order>
     */
    public function orders(): Collection
    {
        return Order::query()
            ->with(['customer', 'items'])
            ->when($this->period === 'today', fn ($q) => $q->whereDate('delivery_at', today()))
            ->when($this->period === 'week', fn ($q) => $q->whereBetween('delivery_at', [today()->startOfDay(), today()->addDays(7)->endOfDay()]))
            ->when($this->status === 'active', fn ($q) => $q->whereNotIn('status', [OrderStatus::Cancelled->value, OrderStatus::Delivered->value]))
            ->when(in_array($this->status, array_column(OrderStatus::cases(), 'value'), true), fn ($q) => $q->where('status', $this->status))
            ->orderBy('delivery_at')
            ->get();
    }

    public function with(OrderCapacityChecker $capacityChecker): array
    {
        return [
            'orders' => $this->orders(),
            'todayCapacity' => $capacityChecker->check(today()),
            'money' => Money::class,
        ];
    }
};
?>

<div class="flex flex-col gap-4">
    <div class="flex items-center justify-between gap-3">
        <div class="flex items-center gap-2 rounded-xl border px-3 py-2 text-sm font-semibold {{ $todayCapacity['is_full'] ? 'border-bakery-danger/40 bg-bakery-danger-soft text-bakery-danger' : 'border-bakery-border bg-bakery-surface text-bakery-ink' }}">
            <flux:icon.calendar-days variant="solid" class="size-5 shrink-0" />
            <span class="tabular-nums">
                Hoje: {{ $todayCapacity['count'] }}/{{ $todayCapacity['limit'] }}
                {{ $todayCapacity['is_full'] ? '(cheio)' : '' }}
            </span>
        </div>

        <a
            href="{{ route('orders.create') }}"
            wire:navigate
            class="inline-flex min-h-[48px] shrink-0 items-center justify-center gap-1.5 rounded-xl bg-bakery-accent px-4 text-base font-semibold text-white transition hover:bg-bakery-accent-dark"
        >
            <flux:icon.plus variant="solid" class="size-5" />
            Nova
        </a>
    </div>

    <div class="grid grid-cols-3 gap-2">
        @foreach (['today' => 'Hoje', 'week' => 'Semana', 'all' => 'Todas'] as $key => $label)
            <button
                type="button"
                wire:click="$set('period', '{{ $key }}')"
                class="min-h-[44px] rounded-xl border text-sm font-semibold transition {{ $period === $key ? 'border-bakery-accent bg-bakery-accent text-white' : 'border-bakery-border bg-bakery-surface text-bakery-ink' }}"
            >
                {{ $label }}
            </button>
        @endforeach
    </div>

    <div class="flex flex-wrap gap-2">
        @foreach (['active' => 'Em aberto', 'all' => 'Todos', 'pending' => 'Pedido', 'confirmed' => 'Confirmado', 'ready' => 'Pronto', 'delivered' => 'Entregue'] as $key => $label)
            <button
                type="button"
                wire:click="$set('status', '{{ $key }}')"
                class="min-h-[40px] rounded-full border px-3.5 text-xs font-semibold transition {{ $status === $key ? 'border-bakery-ink bg-bakery-ink text-white' : 'border-bakery-border bg-bakery-surface text-bakery-muted' }}"
            >
                {{ $label }}
            </button>
        @endforeach
    </div>

    @if ($orders->isEmpty())
        <div class="rounded-2xl border border-bakery-border bg-bakery-surface p-8 text-center">
            <div class="mx-auto mb-3 flex size-12 items-center justify-center rounded-xl bg-bakery-surface-muted text-bakery-muted">
                <flux:icon.calendar-days variant="solid" class="size-6" />
            </div>
            <p class="text-base font-bold text-bakery-ink">Nenhuma encomenda neste filtro</p>
            <p class="mt-1 text-sm text-bakery-muted">Toque em Nova para anotar um pedido.</p>
        </div>
    @else
        <div class="flex flex-col gap-3">
            @foreach ($orders as $order)
                <a
                    wire:key="order-{{ $order->id }}"
                    href="{{ route('orders.show', $order) }}"
                    wire:navigate
                    class="flex flex-col gap-2.5 rounded-2xl border border-bakery-border bg-bakery-surface p-4 transition hover:bg-bakery-surface-muted"
                >
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0 flex-1">
                            <p class="text-sm font-bold text-bakery-accent tabular-nums">
                                {{ $order->delivery_at->format('d/m \à\s H:i') }} · {{ $order->delivery_type->label() }}
                            </p>
                            <p class="mt-0.5 truncate text-lg font-bold text-bakery-ink">{{ $order->customer->name }}</p>
                        </div>
                        <span class="shrink-0 rounded-full px-3 py-1 text-xs font-bold {{ $order->status->badgeClasses() }}">
                            {{ $order->status->label() }}
                        </span>
                    </div>

                    <p class="text-sm text-bakery-muted">
                        {{ $order->items->map(fn ($item) => $item->formattedQuantity().' '.$item->unit.' '.$item->product_name)->implode(', ') }}
                    </p>

                    <div class="flex flex-wrap items-center justify-between gap-2 border-t border-bakery-border/70 pt-2.5 text-sm">
                        <span class="font-bold text-bakery-ink tabular-nums whitespace-nowrap">Total: {{ $money::format($order->total_cents) }}</span>
                        @if ($order->deposit_cents > 0)
                            <span class="font-semibold whitespace-nowrap {{ $order->isDepositPaid() ? 'text-bakery-success' : 'text-bakery-warning' }}">
                                {{ $order->isDepositPaid() ? 'Sinal pago' : 'Sinal pendente: '.$money::format($order->deposit_cents) }}
                            </span>
                        @endif
                    </div>
                </a>
            @endforeach
        </div>
    @endif
</div>
