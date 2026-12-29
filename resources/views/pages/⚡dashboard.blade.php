<?php

use App\Enums\OrderStatus;
use App\Enums\RaffleStatus;
use App\Enums\RaffleTicketStatus;
use App\Models\BakerySetting;
use App\Models\Order;
use App\Models\Raffle;
use App\Models\RaffleTicket;
use App\Services\OrderCapacityChecker;
use App\Services\PixPayload;
use App\Services\StockService;
use App\Services\WhatsAppMessageBuilder;
use App\Support\Money;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts::app')] #[Title('Início')] class extends Component
{
    public function with(
        OrderCapacityChecker $capacityChecker,
        StockService $stock,
        WhatsAppMessageBuilder $whatsApp,
        PixPayload $pix,
    ): array {
        $setting = BakerySetting::current();

        $todayOrders = Order::query()
            ->with(['customer', 'items'])
            ->whereDate('delivery_at', today())
            ->where('status', '!=', OrderStatus::Cancelled->value)
            ->orderBy('delivery_at')
            ->get();

        $tomorrowOrders = Order::query()
            ->with(['customer', 'items'])
            ->whereDate('delivery_at', today()->addDay())
            ->where('status', '!=', OrderStatus::Cancelled->value)
            ->orderBy('delivery_at')
            ->get();

        $monthStart = now('America/Sao_Paulo')->startOfMonth();
        $monthEnd = now('America/Sao_Paulo')->endOfMonth();

        $pendingDepositOrders = Order::query()
            ->with('customer')
            ->where('status', '!=', OrderStatus::Cancelled->value)
            ->where('deposit_cents', '>', 0)
            ->whereNull('deposit_paid_at')
            ->orderBy('delivery_at')
            ->limit(6)
            ->get();

        $pendingBalanceOrders = Order::query()
            ->with('customer')
            ->whereNotIn('status', [OrderStatus::Cancelled->value, OrderStatus::Delivered->value])
            ->whereNull('balance_paid_at')
            ->where(function ($query): void {
                $query->whereNotNull('deposit_paid_at')
                    ->orWhere('deposit_cents', 0);
            })
            ->orderBy('delivery_at')
            ->get()
            ->filter(fn (Order $order): bool => $order->remainingCents() > 0)
            ->take(6)
            ->values();

        $openRaffles = Raffle::query()
            ->where('status', RaffleStatus::Open->value)
            ->withCount([
                'tickets as paid_count' => fn ($q) => $q->where('status', RaffleTicketStatus::Paid->value),
                'tickets as reserved_count' => fn ($q) => $q->where('status', RaffleTicketStatus::Reserved->value),
            ])
            ->orderBy('draw_date')
            ->limit(3)
            ->get();

        $monthOrderSalesCents = (int) Order::query()
            ->whereBetween('delivery_at', [$monthStart, $monthEnd])
            ->where('status', '!=', OrderStatus::Cancelled->value)
            ->sum('total_cents');

        $monthRaffleSalesCents = (int) RaffleTicket::query()
            ->join('raffles', 'raffles.id', '=', 'raffle_tickets.raffle_id')
            ->where('raffle_tickets.status', RaffleTicketStatus::Paid->value)
            ->whereBetween('raffle_tickets.paid_at', [$monthStart, $monthEnd])
            ->sum('raffles.ticket_price_cents');

        $ownerName = filled($setting->owner_name) ? Str::ucfirst(trim($setting->owner_name)) : '';

        $depositChargeUrls = [];
        foreach ($pendingDepositOrders as $order) {
            $depositChargeUrls[$order->id] = $whatsApp->orderPixChargeUrl($order, $setting, $pix, isDeposit: true);
        }

        $balanceChargeUrls = [];
        foreach ($pendingBalanceOrders as $order) {
            $balanceChargeUrls[$order->id] = $whatsApp->orderPixChargeUrl($order, $setting, $pix, isDeposit: false);
        }

        return [
            'setting' => $setting,
            'configIssues' => $setting->configurationIssues(),
            'ownerName' => $ownerName,
            'todayOrders' => $todayOrders,
            'tomorrowOrders' => $tomorrowOrders,
            'todayCapacity' => $capacityChecker->check(today()),
            'pendingDepositOrders' => $pendingDepositOrders,
            'pendingBalanceOrders' => $pendingBalanceOrders,
            'depositChargeUrls' => $depositChargeUrls,
            'balanceChargeUrls' => $balanceChargeUrls,
            'pendingDepositsCents' => (int) $pendingDepositOrders->sum('deposit_cents'),
            'pendingBalanceCents' => (int) $pendingBalanceOrders->sum(fn (Order $o): int => $o->remainingCents()),
            'openRaffles' => $openRaffles,
            'lowStockAlerts' => $stock->lowStockAlerts()->take(5),
            'productionSummary' => $stock->productionSummaryForTodayAndTomorrow(),
            'monthSalesCents' => $monthOrderSalesCents + $monthRaffleSalesCents,
            'money' => Money::class,
        ];
    }
};
?>

