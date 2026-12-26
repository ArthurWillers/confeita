<?php

use App\Enums\OrderStatus;
use App\Enums\RaffleTicketStatus;
use App\Models\Customer;
use App\Models\Order;
use App\Models\RaffleTicket;
use App\Services\RecipeCostCalculator;
use App\Support\Money;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts::app')] #[Title('Relatórios')] class extends Component
{
    public string $period = 'this_month';

    public string $rankBy = 'value';

    public function with(RecipeCostCalculator $calculator): array
    {
        [$rangeStart, $rangeEnd] = match ($this->period) {
            'last_month' => [now()->subMonthNoOverflow()->startOfMonth(), now()->subMonthNoOverflow()->endOfMonth()],
            'last_30_days' => [today()->subDays(29)->startOfDay(), now()->endOfDay()],
            default => [now()->startOfMonth(), now()->endOfMonth()],
        };

        $validStatuses = [
            OrderStatus::Confirmed->value,
            OrderStatus::Preparing->value,
            OrderStatus::Ready->value,
            OrderStatus::Delivered->value,
        ];

        $periodOrders = Order::query()
            ->with(['items.product.ingredients.ingredient'])
            ->whereBetween('delivery_at', [$rangeStart, $rangeEnd])
            ->whereIn('status', $validStatuses)
            ->get();

        $orderSalesCents = (int) $periodOrders->sum('total_cents');
        $ordersCount = $periodOrders->count();

        $raffleSalesCents = (int) RaffleTicket::query()
            ->join('raffles', 'raffles.id', '=', 'raffle_tickets.raffle_id')
            ->where('raffle_tickets.status', RaffleTicketStatus::Paid->value)
            ->whereBetween('raffle_tickets.paid_at', [$rangeStart, $rangeEnd])
            ->sum('raffles.ticket_price_cents');

        $totalSalesCents = $orderSalesCents + $raffleSalesCents;

        // Lucro estimado a partir da ficha técnica dos produtos vendidos
        $estimatedCostCents = 0;
        $ordersWithCostCents = 0;
        $productCostCache = [];

        foreach ($periodOrders as $order) {
            foreach ($order->items as $item) {
                if ($item->product_id === null || $item->product === null) {
                    continue;
                }

                if (! array_key_exists($item->product_id, $productCostCache)) {
                    $calc = $calculator->calculate($item->product);
                    $productCostCache[$item->product_id] = $calc['unit_cost_cents'];
                }

                $unitCost = $productCostCache[$item->product_id];
                if ($unitCost > 0) {
                    $ordersWithCostCents += $item->subtotal_cents;
                    $estimatedCostCents += (int) round($item->quantity * $unitCost);
                }
            }
        }

        $estimatedProfitCents = ($ordersWithCostCents - $estimatedCostCents) + $raffleSalesCents;

        $pendingDeposits = Order::query()
            ->with('customer')
            ->where('status', '!=', OrderStatus::Cancelled->value)
            ->where('deposit_cents', '>', 0)
            ->whereNull('deposit_paid_at')
            ->orderBy('delivery_at')
            ->get();

        $pendingDepositsCents = (int) $pendingDeposits->sum('deposit_cents');

        $pendingBalances = Order::query()
            ->with('customer')
            ->whereNotIn('status', [OrderStatus::Cancelled->value, OrderStatus::Delivered->value])
            ->orderBy('delivery_at')
            ->get()
            ->filter(fn (Order $order): bool => $order->remainingCents() > 0 && ($order->isDepositPaid() || $order->deposit_cents === 0))
            ->values();

        $pendingBalancesCents = (int) $pendingBalances->sum(fn (Order $order): int => $order->remainingCents());

        $rankingQuery = Customer::query()
            ->whereHas('orders', fn ($q) => $q->where('status', '!=', OrderStatus::Cancelled->value))
            ->withCount(['orders as valid_orders_count' => fn ($q) => $q->where('status', '!=', OrderStatus::Cancelled->value)])
            ->withSum(['orders as valid_orders_total' => fn ($q) => $q->where('status', '!=', OrderStatus::Cancelled->value)], 'total_cents');

        $topCustomers = $this->rankBy === 'count'
            ? $rankingQuery->orderByDesc('valid_orders_count')->orderByDesc('valid_orders_total')->limit(10)->get()
            : $rankingQuery->orderByDesc('valid_orders_total')->orderByDesc('valid_orders_count')->limit(10)->get();

        return [
            'orderSalesCents' => $orderSalesCents,
            'raffleSalesCents' => $raffleSalesCents,
            'totalSalesCents' => $totalSalesCents,
            'ordersCount' => $ordersCount,
            'estimatedProfitCents' => $estimatedProfitCents,
            'estimatedCostCents' => $estimatedCostCents,
            'pendingDeposits' => $pendingDeposits,
            'pendingDepositsCents' => $pendingDepositsCents,
            'pendingBalances' => $pendingBalances,
            'pendingBalancesCents' => $pendingBalancesCents,
            'totalReceivableCents' => $pendingDepositsCents + $pendingBalancesCents,
            'topCustomers' => $topCustomers,
            'money' => Money::class,
        ];
    }
};
?>

