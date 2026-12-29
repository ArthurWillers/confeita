<?php

use App\Enums\OrderStatus;
use App\Helpers\DateHelper;
use App\Models\BakerySetting;
use App\Models\Order;
use App\Services\OrderCapacityChecker;
use App\Support\Money;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts::app')] #[Title('Encomendas')] class extends Component
{
    public string $viewMode = 'calendar';

    public string $calendarScale = 'month';

    public string $anchorDate = '';

    public string $selectedDate = '';

    public string $period = 'week';

    public string $status = 'active';

    public function mount(): void
    {
        $today = today()->format('Y-m-d');
        $this->anchorDate = $today;
        $this->selectedDate = $today;
    }

    public function selectDay(string $date): void
    {
        $this->selectedDate = $date;
        if ($this->calendarScale === 'week') {
            $this->anchorDate = $date;
        }
    }

    public function updatedCalendarScale(string $value): void
    {
        if ($this->selectedDate !== '') {
            $this->anchorDate = $this->selectedDate;
        }
    }

    public function previousPeriod(): void
    {
        $anchor = Carbon::parse($this->anchorDate);
        $this->anchorDate = $this->calendarScale === 'week'
            ? $anchor->subWeek()->format('Y-m-d')
            : $anchor->subMonthNoOverflow()->startOfMonth()->format('Y-m-d');
    }

    public function nextPeriod(): void
    {
        $anchor = Carbon::parse($this->anchorDate);
        $this->anchorDate = $this->calendarScale === 'week'
            ? $anchor->addWeek()->format('Y-m-d')
            : $anchor->addMonthNoOverflow()->startOfMonth()->format('Y-m-d');
    }

    public function goToToday(): void
    {
        $today = today()->format('Y-m-d');
        $this->anchorDate = $today;
        $this->selectedDate = $today;
    }

    /**
     * @return Collection<int, Order>
     */
    public function listOrders(): Collection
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
        $setting = BakerySetting::current();
        $workingDays = $setting->working_days ?? [1, 2, 3, 4, 5, 6];
        $dailyLimit = max(1, $setting->daily_order_limit);

        $anchor = Carbon::parse($this->anchorDate !== '' ? $this->anchorDate : today()->format('Y-m-d'));
        $selected = Carbon::parse($this->selectedDate !== '' ? $this->selectedDate : today()->format('Y-m-d'));

        if ($this->calendarScale === 'week') {
            $rangeStart = $anchor->copy()->startOfWeek(Carbon::MONDAY);
            $rangeEnd = $rangeStart->copy()->addDays(6)->endOfDay();
        } else {
            $rangeStart = $anchor->copy()->startOfMonth()->startOfWeek(Carbon::MONDAY);
            $rangeEnd = $anchor->copy()->endOfMonth()->endOfWeek(Carbon::SUNDAY)->endOfDay();
        }

        $calendarOrders = Order::query()
            ->whereBetween('delivery_at', [$rangeStart, $rangeEnd])
            ->where('status', '!=', OrderStatus::Cancelled->value)
            ->get(['id', 'delivery_at']);

        $countsByDate = [];
        foreach ($calendarOrders as $order) {
            $key = $order->delivery_at->format('Y-m-d');
            $countsByDate[$key] = ($countsByDate[$key] ?? 0) + 1;
        }

        $days = [];
        $cursor = $rangeStart->copy();
        while ($cursor->lte($rangeEnd)) {
            $dateStr = $cursor->format('Y-m-d');
            $count = $countsByDate[$dateStr] ?? 0;
            $days[] = [
                'date' => $dateStr,
                'day' => $cursor->day,
                'inMonth' => $this->calendarScale === 'week' || $cursor->month === $anchor->month,
                'isToday' => $cursor->isToday(),
                'isSelected' => $dateStr === $selected->format('Y-m-d'),
                'isWorkingDay' => in_array($cursor->dayOfWeek, $workingDays, true),
                'count' => $count,
                'isFull' => $count >= $dailyLimit,
            ];
            $cursor->addDay();
        }

        $selectedDayOrders = Order::query()
            ->with(['customer', 'items'])
            ->whereDate('delivery_at', $selected)
            ->orderBy('delivery_at')
            ->get();

        return [
            'orders' => $this->viewMode === 'list' ? $this->listOrders() : collect(),
            'todayCapacity' => $capacityChecker->check(today()),
            'calendarDays' => $days,
            'calendarTitle' => DateHelper::formatMonthYearFull($anchor),
            'selectedDateFormatted' => $selected->format('d/m/Y'),
            'selectedDateIsWorking' => in_array($selected->dayOfWeek, $workingDays, true),
            'selectedDayOrders' => $selectedDayOrders,
            'dailyLimit' => $dailyLimit,
            'money' => Money::class,
        ];
    }
};
?>