<div class="flex flex-col gap-4 sm:gap-6">
    @if ($configIssues !== [])
        <section role="alert" class="flex flex-col gap-3 rounded-xl border border-bakery-warning/40 bg-bakery-warning-soft p-4 sm:flex-row sm:items-center sm:justify-between">
            <div class="min-w-0">
                <p class="text-sm font-bold text-bakery-warning">Complete os dados da confeitaria antes de cobrar no Pix ou gerar o cardápio</p>
                <ul class="mt-1 list-disc pl-5 text-xs text-bakery-ink">
                    @foreach ($configIssues as $issue)
                        <li>{{ $issue }}</li>
                    @endforeach
                </ul>
            </div>
            <a
                href="{{ route('bakery.settings') }}"
                wire:navigate
                class="inline-flex min-h-[44px] shrink-0 items-center justify-center rounded-xl bg-bakery-ink px-4 text-sm font-semibold text-white"
            >
                Ajustar configurações
            </a>
        </section>
    @endif

    <section class="flex flex-col gap-3 rounded-xl border border-bakery-border bg-bakery-surface p-4 sm:gap-4 sm:p-5">
        <div class="flex flex-wrap items-center justify-between gap-3 sm:gap-4">
            <div>
                <h1 class="text-xl font-bold leading-tight tracking-tight text-bakery-ink sm:text-2xl">
                    Olá{{ $ownerName !== '' ? ', '.$ownerName : '' }}
                </h1>
                <p class="mt-0.5 text-sm text-bakery-muted tabular-nums sm:mt-1">
                    @if ($todayCapacity['count'] > 0)
                        {{ $todayCapacity['count'] }} de {{ $todayCapacity['limit'] }} encomendas de hoje
                    @else
                        Nenhuma encomenda hoje (limite de {{ $todayCapacity['limit'] }} por dia)
                    @endif
                </p>
            </div>

            <a
                href="{{ route('orders.create') }}"
                wire:navigate
                class="inline-flex min-h-[46px] w-full items-center justify-center gap-2 rounded-xl bg-bakery-accent px-5 text-base font-semibold text-white transition hover:bg-bakery-accent-dark active:scale-[0.98] sm:min-h-[48px] sm:w-auto sm:px-6"
            >
                <flux:icon.plus variant="solid" class="size-5" />
                Nova encomenda
            </a>
        </div>

        <div class="grid grid-cols-2 divide-x divide-y divide-bakery-border rounded-xl border border-bakery-border bg-bakery-bg sm:grid-cols-3 sm:divide-y-0">
            <div class="col-span-2 px-3.5 py-2.5 sm:col-span-1 sm:px-4 sm:py-3">
                <p class="text-xs font-semibold text-bakery-muted">Vendas brutas do mês</p>
                <p class="mt-0.5 text-lg font-bold tabular-nums text-bakery-ink sm:mt-1 sm:text-xl">{{ $money::format($monthSalesCents) }}</p>
                <p class="mt-0.5 text-[11px] text-bakery-muted">Encomendas ativas + rifas pagas</p>
            </div>
            <div class="px-3.5 py-2.5 sm:px-4 sm:py-3">
                <p class="text-xs font-semibold text-bakery-muted">Sinais a receber</p>
                <p class="mt-0.5 text-lg font-bold tabular-nums sm:mt-1 sm:text-xl {{ $pendingDepositsCents > 0 ? 'text-bakery-warning' : 'text-bakery-ink' }}">
                    {{ $money::format($pendingDepositsCents) }}
                </p>
                <p class="mt-0.5 text-[11px] text-bakery-muted">Aguardando sinal</p>
            </div>
            <div class="px-3.5 py-2.5 sm:px-4 sm:py-3">
                <p class="text-xs font-semibold text-bakery-muted">Restante a receber</p>
                <p class="mt-0.5 text-lg font-bold tabular-nums sm:mt-1 sm:text-xl {{ $pendingBalanceCents > 0 ? 'text-bakery-accent' : 'text-bakery-ink' }}">
                    {{ $money::format($pendingBalanceCents) }}
                </p>
                <p class="mt-0.5 text-[11px] text-bakery-muted">Saldo em aberto</p>
            </div>
        </div>
    </section>

    <div class="grid grid-cols-1 gap-4 sm:gap-6 lg:grid-cols-2">
        <section class="flex flex-col gap-2.5">
            <div class="flex items-center justify-between">
                <h2 class="text-base font-bold text-bakery-ink">Para hoje</h2>
                <a href="{{ route('orders.index') }}" wire:navigate class="text-sm font-semibold text-bakery-accent hover:underline">
                    Ver agenda
                </a>
            </div>

            @if ($todayOrders->isEmpty())
                <div class="rounded-xl border border-bakery-border bg-bakery-surface p-4 text-sm text-bakery-muted">
                    Nenhuma encomenda marcada para hoje.
                </div>
            @else
                <div class="divide-y divide-bakery-border overflow-hidden rounded-xl border border-bakery-border bg-bakery-surface">
                    @foreach ($todayOrders as $order)
                        <a
                            wire:key="home-today-{{ $order->id }}"
                            href="{{ route('orders.show', $order) }}"
                            wire:navigate
                            class="flex min-h-[60px] items-center justify-between gap-3 px-4 py-3 transition hover:bg-bakery-surface-muted"
                        >
                            <div class="min-w-0">
                                <p class="truncate text-base font-semibold text-bakery-ink">{{ $order->customer->name }}</p>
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

        <section class="flex flex-col gap-2.5">
            <div class="flex items-center justify-between">
                <h2 class="text-base font-bold text-bakery-ink">Para amanhã</h2>
                <span class="text-xs font-semibold tabular-nums text-bakery-muted">{{ today()->addDay()->format('d/m') }}</span>
            </div>

            @if ($tomorrowOrders->isEmpty())
                <div class="rounded-xl border border-bakery-border bg-bakery-surface p-4 text-sm text-bakery-muted">
                    Nenhuma encomenda marcada para amanhã.
                </div>
            @else
                <div class="divide-y divide-bakery-border overflow-hidden rounded-xl border border-bakery-border bg-bakery-surface">
                    @foreach ($tomorrowOrders as $order)
                        <a
                            wire:key="home-tomorrow-{{ $order->id }}"
                            href="{{ route('orders.show', $order) }}"
                            wire:navigate
                            class="flex min-h-[60px] items-center justify-between gap-3 px-4 py-3 transition hover:bg-bakery-surface-muted"
                        >
                            <div class="min-w-0">
                                <p class="truncate text-base font-semibold text-bakery-ink">{{ $order->customer->name }}</p>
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
    </div>

    @if ($productionSummary['products'] !== [])
        <section class="flex flex-col gap-2.5">
            <div class="flex items-center justify-between gap-2">
                <h2 class="text-base font-bold text-bakery-ink">Produção de hoje e amanhã</h2>
                <span class="text-xs font-semibold text-bakery-muted">Confirmadas e em preparo</span>
            </div>

            <div class="divide-y divide-bakery-border overflow-hidden rounded-xl border border-bakery-border bg-bakery-surface">
                @foreach ($productionSummary['products'] as $item)
                    <div
                        wire:key="home-prod-{{ md5($item['name'].'|'.$item['unit']) }}"
                        class="flex min-h-[48px] items-center justify-between gap-3 px-4 py-2.5"
                    >
                        <div class="min-w-0">
                            <p class="truncate text-sm font-semibold text-bakery-ink">{{ $item['name'] }}</p>
                            <p class="text-xs text-bakery-muted tabular-nums">
                                {{ $item['orders_count'] }} {{ $item['orders_count'] === 1 ? 'encomenda' : 'encomendas' }}
                            </p>
                        </div>
                        <span class="shrink-0 rounded-full bg-bakery-accent-soft px-3 py-1 text-xs font-bold tabular-nums text-bakery-accent">
                            {{ $item['formatted_quantity'] }} {{ $item['unit'] }}
                        </span>
                    </div>
                @endforeach
            </div>

            @if ($productionSummary['insufficient_ingredients'] !== [])
                <div role="alert" class="rounded-xl border border-bakery-warning/40 bg-bakery-warning-soft px-4 py-3 text-sm text-bakery-warning">
                    <p class="font-bold">Insumos faltando para esta produção</p>
                    <ul class="mt-1.5 flex flex-col gap-1 text-xs">
                        @foreach ($productionSummary['insufficient_ingredients'] as $shortage)
                            <li wire:key="home-shortage-{{ $shortage['ingredient']->id }}" class="tabular-nums">
                                <strong>{{ $shortage['ingredient']->name }}:</strong>
                                falta {{ \App\Models\Ingredient::formatQuantityWithUnit($shortage['missing'], $shortage['ingredient']->unit) }}
                                (precisa {{ \App\Models\Ingredient::formatQuantityWithUnit($shortage['needed'], $shortage['ingredient']->unit) }},
                                tem {{ \App\Models\Ingredient::formatQuantityWithUnit($shortage['stock'], $shortage['ingredient']->unit) }})
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif
        </section>
    @endif

    @if ($pendingDepositOrders->isNotEmpty() || $pendingBalanceOrders->isNotEmpty())
        <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
            @if ($pendingDepositOrders->isNotEmpty())
                <section class="flex flex-col gap-2.5">
                    <h2 class="text-base font-bold text-bakery-ink">Falta pagar sinal</h2>
                    <div class="divide-y divide-bakery-border overflow-hidden rounded-xl border border-bakery-border bg-bakery-surface">
                        @foreach ($pendingDepositOrders as $order)
                            <div
                                wire:key="home-dep-{{ $order->id }}"
                                class="flex min-h-[56px] items-center justify-between gap-2 px-3.5 py-2.5 sm:px-4 sm:py-3"
                            >
                                <a
                                    href="{{ route('orders.show', $order) }}"
                                    wire:navigate
                                    class="min-w-0 flex-1 transition hover:opacity-80"
                                >
                                    <p class="truncate text-base font-semibold text-bakery-ink">{{ $order->customer->name }}</p>
                                    <p class="text-xs text-bakery-muted tabular-nums">
                                        Entrega {{ $order->delivery_at->format('d/m \à\s H:i') }} ·
                                        <span class="font-bold text-bakery-warning">{{ $money::format($order->deposit_cents) }}</span>
                                    </p>
                                </a>
                                @if (! empty($depositChargeUrls[$order->id]))
                                    <a
                                        href="{{ $depositChargeUrls[$order->id] }}"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        aria-label="Cobrar sinal de {{ $order->customer->name }} no WhatsApp"
                                        class="inline-flex min-h-[40px] shrink-0 items-center gap-1.5 rounded-xl bg-bakery-success px-3 text-xs font-semibold text-white transition hover:opacity-90 active:scale-[0.98]"
                                    >
                                        <flux:icon.chat-bubble-left-ellipsis variant="solid" class="size-4 shrink-0" />
                                        Cobrar
                                    </a>
                                @endif
                            </div>
                        @endforeach
                    </div>
                </section>
            @endif

            @if ($pendingBalanceOrders->isNotEmpty())
                <section class="flex flex-col gap-2.5">
                    <h2 class="text-base font-bold text-bakery-ink">Falta pagar restante</h2>
                    <div class="divide-y divide-bakery-border overflow-hidden rounded-xl border border-bakery-border bg-bakery-surface">
                        @foreach ($pendingBalanceOrders as $order)
                            <div
                                wire:key="home-bal-{{ $order->id }}"
                                class="flex min-h-[56px] items-center justify-between gap-2 px-3.5 py-2.5 sm:px-4 sm:py-3"
                            >
                                <a
                                    href="{{ route('orders.show', $order) }}"
                                    wire:navigate
                                    class="min-w-0 flex-1 transition hover:opacity-80"
                                >
                                    <p class="truncate text-base font-semibold text-bakery-ink">{{ $order->customer->name }}</p>
                                    <p class="text-xs text-bakery-muted tabular-nums">
                                        Entrega {{ $order->delivery_at->format('d/m \à\s H:i') }} ·
                                        <span class="font-bold text-bakery-accent">{{ $money::format($order->remainingCents()) }}</span>
                                    </p>
                                </a>
                                @if (! empty($balanceChargeUrls[$order->id]))
                                    <a
                                        href="{{ $balanceChargeUrls[$order->id] }}"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        aria-label="Cobrar restante de {{ $order->customer->name }} no WhatsApp"
                                        class="inline-flex min-h-[40px] shrink-0 items-center gap-1.5 rounded-xl bg-bakery-success px-3 text-xs font-semibold text-white transition hover:opacity-90 active:scale-[0.98]"
                                    >
                                        <flux:icon.chat-bubble-left-ellipsis variant="solid" class="size-4 shrink-0" />
                                        Cobrar
                                    </a>
                                @endif
                            </div>
                        @endforeach
                    </div>
                </section>
            @endif
        </div>
    @endif

    @if ($lowStockAlerts->isNotEmpty())
        <section class="flex flex-col gap-2.5">
            <div class="flex items-center justify-between">
                <h2 class="text-base font-bold text-bakery-ink">Estoque precisando de atenção</h2>
                <a href="{{ route('ingredients.index') }}" wire:navigate class="text-sm font-semibold text-bakery-accent hover:underline">
                    Ver insumos
                </a>
            </div>
            <div class="divide-y divide-bakery-border overflow-hidden rounded-xl border border-bakery-border bg-bakery-surface">
                @foreach ($lowStockAlerts as $alert)
                    <a
                        wire:key="home-stock-{{ $alert['ingredient']->id }}"
                        href="{{ route('ingredients.index') }}"
                        wire:navigate
                        class="flex min-h-[52px] items-center justify-between gap-3 px-4 py-2.5 transition hover:bg-bakery-surface-muted"
                    >
                        <span class="truncate text-sm font-semibold text-bakery-ink">{{ $alert['ingredient']->name }}</span>
                        @if ($alert['status'] === 'acabou')
                            <span class="shrink-0 rounded-full bg-bakery-danger-soft px-2.5 py-0.5 text-xs font-bold text-bakery-danger">Acabou</span>
                        @else
                            <span class="shrink-0 rounded-full bg-bakery-warning-soft px-2.5 py-0.5 text-xs font-bold tabular-nums text-bakery-warning">
                                Resta {{ \App\Models\Ingredient::formatQuantityWithUnit((float) $alert['ingredient']->stock_quantity, $alert['ingredient']->unit) }}
                            </span>
                        @endif
                    </a>
                @endforeach
            </div>
        </section>
    @endif

    <x-pwa-install :dismissible="true" />

    @if ($openRaffles->isNotEmpty())
        <section class="flex flex-col gap-2.5">
            <div class="flex items-center justify-between">
                <h2 class="text-base font-bold text-bakery-ink">Rifa em andamento</h2>
                <a href="{{ route('raffles.index') }}" wire:navigate class="text-sm font-semibold text-bakery-accent hover:underline">
                    Ver rifas
                </a>
            </div>
            <div class="grid grid-cols-1 gap-3 md:grid-cols-2">
                @foreach ($openRaffles as $raffle)
                    @php($freeCount = max(0, $raffle->total_numbers - $raffle->paid_count - $raffle->reserved_count))
                    <a
                        wire:key="home-raffle-{{ $raffle->id }}"
                        href="{{ route('raffles.show', $raffle) }}"
                        wire:navigate
                        class="flex flex-col gap-2 rounded-xl border border-bakery-border bg-bakery-surface p-4 transition hover:bg-bakery-surface-muted"
                    >
                        <div class="flex items-center justify-between gap-2">
                            <p class="truncate text-base font-bold text-bakery-ink">{{ $raffle->title }}</p>
                            <span class="shrink-0 text-sm font-bold tabular-nums text-bakery-success">
                                {{ $money::format($raffle->paid_count * $raffle->ticket_price_cents) }}
                            </span>
                        </div>
                        <p class="text-xs text-bakery-muted tabular-nums">
                            {{ $raffle->paid_count }} {{ $raffle->paid_count === 1 ? 'pago' : 'pagos' }} ·
                            {{ $raffle->reserved_count }} {{ $raffle->reserved_count === 1 ? 'reservado' : 'reservados' }} ·
                            {{ $freeCount }} {{ $freeCount === 1 ? 'livre' : 'livres' }} ·
                            Sorteio {{ $raffle->draw_date->format('d/m') }}
                        </p>
                    </a>
                @endforeach
            </div>
        </section>
    @endif
</div>
