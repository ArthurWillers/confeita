<?php

use App\Enums\OrderStatus;
use App\Models\Customer;
use App\Models\Order;
use App\Support\Money;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts::app')] #[Title('Relatórios')] class extends Component
{
    public string $rankBy = 'value';

    public function with(): array
    {
        $monthOrders = Order::query()
            ->whereBetween('delivery_at', [now()->startOfMonth(), now()->endOfMonth()])
            ->whereIn('status', [
                OrderStatus::Confirmed->value,
                OrderStatus::Ready->value,
                OrderStatus::Delivered->value,
            ]);

        $monthSalesCents = (int) (clone $monthOrders)->sum('total_cents');
        $monthOrdersCount = (clone $monthOrders)->count();

        $weekOrdersCount = Order::query()
            ->whereBetween('delivery_at', [today()->startOfDay(), today()->addDays(7)->endOfDay()])
            ->where('status', '!=', OrderStatus::Cancelled->value)
            ->count();

        $pendingDeposits = Order::query()
            ->with('customer')
            ->where('status', '!=', OrderStatus::Cancelled->value)
            ->where('deposit_cents', '>', 0)
            ->whereNull('deposit_paid_at')
            ->orderBy('delivery_at')
            ->get();

        $pendingDepositsCents = (int) $pendingDeposits->sum('deposit_cents');

        $rankingQuery = Customer::query()
            ->whereHas('orders', fn ($q) => $q->where('status', '!=', OrderStatus::Cancelled->value))
            ->withCount(['orders as valid_orders_count' => fn ($q) => $q->where('status', '!=', OrderStatus::Cancelled->value)])
            ->withSum(['orders as valid_orders_total' => fn ($q) => $q->where('status', '!=', OrderStatus::Cancelled->value)], 'total_cents');

        $topCustomers = $this->rankBy === 'count'
            ? $rankingQuery->orderByDesc('valid_orders_count')->orderByDesc('valid_orders_total')->limit(10)->get()
            : $rankingQuery->orderByDesc('valid_orders_total')->orderByDesc('valid_orders_count')->limit(10)->get();

        return [
            'monthSalesCents' => $monthSalesCents,
            'monthOrdersCount' => $monthOrdersCount,
            'weekOrdersCount' => $weekOrdersCount,
            'pendingDeposits' => $pendingDeposits,
            'pendingDepositsCents' => $pendingDepositsCents,
            'topCustomers' => $topCustomers,
            'money' => Money::class,
        ];
    }
};
?>