<div class="flex flex-col gap-4 sm:gap-5">
    <div class="flex flex-wrap items-center justify-between gap-2.5 sm:gap-3">
        <div>
            <h1 class="text-xl font-bold tracking-tight text-bakery-ink sm:text-2xl">Encomendas</h1>
            <p class="mt-0.5 text-sm text-bakery-muted tabular-nums">
                @if ($todayCapacity['count'] > 0)
                    {{ $todayCapacity['count'] }} de {{ $todayCapacity['limit'] }} encomendas de hoje
                @else
                    Agenda de entregas e retiradas (limite de {{ $todayCapacity['limit'] }} por dia)
                @endif
            </p>
        </div>

        <div class="flex w-full items-center gap-2 sm:w-auto">
            <div class="flex shrink-0 rounded-xl border border-bakery-border bg-bakery-surface p-1">
                <button
                    type="button"
                    wire:click="$set('viewMode', 'calendar')"
                    class="min-h-[38px] rounded-lg px-3 text-sm font-semibold transition {{ $viewMode === 'calendar' ? 'bg-bakery-ink text-white' : 'text-bakery-muted hover:text-bakery-ink' }}"
                >
                    Calendário
                </button>
                <button
                    type="button"
                    wire:click="$set('viewMode', 'list')"
                    class="min-h-[38px] rounded-lg px-3 text-sm font-semibold transition {{ $viewMode === 'list' ? 'bg-bakery-ink text-white' : 'text-bakery-muted hover:text-bakery-ink' }}"
                >
                    Lista
                </button>
            </div>

            <a
                href="{{ route('orders.create') }}"
                wire:navigate
                class="inline-flex min-h-[46px] flex-1 items-center justify-center gap-1.5 rounded-xl bg-bakery-accent px-4 text-sm font-semibold text-white transition hover:bg-bakery-accent-dark active:scale-[0.98] sm:flex-initial sm:px-5"
            >
                <flux:icon.plus variant="solid" class="size-5 shrink-0" />
                <span class="truncate">Nova encomenda</span>
            </a>
        </div>
    </div>

    @if ($viewMode === 'calendar')
        <div class="grid grid-cols-1 gap-5 lg:grid-cols-12 lg:items-start">
            <section class="flex flex-col gap-4 rounded-xl border border-bakery-border bg-bakery-surface p-4 lg:col-span-7">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div class="flex items-center gap-1.5">
                        <button
                            type="button"
                            wire:click="previousPeriod"
                            aria-label="Período anterior"
                            class="flex size-11 items-center justify-center rounded-xl border border-bakery-border bg-bakery-bg text-bakery-ink hover:bg-bakery-surface-muted"
                        >
                            <flux:icon.chevron-left variant="solid" class="size-5" />
                        </button>
                        <p class="min-w-[140px] text-center text-base font-bold text-bakery-ink">{{ $calendarTitle }}</p>
                        <button
                            type="button"
                            wire:click="nextPeriod"
                            aria-label="Próximo período"
                            class="flex size-11 items-center justify-center rounded-xl border border-bakery-border bg-bakery-bg text-bakery-ink hover:bg-bakery-surface-muted"
                        >
                            <flux:icon.chevron-right variant="solid" class="size-5" />
                        </button>
                    </div>

                    <div class="flex items-center gap-2">
                        <button
                            type="button"
                            wire:click="goToToday"
                            class="min-h-[38px] rounded-lg border border-bakery-border bg-bakery-bg px-3 text-xs font-semibold text-bakery-ink hover:bg-bakery-surface-muted"
                        >
                            Hoje
                        </button>
                        <div class="flex rounded-lg border border-bakery-border bg-bakery-bg p-0.5">
                            <button
                                type="button"
                                wire:click="$set('calendarScale', 'week')"
                                class="min-h-[34px] rounded-md px-2.5 text-xs font-semibold {{ $calendarScale === 'week' ? 'bg-bakery-surface text-bakery-ink shadow-xs' : 'text-bakery-muted' }}"
                            >
                                Semana
                            </button>
                            <button
                                type="button"
                                wire:click="$set('calendarScale', 'month')"
                                class="min-h-[34px] rounded-md px-2.5 text-xs font-semibold {{ $calendarScale === 'month' ? 'bg-bakery-surface text-bakery-ink shadow-xs' : 'text-bakery-muted' }}"
                            >
                                Mês
                            </button>
                        </div>
                    </div>
                </div>

                <div class="grid grid-cols-7 gap-1 text-center text-xs font-semibold text-bakery-muted">
                    <span>Seg</span>
                    <span>Ter</span>
                    <span>Qua</span>
                    <span>Qui</span>
                    <span>Sex</span>
                    <span>Sáb</span>
                    <span>Dom</span>
                </div>

                <div class="grid grid-cols-7 gap-1 sm:gap-1.5">
                    @foreach ($calendarDays as $cell)
                        @php
                            $cellClasses = match (true) {
                                $cell['isSelected'] => 'border-bakery-accent bg-bakery-accent-soft text-bakery-ink ring-1 ring-bakery-accent',
                                ! $cell['isWorkingDay'] => 'border-dashed border-bakery-border bg-bakery-surface-muted text-bakery-muted',
                                default => 'border-bakery-border bg-bakery-surface text-bakery-ink hover:bg-bakery-bg',
                            };
                        @endphp
                        <button
                            type="button"
                            wire:key="cal-{{ $cell['date'] }}"
                            wire:click="selectDay('{{ $cell['date'] }}')"
                            class="flex min-h-[56px] flex-col items-center justify-between rounded-xl border p-1 text-center transition sm:min-h-[62px] sm:p-1.5 {{ $cellClasses }} {{ ! $cell['inMonth'] ? 'opacity-45' : '' }}"
                        >
                            <span class="flex size-6 items-center justify-center rounded-full text-xs font-bold tabular-nums {{ $cell['isToday'] ? 'bg-bakery-accent text-white' : '' }}">
                                {{ $cell['day'] }}
                            </span>

                            @if (! $cell['isWorkingDay'])
                                <span class="text-[10px] font-semibold leading-tight tabular-nums {{ $cell['count'] > 0 ? 'text-bakery-warning' : 'text-bakery-muted' }}">
                                    @if ($cell['count'] > 0)
                                        <span class="block sm:inline">Folga</span>
                                        <span class="hidden sm:inline"> · </span>
                                        <span class="block sm:inline">{{ $cell['count'] }}/{{ $dailyLimit }}</span>
                                    @else
                                        Folga
                                    @endif
                                </span>
                            @else
                                <span class="text-[11px] font-bold tabular-nums {{ $cell['isFull'] ? 'text-bakery-danger' : ($cell['count'] > 0 ? 'text-bakery-accent' : 'text-bakery-muted/80') }}">
                                    {{ $cell['count'] }}/{{ $dailyLimit }}
                                </span>
                            @endif
                        </button>
                    @endforeach
                </div>
            </section>

            <section class="flex flex-col gap-3 rounded-xl border border-bakery-border bg-bakery-surface p-4 lg:col-span-5">
                <div class="flex items-center justify-between gap-2">
                    <div>
                        <h2 class="text-base font-bold tabular-nums text-bakery-ink">Dia {{ $selectedDateFormatted }}</h2>
                        @if (! $selectedDateIsWorking)
                            <p class="text-xs font-semibold text-bakery-warning">Dia marcado como folga nas configurações.</p>
                        @endif
                    </div>
                    <span class="text-xs font-semibold tabular-nums text-bakery-muted">
                        {{ $selectedDayOrders->where('status', '!=', OrderStatus::Cancelled)->count() }}/{{ $dailyLimit }}
                    </span>
                </div>

                @if ($selectedDayOrders->isEmpty())
                    <p class="rounded-xl bg-bakery-bg p-4 text-sm text-bakery-muted">
                        Nenhuma encomenda marcada para este dia.
                    </p>
                @else
                    <div class="divide-y divide-bakery-border">
                        @foreach ($selectedDayOrders as $order)
                            <a
                                wire:key="cal-order-{{ $order->id }}"
                                href="{{ route('orders.show', $order) }}"
                                wire:navigate
                                class="flex min-h-[60px] items-center justify-between gap-3 py-3 transition hover:opacity-80"
                            >
                                <div class="min-w-0">
                                    <p class="truncate text-base font-semibold text-bakery-ink">{{ $order->customer->name }}</p>
                                    <p class="truncate text-xs text-bakery-muted tabular-nums">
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
    @else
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

        <div class="scroll-fade-x -mx-1 flex flex-nowrap gap-1.5 overflow-x-auto px-1 pb-0.5 sm:mx-0 sm:flex-wrap sm:gap-2 sm:px-0 sm:pb-0">
            @foreach (['active' => 'Em aberto', 'all' => 'Todos', 'pending' => 'Pedido', 'confirmed' => 'Confirmado', 'preparing' => 'Em preparo', 'ready' => 'Pronto', 'delivered' => 'Entregue'] as $key => $label)
                <button
                    type="button"
                    wire:click="$set('status', '{{ $key }}')"
                    class="min-h-[40px] shrink-0 whitespace-nowrap rounded-xl border px-3.5 text-xs font-semibold transition {{ $status === $key ? 'border-bakery-ink bg-bakery-ink text-white' : 'border-bakery-border bg-bakery-surface text-bakery-muted' }}"
                >
                    {{ $label }}
                </button>
            @endforeach
        </div>

        @if ($orders->isEmpty())
            <div class="rounded-xl border border-bakery-border bg-bakery-surface p-8 text-center">
                <p class="text-base font-bold text-bakery-ink">Nenhuma encomenda neste filtro</p>
                <p class="mt-1 text-sm text-bakery-muted">Toque em Nova encomenda para anotar um pedido.</p>
            </div>
        @else
            <div class="grid grid-cols-1 gap-3 lg:grid-cols-2">
                @foreach ($orders as $order)
                    <a
                        wire:key="order-{{ $order->id }}"
                        href="{{ route('orders.show', $order) }}"
                        wire:navigate
                        class="flex flex-col gap-2.5 rounded-xl border border-bakery-border bg-bakery-surface p-4 transition hover:bg-bakery-surface-muted"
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
    @endif
</div>