<div class="flex flex-col gap-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-2xl font-bold tracking-tight text-bakery-ink">Relatórios</h1>

        <div class="flex rounded-xl border border-bakery-border bg-bakery-surface p-1">
            @foreach (['this_month' => 'Este mês', 'last_month' => 'Mês passado', 'last_30_days' => '30 dias'] as $key => $label)
                <button
                    type="button"
                    wire:click="$set('period', '{{ $key }}')"
                    class="min-h-[38px] rounded-lg px-3 text-xs font-semibold transition {{ $period === $key ? 'bg-bakery-ink text-white' : 'text-bakery-muted hover:text-bakery-ink' }}"
                >
                    {{ $label }}
                </button>
            @endforeach
        </div>
    </div>

    <section class="grid grid-cols-1 divide-y divide-bakery-border overflow-hidden rounded-xl border border-bakery-border bg-bakery-surface md:grid-cols-3 md:divide-x md:divide-y-0">
        <div class="p-5">
            <p class="text-xs font-semibold text-bakery-muted">Total em vendas</p>
            <p class="mt-1 text-2xl font-bold tabular-nums whitespace-nowrap text-bakery-accent">{{ $money::format($totalSalesCents) }}</p>
            <p class="mt-1 text-xs text-bakery-muted tabular-nums">
                Encomendas: {{ $money::format($orderSalesCents) }} ({{ $ordersCount }})
                @if ($raffleSalesCents > 0)
                    · Rifas: {{ $money::format($raffleSalesCents) }}
                @endif
            </p>
        </div>

        <div class="p-5">
            <p class="text-xs font-semibold text-bakery-muted">Lucro estimado</p>
            <p class="mt-1 text-2xl font-bold tabular-nums whitespace-nowrap {{ $estimatedProfitCents >= 0 ? 'text-bakery-success' : 'text-bakery-danger' }}">
                {{ $money::format($estimatedProfitCents) }}
            </p>
            <p class="mt-1 text-xs text-bakery-muted tabular-nums">
                @if ($estimatedCostCents > 0)
                    Custo das receitas: {{ $money::format($estimatedCostCents) }}
                @else
                    Baseado nas fichas técnicas cadastradas
                @endif
            </p>
        </div>

        <div class="p-5">
            <p class="text-xs font-semibold text-bakery-muted">Total a receber</p>
            <p class="mt-1 text-2xl font-bold tabular-nums whitespace-nowrap text-bakery-warning">{{ $money::format($totalReceivableCents) }}</p>
            <p class="mt-1 text-xs text-bakery-muted tabular-nums">
                Sinais: {{ $money::format($pendingDepositsCents) }} · Restante: {{ $money::format($pendingBalancesCents) }}
            </p>
        </div>
    </section>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
        <section class="flex flex-col gap-3 rounded-xl border border-bakery-border bg-bakery-surface p-5">
            <h2 class="text-base font-bold text-bakery-ink">Sinais a receber</h2>

            @if ($pendingDeposits->isEmpty())
                <p class="text-sm text-bakery-muted">Nenhum sinal pendente por enquanto.</p>
            @else
                <div class="divide-y divide-bakery-border">
                    @foreach ($pendingDeposits as $order)
                        <a
                            wire:key="pend-dep-{{ $order->id }}"
                            href="{{ route('orders.show', $order) }}"
                            wire:navigate
                            class="flex min-h-[54px] items-center justify-between gap-3 py-2.5 transition hover:opacity-80"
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

        <section class="flex flex-col gap-3 rounded-xl border border-bakery-border bg-bakery-surface p-5">
            <h2 class="text-base font-bold text-bakery-ink">Restante a receber</h2>

            @if ($pendingBalances->isEmpty())
                <p class="text-sm text-bakery-muted">Nenhum restante pendente por enquanto.</p>
            @else
                <div class="divide-y divide-bakery-border">
                    @foreach ($pendingBalances as $order)
                        <a
                            wire:key="pend-bal-{{ $order->id }}"
                            href="{{ route('orders.show', $order) }}"
                            wire:navigate
                            class="flex min-h-[54px] items-center justify-between gap-3 py-2.5 transition hover:opacity-80"
                        >
                            <div class="min-w-0">
                                <p class="truncate text-base font-semibold text-bakery-ink">{{ $order->customer->name }}</p>
                                <p class="text-xs text-bakery-muted tabular-nums">Entrega em {{ $order->delivery_at->format('d/m \à\s H:i') }}</p>
                            </div>
                            <span class="shrink-0 text-base font-bold tabular-nums text-bakery-accent">
                                {{ $money::format($order->remainingCents()) }}
                            </span>
                        </a>
                    @endforeach
                </div>
            @endif
        </section>
    </div>

    <section class="flex flex-col gap-3 rounded-xl border border-bakery-border bg-bakery-surface p-5">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h2 class="text-base font-bold text-bakery-ink">Quem mais compra</h2>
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
                        class="flex min-h-[54px] items-center justify-between gap-3 py-2.5 transition hover:opacity-80"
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
</div>