<div class="flex flex-col gap-5">
    <section class="grid grid-cols-1 gap-3 sm:grid-cols-3">
        <div class="rounded-2xl border border-bakery-border bg-bakery-surface p-4">
            <p class="text-sm font-semibold text-bakery-muted">Vendas do mês</p>
            <p class="mt-1 text-2xl font-bold tabular-nums whitespace-nowrap text-bakery-accent">{{ $money::format($monthSalesCents) }}</p>
            <p class="mt-0.5 text-xs text-bakery-muted tabular-nums">{{ $monthOrdersCount }} {{ $monthOrdersCount === 1 ? 'encomenda' : 'encomendas' }}</p>
        </div>

        <div class="rounded-2xl border border-bakery-border bg-bakery-surface p-4">
            <p class="text-sm font-semibold text-bakery-muted">Próximos 7 dias</p>
            <p class="mt-1 text-2xl font-bold tabular-nums text-bakery-ink">{{ $weekOrdersCount }}</p>
            <p class="mt-0.5 text-xs text-bakery-muted">{{ $weekOrdersCount === 1 ? 'encomenda na agenda' : 'encomendas na agenda' }}</p>
        </div>

        <div class="rounded-2xl border border-bakery-border bg-bakery-surface p-4">
            <p class="text-sm font-semibold text-bakery-muted">Sinais a receber</p>
            <p class="mt-1 text-2xl font-bold tabular-nums whitespace-nowrap text-bakery-warning">{{ $money::format($pendingDepositsCents) }}</p>
            <p class="mt-0.5 text-xs text-bakery-muted tabular-nums">{{ $pendingDeposits->count() }} {{ $pendingDeposits->count() === 1 ? 'pendente' : 'pendentes' }}</p>
        </div>
    </section>

    <section class="flex flex-col gap-3 rounded-2xl border border-bakery-border bg-bakery-surface p-5">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h2 class="text-lg font-bold text-bakery-ink">Quem mais compra</h2>
            <div class="flex gap-1 rounded-lg bg-bakery-surface-muted p-1">
                <button
                    type="button"
                    wire:click="$set('rankBy', 'value')"
                    class="rounded-md px-3 py-1.5 text-xs font-bold {{ $rankBy === 'value' ? 'bg-bakery-surface text-bakery-ink shadow-xs' : 'text-bakery-muted' }}"
                >
                    Por valor
                </button>
                <button
                    type="button"
                    wire:click="$set('rankBy', 'count')"
                    class="rounded-md px-3 py-1.5 text-xs font-bold {{ $rankBy === 'count' ? 'bg-bakery-surface text-bakery-ink shadow-xs' : 'text-bakery-muted' }}"
                >
                    Por pedidos
                </button>
            </div>
        </div>

        @if ($topCustomers->isEmpty())
            <p class="text-sm text-bakery-muted">Ainda não há encomendas para montar o ranking.</p>
        @else
            <div class="divide-y divide-bakery-border">
                @foreach ($topCustomers as $index => $customer)
                    <a
                        wire:key="rank-cust-{{ $customer->id }}"
                        href="{{ route('customers.show', $customer) }}"
                        wire:navigate
                        class="flex min-h-[54px] items-center justify-between gap-3 py-2.5 hover:opacity-80"
                    >
                        <div class="flex min-w-0 items-center gap-3">
                            <span class="flex size-8 shrink-0 items-center justify-center rounded-lg bg-bakery-bg text-sm font-bold tabular-nums text-bakery-muted">
                                {{ $index + 1 }}
                            </span>
                            <div class="min-w-0">
                                <p class="truncate text-base font-semibold text-bakery-ink">{{ $customer->name }}</p>
                                <p class="text-xs text-bakery-muted tabular-nums">{{ $customer->valid_orders_count }} {{ $customer->valid_orders_count === 1 ? 'pedido' : 'pedidos' }}</p>
                            </div>
                        </div>
                        <span class="shrink-0 text-base font-bold tabular-nums text-bakery-accent">
                            {{ $money::format((int) ($customer->valid_orders_total ?? 0)) }}
                        </span>
                    </a>
                @endforeach
            </div>
        @endif
    </section>

    <section class="flex flex-col gap-3 rounded-2xl border border-bakery-border bg-bakery-surface p-5">
        <h2 class="text-lg font-bold text-bakery-ink">Sinais a receber</h2>

        @if ($pendingDeposits->isEmpty())
            <p class="text-sm font-semibold text-bakery-success">Nenhum sinal pendente por enquanto.</p>
        @else
            <div class="divide-y divide-bakery-border">
                @foreach ($pendingDeposits as $order)
                    <a
                        wire:key="pend-dep-{{ $order->id }}"
                        href="{{ route('orders.show', $order) }}"
                        wire:navigate
                        class="flex min-h-[54px] items-center justify-between gap-3 py-2.5 hover:opacity-80"
                    >
                        <div class="min-w-0">
                            <p class="truncate text-base font-semibold text-bakery-ink">{{ $order->customer->name }}</p>
                            <p class="text-xs text-bakery-muted tabular-nums">Entrega em {{ $order->delivery_at->format('d/m \à\s H:i') }}</p>
                        </div>
                        <span class="shrink-0 text-base font-bold tabular-nums text-bakery-warning">
                            {{ $money::format($order->deposit_cents) }}
                        </span>
                    </a>
                @endforeach
            </div>
        @endif
    </section>
</div>
