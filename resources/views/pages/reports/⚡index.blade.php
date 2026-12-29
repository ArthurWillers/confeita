<?php

use App\Enums\OrderStatus;
use App\Enums\RaffleTicketStatus;
use App\Models\Customer;
use App\Models\IngredientPurchase;
use App\Models\Order;
use App\Models\RafflePrize;
use App\Models\RaffleTicket;
use App\Services\RecipeCostCalculator;
use App\Support\Money;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Symfony\Component\HttpFoundation\StreamedResponse;

new #[Layout('layouts::app')] #[Title('Relatórios')] class extends Component
{
    public string $period = 'this_month';

    public string $rankBy = 'value';

    public string $exportFeedback = '';

    /**
     * @return array{0: \Illuminate\Support\Carbon, 1: \Illuminate\Support\Carbon, 2: string}
     */
    private function periodRange(): array
    {
        $now = now('America/Sao_Paulo');

        return match ($this->period) {
            'last_month' => [
                $now->copy()->subMonthNoOverflow()->startOfMonth(),
                $now->copy()->subMonthNoOverflow()->endOfMonth(),
                'Mês passado',
            ],
            'last_30_days' => [
                $now->copy()->subDays(29)->startOfDay(),
                $now->copy()->endOfDay(),
                'Últimos 30 dias',
            ],
            default => [
                $now->copy()->startOfMonth(),
                $now->copy()->endOfMonth(),
                'Este mês',
            ],
        };
    }

    public function exportCsv(RecipeCostCalculator $calculator): StreamedResponse
    {
        $data = $this->buildReportData($calculator);
        $filename = 'relatorio-confeita-'.$this->period.'-'.now('America/Sao_Paulo')->format('Y-m-d').'.csv';
        $this->exportFeedback = "Relatório {$filename} exportado.";

        return response()->streamDownload(function () use ($data): void {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }

            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Relatório Confeita', $data['periodLabel']], ';');
            fputcsv($out, ['Métrica', 'Valor'], ';');
            fputcsv($out, ['Recebido em encomendas (caixa)', Money::format($data['ordersCashInCents'])], ';');
            fputcsv($out, ['Recebido em rifas (caixa)', Money::format($data['raffleSalesCents'])], ';');
            fputcsv($out, ['Recebido total (caixa)', Money::format($data['cashInCents'])], ';');
            fputcsv($out, ['Compras pagas de insumos/embalagens', Money::format($data['purchasesOutCents'])], ';');
            fputcsv($out, ['Lucro real (caixa)', Money::format($data['realProfitCents'])], ';');
            fputcsv($out, ['Vendas brutas em encomendas', Money::format($data['orderSalesCents'])], ';');
            fputcsv($out, ['Vendas brutas em rifas', Money::format($data['raffleSalesCents'])], ';');
            fputcsv($out, ['Vendas brutas totais', Money::format($data['totalSalesCents'])], ';');
            fputcsv($out, ['Custo estimado das receitas', Money::format($data['estimatedCostCents'])], ';');
            fputcsv($out, ['Custo dos prêmios de rifa', Money::format($data['rafflePrizeCostCents'])], ';');
            fputcsv($out, ['Lucro estimado (ficha técnica)', Money::format($data['estimatedProfitCents'])], ';');
            fputcsv($out, ['Total a receber', Money::format($data['totalReceivableCents'])], ';');
            fputcsv($out, [], ';');
            fputcsv($out, ['Produtos mais vendidos', 'Quantidade', 'Faturamento'], ';');
            foreach ($data['topProducts'] as $prod) {
                fputcsv($out, [$prod['name'], $prod['quantity_label'], Money::format($prod['total_cents'])], ';');
            }
            fputcsv($out, [], ';');
            fputcsv($out, ['Quem mais compra', 'Pedidos', 'Total'], ';');
            foreach ($data['topCustomers'] as $customer) {
                fputcsv($out, [$customer->name, (string) $customer->valid_orders_count, Money::format((int) ($customer->valid_orders_total ?? 0))], ';');
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * @return array<string, mixed>
     */
    private function buildReportData(RecipeCostCalculator $calculator): array
    {
        [$rangeStart, $rangeEnd, $periodLabel] = $this->periodRange();

        $periodOrders = Order::query()
            ->with(['items.product.ingredients.ingredient'])
            ->whereBetween('delivery_at', [$rangeStart, $rangeEnd])
            ->where('status', '!=', OrderStatus::Cancelled->value)
            ->get();

        $orderSalesCents = (int) $periodOrders->sum('total_cents');
        $ordersCount = $periodOrders->count();

        $paidTicketsQuery = RaffleTicket::query()
            ->join('raffles', 'raffles.id', '=', 'raffle_tickets.raffle_id')
            ->where('raffle_tickets.status', RaffleTicketStatus::Paid->value)
            ->whereBetween('raffle_tickets.paid_at', [$rangeStart, $rangeEnd]);

        $raffleSalesCents = (int) (clone $paidTicketsQuery)->sum('raffles.ticket_price_cents');
        $activeRaffleIds = (clone $paidTicketsQuery)->distinct()->pluck('raffle_tickets.raffle_id')->all();

        $rafflePrizeCostCents = $activeRaffleIds !== []
            ? (int) RafflePrize::query()->whereIn('raffle_id', $activeRaffleIds)->sum('cost_cents')
            : 0;

        $totalSalesCents = $orderSalesCents + $raffleSalesCents;

        // Lucro estimado usando o custo atual da ficha técnica de cada produto vendido no período
        $estimatedCostCents = 0;
        $itemsWithoutRecipeCount = 0;
        $productCostCache = [];
        $productStats = [];

        foreach ($periodOrders as $order) {
            foreach ($order->items as $item) {
                $key = mb_strtolower(trim($item->product_name)).'|'.$item->unit;
                if (! isset($productStats[$key])) {
                    $productStats[$key] = [
                        'name' => $item->product_name,
                        'unit' => $item->unit,
                        'quantity' => 0.0,
                        'total_cents' => 0,
                    ];
                }
                $productStats[$key]['quantity'] += (float) $item->quantity;
                $productStats[$key]['total_cents'] += $item->subtotal_cents;

                if ($item->product_id === null || $item->product === null) {
                    $itemsWithoutRecipeCount++;

                    continue;
                }

                if (! array_key_exists($item->product_id, $productCostCache)) {
                    $calc = $calculator->calculate($item->product);
                    $productCostCache[$item->product_id] = $calc['unit_cost_cents'];
                }

                $unitCost = $productCostCache[$item->product_id];
                if ($unitCost > 0) {
                    $estimatedCostCents += (int) round($item->quantity * $unitCost);
                } else {
                    $itemsWithoutRecipeCount++;
                }
            }
        }

        usort($productStats, fn (array $a, array $b): int => $b['total_cents'] <=> $a['total_cents']);
        $topProducts = array_map(function (array $row): array {
            $qty = $row['quantity'];
            $qtyFormatted = fmod($qty, 1.0) === 0.0
                ? number_format($qty, 0, ',', '.')
                : rtrim(rtrim(number_format($qty, 2, ',', '.'), '0'), ',');

            return [
                ...$row,
                'quantity_label' => $qtyFormatted.' '.$row['unit'],
            ];
        }, array_slice($productStats, 0, 10));

        $estimatedProfitCents = $totalSalesCents - $estimatedCostCents - $rafflePrizeCostCents;

        $purchasesOutCents = (int) IngredientPurchase::query()
            ->whereDate('purchased_at', '>=', $rangeStart->toDateString())
            ->whereDate('purchased_at', '<=', $rangeEnd->toDateString())
            ->sum('total_paid_cents');

        $depositsReceivedOrders = Order::query()
            ->where('status', '!=', OrderStatus::Cancelled->value)
            ->where('deposit_cents', '>', 0)
            ->whereNotNull('deposit_paid_at')
            ->whereBetween('deposit_paid_at', [$rangeStart, $rangeEnd])
            ->get(['deposit_cents', 'delivery_at']);

        $depositsReceivedCents = (int) $depositsReceivedOrders->sum('deposit_cents');
        $outOfPeriodDepositsCents = (int) $depositsReceivedOrders
            ->filter(fn (Order $o): bool => $o->delivery_at->lt($rangeStart) || $o->delivery_at->gt($rangeEnd))
            ->sum('deposit_cents');

        $balancesReceivedOrders = Order::query()
            ->where('status', '!=', OrderStatus::Cancelled->value)
            ->whereNotNull('balance_paid_at')
            ->whereBetween('balance_paid_at', [$rangeStart, $rangeEnd])
            ->get(['total_cents', 'deposit_cents', 'deposit_paid_at', 'delivery_at']);

        $calcBalancePortion = function (Order $order): int {
            if ($order->deposit_cents > 0 && $order->deposit_paid_at !== null) {
                return max(0, $order->total_cents - $order->deposit_cents);
            }

            return $order->total_cents;
        };

        $balancesReceivedCents = (int) $balancesReceivedOrders->sum($calcBalancePortion);
        $outOfPeriodBalancesCents = (int) $balancesReceivedOrders
            ->filter(fn (Order $o): bool => $o->delivery_at->lt($rangeStart) || $o->delivery_at->gt($rangeEnd))
            ->sum($calcBalancePortion);

        $outOfPeriodCashInCents = $outOfPeriodDepositsCents + $outOfPeriodBalancesCents;
        $ordersCashInCents = $depositsReceivedCents + $balancesReceivedCents;
        $cashInCents = $ordersCashInCents + $raffleSalesCents;
        $realProfitCents = $cashInCents - $purchasesOutCents;

        $pendingDeposits = Order::query()
            ->with('customer')
            ->where('status', '!=', OrderStatus::Cancelled->value)
            ->whereBetween('delivery_at', [$rangeStart, $rangeEnd])
            ->where('deposit_cents', '>', 0)
            ->whereNull('deposit_paid_at')
            ->orderBy('delivery_at')
            ->get();

        $pendingDepositsCents = (int) $pendingDeposits->sum('deposit_cents');

        $pendingBalances = Order::query()
            ->with('customer')
            ->where('status', '!=', OrderStatus::Cancelled->value)
            ->whereBetween('delivery_at', [$rangeStart, $rangeEnd])
            ->whereNull('balance_paid_at')
            ->orderBy('delivery_at')
            ->get()
            ->filter(fn (Order $order): bool => $order->remainingCents() > 0 && ($order->isDepositPaid() || $order->deposit_cents === 0))
            ->values();

        $pendingBalancesCents = (int) $pendingBalances->sum(fn (Order $order): int => $order->remainingCents());

        $customerPeriodFilter = fn ($q) => $q
            ->where('status', '!=', OrderStatus::Cancelled->value)
            ->whereBetween('delivery_at', [$rangeStart, $rangeEnd]);

        $rankingQuery = Customer::query()
            ->whereHas('orders', $customerPeriodFilter)
            ->withCount(['orders as valid_orders_count' => $customerPeriodFilter])
            ->withSum(['orders as valid_orders_total' => $customerPeriodFilter], 'total_cents');

        $topCustomers = $this->rankBy === 'count'
            ? $rankingQuery->orderByDesc('valid_orders_count')->orderByDesc('valid_orders_total')->limit(10)->get()
            : $rankingQuery->orderByDesc('valid_orders_total')->orderByDesc('valid_orders_count')->limit(10)->get();

        return [
            'periodLabel' => $periodLabel,
            'rangeStartLabel' => $rangeStart->format('d/m/Y'),
            'rangeEndLabel' => $rangeEnd->format('d/m/Y'),
            'orderSalesCents' => $orderSalesCents,
            'raffleSalesCents' => $raffleSalesCents,
            'rafflePrizeCostCents' => $rafflePrizeCostCents,
            'totalSalesCents' => $totalSalesCents,
            'ordersCount' => $ordersCount,
            'itemsWithoutRecipeCount' => $itemsWithoutRecipeCount,
            'estimatedProfitCents' => $estimatedProfitCents,
            'estimatedCostCents' => $estimatedCostCents,
            'ordersCashInCents' => $ordersCashInCents,
            'depositsReceivedCents' => $depositsReceivedCents,
            'balancesReceivedCents' => $balancesReceivedCents,
            'outOfPeriodCashInCents' => $outOfPeriodCashInCents,
            'cashInCents' => $cashInCents,
            'purchasesOutCents' => $purchasesOutCents,
            'realProfitCents' => $realProfitCents,
            'pendingDeposits' => $pendingDeposits,
            'pendingDepositsCents' => $pendingDepositsCents,
            'pendingBalances' => $pendingBalances,
            'pendingBalancesCents' => $pendingBalancesCents,
            'totalReceivableCents' => $pendingDepositsCents + $pendingBalancesCents,
            'topProducts' => $topProducts,
            'topCustomers' => $topCustomers,
            'money' => Money::class,
        ];
    }

    public function with(RecipeCostCalculator $calculator): array
    {
        return $this->buildReportData($calculator);
    }
};
?>

<div class="flex flex-col gap-4 sm:gap-6">
    <div class="flex flex-wrap items-center justify-between gap-2.5 sm:gap-3">
        <div>
            <h1 class="text-xl font-bold tracking-tight text-bakery-ink sm:text-2xl">Relatórios</h1>
            <p class="text-xs font-medium text-bakery-muted tabular-nums">
                Período: {{ $periodLabel }} ({{ $rangeStartLabel }} a {{ $rangeEndLabel }}) · Entram todas as encomendas ativas (exceto canceladas) pela data de entrega; caixa e compras pela data do pagamento.
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2 print:hidden">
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

            <button
                type="button"
                wire:click="exportCsv"
                class="inline-flex min-h-[42px] items-center gap-1.5 rounded-xl border border-bakery-border bg-bakery-surface px-3.5 text-xs font-semibold text-bakery-ink hover:bg-bakery-surface-muted"
            >
                <flux:icon.document-arrow-down variant="solid" class="size-4 text-bakery-accent" />
                Exportar CSV
            </button>

            <button
                type="button"
                onclick="window.print()"
                class="inline-flex min-h-[42px] items-center gap-1.5 rounded-xl border border-bakery-border bg-bakery-surface px-3.5 text-xs font-semibold text-bakery-ink hover:bg-bakery-surface-muted"
            >
                <flux:icon.printer variant="solid" class="size-4 text-bakery-muted" />
                Imprimir
            </button>
        </div>
    </div>

    @if ($exportFeedback !== '')
        <div role="status" class="flex items-center justify-between gap-3 rounded-xl border border-bakery-success/30 bg-bakery-success-soft px-4 py-3 text-sm font-semibold text-bakery-success print:hidden">
            <span>{{ $exportFeedback }}</span>
            <button type="button" wire:click="$set('exportFeedback', '')" aria-label="Fechar aviso">
                <flux:icon.x-mark variant="solid" class="size-4" />
            </button>
        </div>
    @endif

    <section class="grid grid-cols-2 divide-x divide-y divide-bakery-border overflow-hidden rounded-xl border border-bakery-border bg-bakery-surface lg:grid-cols-4 lg:divide-y-0">
        <div class="p-3.5 sm:p-5">
            <p class="text-xs font-semibold text-bakery-muted">Recebido (caixa)</p>
            <p class="mt-1 text-lg font-bold tabular-nums whitespace-nowrap text-bakery-ink sm:text-2xl">{{ $money::format($cashInCents) }}</p>
            <p class="mt-1 text-xs text-bakery-muted tabular-nums">
                Encomendas pagas: {{ $money::format($ordersCashInCents) }}
                @if ($raffleSalesCents > 0)
                    · Rifas: {{ $money::format($raffleSalesCents) }}
                @endif
            </p>
            @if ($outOfPeriodCashInCents > 0)
                <p class="mt-1 rounded-lg bg-bakery-bg px-2 py-1 text-[11px] font-medium text-bakery-muted tabular-nums">
                    Inclui {{ $money::format($outOfPeriodCashInCents) }} pagos agora de encomendas com entrega fora deste período.
                </p>
            @endif
        </div>

        <div class="p-3.5 sm:p-5">
            <p class="text-xs font-semibold text-bakery-muted">Lucro real (caixa)</p>
            <p class="mt-1 text-lg font-bold tabular-nums whitespace-nowrap sm:text-2xl {{ $realProfitCents >= 0 ? 'text-bakery-success' : 'text-bakery-danger' }}">
                {{ $money::format($realProfitCents) }}
            </p>
            <p class="mt-1 text-xs text-bakery-muted tabular-nums">
                Recebido {{ $money::format($cashInCents) }} − Compras pagas {{ $money::format($purchasesOutCents) }}
            </p>
        </div>

        <div class="p-3.5 sm:p-5">
            <p class="text-xs font-semibold text-bakery-muted">Vendas brutas</p>
            <p class="mt-1 text-lg font-bold tabular-nums whitespace-nowrap text-bakery-accent sm:text-2xl">{{ $money::format($totalSalesCents) }}</p>
            <p class="mt-1 text-xs text-bakery-muted tabular-nums">
                Encomendas: {{ $money::format($orderSalesCents) }} ({{ $ordersCount }})@if ($raffleSalesCents > 0) · Rifas: {{ $money::format($raffleSalesCents) }}@endif
            </p>
        </div>

        <div class="p-3.5 sm:p-5">
            <p class="text-xs font-semibold text-bakery-muted">A receber</p>
            <p class="mt-1 text-lg font-bold tabular-nums whitespace-nowrap text-bakery-warning sm:text-2xl">{{ $money::format($totalReceivableCents) }}</p>
            <p class="mt-1 text-xs text-bakery-muted tabular-nums">
                Sinais: {{ $money::format($pendingDepositsCents) }} · Restante: {{ $money::format($pendingBalancesCents) }}
            </p>
        </div>
    </section>

    <section class="flex flex-col gap-3 rounded-xl border border-bakery-border bg-bakery-surface p-4 sm:p-5">
        <div class="flex flex-wrap items-baseline justify-between gap-2">
            <div>
                <h2 class="text-base font-bold text-bakery-ink">Lucro estimado (ficha técnica)</h2>
                <p class="mt-0.5 text-xs text-bakery-muted">
                    Usa o custo atual da ficha técnica de cada produto vendido no período.
                </p>
            </div>
            <p class="text-xl font-bold tabular-nums whitespace-nowrap sm:text-2xl {{ $estimatedProfitCents >= 0 ? 'text-bakery-success' : 'text-bakery-danger' }}">
                {{ $money::format($estimatedProfitCents) }}
            </p>
        </div>

        <div class="grid grid-cols-2 divide-x divide-y divide-bakery-border rounded-xl border border-bakery-border bg-bakery-bg text-sm lg:grid-cols-4 lg:divide-y-0">
            <div class="px-3 py-2.5 sm:px-4 sm:py-3">
                <p class="text-xs text-bakery-muted">Vendas brutas</p>
                <p class="mt-0.5 font-bold tabular-nums text-bakery-ink">{{ $money::format($totalSalesCents) }}</p>
            </div>
            <div class="px-3 py-2.5 sm:px-4 sm:py-3">
                <p class="text-xs text-bakery-muted">− Custo das receitas</p>
                <p class="mt-0.5 font-bold tabular-nums text-bakery-ink">{{ $money::format($estimatedCostCents) }}</p>
            </div>
            <div class="px-3 py-2.5 sm:px-4 sm:py-3">
                <p class="text-xs text-bakery-muted">− Prêmios de rifa</p>
                <p class="mt-0.5 font-bold tabular-nums text-bakery-ink">{{ $money::format($rafflePrizeCostCents) }}</p>
            </div>
            <div class="px-3 py-2.5 sm:px-4 sm:py-3">
                <p class="text-xs text-bakery-muted">= Lucro estimado</p>
                <p class="mt-0.5 font-bold tabular-nums {{ $estimatedProfitCents >= 0 ? 'text-bakery-success' : 'text-bakery-danger' }}">{{ $money::format($estimatedProfitCents) }}</p>
            </div>
        </div>

        @if ($itemsWithoutRecipeCount > 0)
            <p class="text-xs text-bakery-warning">
                {{ $itemsWithoutRecipeCount }} {{ $itemsWithoutRecipeCount === 1 ? 'item vendido está sem ficha técnica cadastrada e entra com custo R$ 0,00.' : 'itens vendidos estão sem ficha técnica cadastrada e entram com custo R$ 0,00.' }}
            </p>
        @endif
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

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
        <section class="flex flex-col gap-3 rounded-xl border border-bakery-border bg-bakery-surface p-5">
            <h2 class="text-base font-bold text-bakery-ink">Produtos mais vendidos ({{ $periodLabel }})</h2>

            @if ($topProducts === [])
                <p class="text-sm text-bakery-muted">Nenhum produto vendido neste período.</p>
            @else
                <div class="divide-y divide-bakery-border">
                    @foreach ($topProducts as $idx => $prod)
                        <div wire:key="rank-prod-{{ $idx }}" class="flex min-h-[54px] items-center justify-between gap-3 py-2.5">
                            <div class="flex min-w-0 items-center gap-3">
                                <span class="flex size-8 shrink-0 items-center justify-center rounded-lg bg-bakery-bg text-sm font-bold tabular-nums text-bakery-muted">
                                    {{ $idx + 1 }}
                                </span>
                                <div class="min-w-0">
                                    <p class="truncate text-base font-semibold text-bakery-ink">{{ $prod['name'] }}</p>
                                    <p class="text-xs text-bakery-muted tabular-nums">{{ $prod['quantity_label'] }}</p>
                                </div>
                            </div>
                            <span class="shrink-0 text-base font-bold tabular-nums text-bakery-ink">
                                {{ $money::format($prod['total_cents']) }}
                            </span>
                        </div>
                    @endforeach
                </div>
            @endif
        </section>

        <section class="flex flex-col gap-3 rounded-xl border border-bakery-border bg-bakery-surface p-5">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 class="text-base font-bold text-bakery-ink">Quem mais compra ({{ $periodLabel }})</h2>
                <div class="flex gap-1 rounded-lg bg-bakery-surface-muted p-1 print:hidden">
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
                <p class="text-sm text-bakery-muted">Ainda não há encomendas neste período para montar o ranking.</p>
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
</div>
