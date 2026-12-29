<?php

use App\Enums\RaffleTicketStatus;
use App\Models\BakerySetting;
use App\Models\Customer;
use App\Models\Raffle;
use App\Models\RafflePrize;
use App\Models\RaffleTicket;
use App\Services\PixPayload;
use App\Services\RaffleService;
use App\Services\RecipeCostCalculator;
use App\Services\WhatsAppMessageBuilder;
use App\Support\Money;
use App\Support\Phone;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts::app')] #[Title('Números da rifa')] class extends Component
{
    public Raffle $raffle;

    /** @var array<int, int> */
    public array $selectedNumbers = [];

    public bool $showReserveModal = false;

    public string $buyer_name = '';

    public string $buyer_phone = '';

    public string $customer_id = '';

    public bool $mark_paid_now = false;

    public ?int $activeTicketId = null;

    public bool $showTicketModal = false;

    public bool $showDrawModal = false;

    public bool $includeReservedInDraw = false;

    public bool $showEditPrizeModal = false;

    public ?int $editingPrizeId = null;

    public string $editPrizeDescription = '';

    public string $editPrizeQuantity = '1';

    public string $editPrizeCost = '';

    public bool $showShareModal = false;

    public string $shareDraft = '';

    public string $actionError = '';

    public function mount(Raffle $raffle): void
    {
        $this->raffle = $raffle;
    }

    public function tapNumber(int $number): void
    {
        $this->actionError = '';

        $ticket = $this->raffle->tickets()->where('number', $number)->first();
        if ($ticket === null) {
            return;
        }

        if ($ticket->status === RaffleTicketStatus::Available) {
            if ($this->raffle->isDrawn()) {
                return;
            }

            if (in_array($number, $this->selectedNumbers, true)) {
                $this->selectedNumbers = array_values(array_filter(
                    $this->selectedNumbers,
                    fn (int $n): bool => $n !== $number,
                ));
            } else {
                $this->selectedNumbers[] = $number;
                sort($this->selectedNumbers);
            }

            return;
        }

        $this->activeTicketId = $ticket->id;
        $this->showTicketModal = true;
    }

    public function updatedCustomerId(string $value): void
    {
        if ($value === '') {
            return;
        }

        $customer = Customer::query()->find((int) $value);
        if ($customer !== null) {
            $this->buyer_name = $customer->name;
            $this->buyer_phone = $customer->phone;
        }
    }

    public function openReserveModal(bool $markPaid = false): void
    {
        if ($this->selectedNumbers === []) {
            return;
        }

        $this->mark_paid_now = $markPaid;
        $this->actionError = '';
        $this->showReserveModal = true;
    }

    public function confirmReservation(RaffleService $service): void
    {
        $this->validate([
            'buyer_name' => ['required', 'string', 'max:120'],
            'buyer_phone' => ['nullable', 'string', 'max:30'],
        ], [
            'buyer_name.required' => 'Escreva o nome de quem comprou.',
        ]);

        $firstNumber = $this->selectedNumbers[0] ?? null;
        $wasPaid = $this->mark_paid_now;

        try {
            $service->reserveTickets(
                raffle: $this->raffle,
                numbers: $this->selectedNumbers,
                buyerName: $this->buyer_name,
                buyerPhone: $this->buyer_phone,
                customerId: $this->customer_id !== '' ? (int) $this->customer_id : null,
                markPaid: $wasPaid,
            );
        } catch (\DomainException $e) {
            $this->actionError = $e->getMessage();

            return;
        }

        $this->reset(['selectedNumbers', 'showReserveModal', 'buyer_name', 'buyer_phone', 'customer_id', 'mark_paid_now', 'actionError']);
        $this->raffle->refresh();

        if (! $wasPaid && $firstNumber !== null) {
            $ticket = $this->raffle->tickets()->where('number', $firstNumber)->first();
            if ($ticket !== null) {
                $this->activeTicketId = $ticket->id;
                $this->showTicketModal = true;
            }
        }

        session()->flash('status', $wasPaid ? 'Números marcados como pagos!' : 'Números reservados! Envie a cobrança abaixo.');
    }

    public function markActivePaid(RaffleService $service): void
    {
        $ticket = $this->activeTicketId ? RaffleTicket::query()->find($this->activeTicketId) : null;
        if ($ticket === null) {
            return;
        }

        try {
            $service->markPaid($ticket);
        } catch (\DomainException $e) {
            $this->actionError = $e->getMessage();

            return;
        }

        $this->raffle->refresh();
        session()->flash('status', 'Número marcado como pago!');
    }

    public function markAllActiveBuyerPaid(RaffleService $service): void
    {
        $ticket = $this->activeTicketId ? RaffleTicket::query()->find($this->activeTicketId) : null;
        if ($ticket === null) {
            return;
        }

        try {
            $count = $service->markAllBuyerTicketsPaid($this->raffle, $ticket->buyer_phone, $ticket->buyer_name);
        } catch (\DomainException $e) {
            $this->actionError = $e->getMessage();

            return;
        }

        $this->raffle->refresh();
        session()->flash('status', $count === 1 ? '1 número marcado como pago!' : "{$count} números marcados como pagos!");
    }

    public function releaseActiveTicket(RaffleService $service): void
    {
        $ticket = $this->activeTicketId ? RaffleTicket::query()->find($this->activeTicketId) : null;
        if ($ticket === null) {
            return;
        }

        try {
            $service->releaseTicket($ticket);
        } catch (\DomainException $e) {
            $this->actionError = $e->getMessage();

            return;
        }

        $this->reset(['activeTicketId', 'showTicketModal', 'actionError']);
        $this->raffle->refresh();
        session()->flash('status', 'Número liberado.');
    }

    public function confirmDraw(RaffleService $service): void
    {
        try {
            $winner = $service->draw($this->raffle, includeReserved: $this->includeReservedInDraw);
        } catch (\DomainException $e) {
            $this->actionError = $e->getMessage();
            $this->showDrawModal = false;

            return;
        }

        $this->showDrawModal = false;
        $this->includeReservedInDraw = false;
        $this->raffle->refresh();
        session()->flash('status', "Sorteado! Ganhador: número {$winner->formattedNumber()} ({$winner->buyer_name}).");
    }

    public function startEditPrize(int $prizeId): void
    {
        $prize = $this->raffle->prizes()->with('product.ingredients.ingredient')->find($prizeId);
        if ($prize === null) {
            return;
        }

        $this->editingPrizeId = $prize->id;
        $this->editPrizeDescription = $prize->description;
        $this->editPrizeQuantity = fmod($prize->quantity, 1.0) === 0.0
            ? (string) (int) $prize->quantity
            : str_replace('.', ',', (string) $prize->quantity);
        $this->editPrizeCost = Money::toInput($prize->cost_cents);
        $this->showEditPrizeModal = true;
    }

    public function updatedEditPrizeQuantity(): void
    {
        if ($this->editingPrizeId === null) {
            return;
        }

        $prize = $this->raffle->prizes()->with('product.ingredients.ingredient')->find($this->editingPrizeId);
        if ($prize?->product === null) {
            return;
        }

        $qty = max(0.01, (float) str_replace(',', '.', trim($this->editPrizeQuantity ?: '1')));
        $unitCost = app(RecipeCostCalculator::class)->calculate($prize->product)['unit_cost_cents'];
        $this->editPrizeCost = Money::toInput((int) round($unitCost * $qty));
    }

    public function savePrizeEdit(): void
    {
        $this->validate([
            'editPrizeDescription' => ['required', 'string', 'max:120'],
            'editPrizeQuantity' => ['required', 'string'],
            'editPrizeCost' => ['nullable', 'string'],
        ]);

        $prize = $this->editingPrizeId ? $this->raffle->prizes()->with('product')->find($this->editingPrizeId) : null;
        if ($prize === null) {
            return;
        }

        $qty = max(0.01, (float) str_replace(',', '.', trim($this->editPrizeQuantity ?: '1')));
        $costCents = max(0, Money::parseToCents($this->editPrizeCost));
        $saleValueCents = $prize->product !== null
            ? (int) round($prize->product->price_cents * $qty)
            : $prize->sale_value_cents;

        $prize->update([
            'description' => trim($this->editPrizeDescription),
            'quantity' => $qty,
            'cost_cents' => $costCents,
            'sale_value_cents' => $saleValueCents,
        ]);

        $this->reset(['showEditPrizeModal', 'editingPrizeId', 'editPrizeDescription', 'editPrizeQuantity', 'editPrizeCost']);
        $this->raffle->refresh();
        session()->flash('status', 'Prêmio atualizado!');
    }

    public function openShareModal(WhatsAppMessageBuilder $wa): void
    {
        $tickets = $this->raffle->tickets()->get();
        $prizes = $this->raffle->prizes()->get();
        $setting = BakerySetting::current();

        $this->shareDraft = $this->raffle->isDrawn()
            ? $wa->raffleResultsPost($this->raffle, $prizes)
            : $wa->raffleStatusPost($this->raffle, $tickets, $prizes, $setting->pix_key);
        $this->showShareModal = true;
    }

    public function with(PixPayload $pix, WhatsAppMessageBuilder $wa, RaffleService $raffleService): array
    {
        $tickets = $this->raffle->tickets()->get();
        $paidCount = $tickets->where('status', RaffleTicketStatus::Paid)->count();
        $reservedCount = $tickets->where('status', RaffleTicketStatus::Reserved)->count();
        $availableCount = $tickets->where('status', RaffleTicketStatus::Available)->count();
        $soldCount = $paidCount + $reservedCount;
        $collectedCents = $paidCount * $this->raffle->ticket_price_cents;
        $pendingCents = $reservedCount * $this->raffle->ticket_price_cents;

        $setting = BakerySetting::current();
        $activeTicket = $this->activeTicketId ? $tickets->firstWhere('id', $this->activeTicketId) : null;
        $buyerNumbers = [];
        $buyerUnpaidCount = 0;
        $buyerTotalCents = 0;
        $buyerPixCode = '';
        $buyerPixQr = '';
        $buyerWaUrl = '';
        $buyerWaMessage = '';

        if ($activeTicket !== null && filled($activeTicket->buyer_name)) {
            $hasPhone = filled($activeTicket->buyer_phone);
            $buyerTickets = $tickets->filter(function (RaffleTicket $t) use ($activeTicket, $hasPhone): bool {
                if ($t->status === RaffleTicketStatus::Available) {
                    return false;
                }

                if ($hasPhone) {
                    return $t->buyer_phone === $activeTicket->buyer_phone;
                }

                return ! filled($t->buyer_phone) && $t->buyer_name === $activeTicket->buyer_name;
            });
            $unpaidTickets = $buyerTickets->where('status', RaffleTicketStatus::Reserved);
            $buyerUnpaidCount = $unpaidTickets->count();
            $buyerNumbers = $buyerTickets->pluck('number')->all();
            $chargeCount = $unpaidTickets->isNotEmpty() ? $unpaidTickets->count() : $buyerTickets->count();
            $buyerTotalCents = $chargeCount * $this->raffle->ticket_price_cents;

            if ($setting->hasValidPixConfiguration() && $unpaidTickets->isNotEmpty()) {
                $buyerPixCode = $pix->generate(
                    pixKey: $setting->pix_key,
                    merchantName: $setting->pixMerchantName(),
                    merchantCity: $setting->pix_city,
                    amountCents: $buyerTotalCents,
                    txid: 'RIFA'.$this->raffle->id,
                );
                $buyerPixQr = $pix->qrSvgDataUri($buyerPixCode);
            }

            $buyerWaMessage = $wa->raffleConfirmation(
                raffleTitle: $this->raffle->title,
                buyerName: $activeTicket->buyer_name ?? 'Cliente',
                numbers: $buyerNumbers,
                totalCents: $buyerTotalCents,
                isPaid: $unpaidTickets->isEmpty(),
                pixCode: $buyerPixCode !== '' ? $buyerPixCode : null,
            );

            if ($hasPhone) {
                $buyerWaUrl = $wa->url((string) $activeTicket->buyer_phone, $buyerWaMessage);
            }
        }

        $winnerWaUrl = $this->raffle->isDrawn() && filled($this->raffle->winner_phone)
            ? $wa->url(
                $this->raffle->winner_phone,
                $wa->raffleWinner($this->raffle->title, $this->raffle->winner_name ?? 'Ganhador', (int) $this->raffle->winner_number),
            )
            : '';

        $prizes = $this->raffle->prizes()->with('product')->get();
        $prizeCostCents = (int) $prizes->sum('cost_cents');
        $raffleProfitCents = $collectedCents - $prizeCostCents;
        $winnerNumbers = $prizes->pluck('winner_number')->filter()->map(fn ($n): int => (int) $n)->all();
        if ($winnerNumbers === [] && $this->raffle->winner_number !== null) {
            $winnerNumbers = [$this->raffle->winner_number];
        }

        $prizeWinnerWaUrls = [];
        foreach ($prizes as $prize) {
            if ($prize->winner_number !== null && filled($prize->winner_phone)) {
                $prizeWinnerWaUrls[$prize->id] = $wa->url(
                    $prize->winner_phone,
                    $wa->raffleWinner("{$this->raffle->title} ({$prize->position}º prêmio: {$prize->description})", $prize->winner_name ?? 'Ganhador', $prize->winner_number),
                );
            }
        }

        $raffleShareText = $this->raffle->isDrawn()
            ? $wa->raffleResultsPost($this->raffle, $prizes)
            : $wa->raffleStatusPost($this->raffle, $tickets, $prizes, $setting->pix_key);

        return [
            'tickets' => $tickets,
            'prizes' => $prizes,
            'winnerNumbers' => $winnerNumbers,
            'prizeWinnerWaUrls' => $prizeWinnerWaUrls,
            'raffleShareText' => $raffleShareText,
            'paidCount' => $paidCount,
            'reservedCount' => $reservedCount,
            'availableCount' => $availableCount,
            'soldCount' => $soldCount,
            'collectedCents' => $collectedCents,
            'pendingCents' => $pendingCents,
            'prizeCostCents' => $prizeCostCents,
            'raffleProfitCents' => $raffleProfitCents,
            'activeTicket' => $activeTicket,
            'buyerNumbers' => $buyerNumbers,
            'buyerUnpaidCount' => $buyerUnpaidCount,
            'buyerTotalCents' => $buyerTotalCents,
            'buyerPixCode' => $buyerPixCode,
            'buyerPixQr' => $buyerPixQr,
            'buyerWaUrl' => $buyerWaUrl,
            'buyerWaMessage' => $buyerWaMessage,
            'isBeforeDrawDate' => $this->raffle->draw_date->isFuture(),
            'drawBlockReason' => $raffleService->drawValidationError($this->raffle, $this->includeReservedInDraw),
            'winnerWaUrl' => $winnerWaUrl,
            'customerOptions' => Customer::query()->orderBy('name')->pluck('name', 'id')->all(),
            'money' => Money::class,
        ];
    }
};
?>

<div class="flex flex-col gap-4">
    <div class="flex items-center justify-between gap-3">
        <a href="{{ route('raffles.index') }}" wire:navigate class="inline-flex min-h-[44px] items-center gap-1.5 text-sm font-semibold text-bakery-muted hover:text-bakery-ink">
            <flux:icon.chevron-left variant="solid" class="size-4" />
            Todas as rifas
        </a>

        @if (! $raffle->isDrawn())
            <flux:button
                type="button"
                wire:click="$set('showDrawModal', true)"
                class="!bg-bakery-ink !text-white font-semibold"
                size="sm"
            >
                Sortear agora
            </flux:button>
        @endif
    </div>

    <section class="rounded-2xl border border-bakery-border bg-bakery-surface p-4 sm:p-5">
        <h1 class="text-xl font-bold text-bakery-ink">{{ $raffle->title }}</h1>
        <p class="mt-0.5 text-sm text-bakery-muted tabular-nums">
            {{ $money::format($raffle->ticket_price_cents) }} por número · Sorteio em {{ $raffle->draw_date->format('d/m/Y') }}
        </p>

        @if ($prizes->isNotEmpty())
            <div class="mt-3 rounded-xl bg-bakery-bg p-3.5 text-sm">
                <p class="text-xs font-semibold uppercase tracking-wide text-bakery-muted">
                    {{ $prizes->count() === 1 ? 'Prêmio' : 'Prêmios' }}
                </p>
                <ol class="mt-1.5 flex flex-col gap-2 text-bakery-ink">
                    @foreach ($prizes as $prize)
                        <li wire:key="prize-row-{{ $prize->id }}" class="flex flex-wrap items-center justify-between gap-2">
                            <div class="min-w-0 flex-1">
                                <span class="font-bold tabular-nums">{{ $prize->position }}º:</span>
                                <span>{{ $prize->description }}</span>
                                @if ($prize->product !== null && $prize->quantity != 1.0)
                                    <span class="text-xs text-bakery-muted tabular-nums">({{ str_replace('.', ',', rtrim(rtrim(number_format($prize->quantity, 2, '.', ''), '0'), '.')) }} {{ $prize->product->unit->shortLabel() }})</span>
                                @endif
                                @if ($prize->cost_cents > 0 || $prize->sale_value_cents > 0)
                                    <span class="block text-xs text-bakery-muted tabular-nums">
                                        Custo: {{ $money::format($prize->cost_cents) }}@if ($prize->sale_value_cents > 0) · Preço normal: {{ $money::format($prize->sale_value_cents) }}@endif
                                    </span>
                                @endif
                            </div>
                            <button
                                type="button"
                                wire:click="startEditPrize({{ $prize->id }})"
                                class="inline-flex min-h-[36px] items-center rounded-lg border border-bakery-border bg-bakery-surface px-2.5 text-xs font-semibold text-bakery-ink hover:bg-bakery-surface-muted"
                            >
                                Editar prêmio
                            </button>
                        </li>
                    @endforeach
                </ol>
            </div>
        @endif

        @if ($prizeCostCents > 0)
            <div class="mt-3 grid grid-cols-2 divide-x divide-y divide-bakery-border rounded-xl border border-bakery-border bg-bakery-bg text-sm sm:grid-cols-3 sm:divide-y-0">
                <div class="px-3 py-2.5">
                    <p class="text-xs text-bakery-muted">Arrecadado</p>
                    <p class="mt-0.5 font-bold tabular-nums text-bakery-success">{{ $money::format($collectedCents) }}</p>
                </div>
                <div class="px-3 py-2.5">
                    <p class="text-xs text-bakery-muted">Gasto prêmios</p>
                    <p class="mt-0.5 font-bold tabular-nums text-bakery-ink">{{ $money::format($prizeCostCents) }}</p>
                </div>
                <div class="col-span-2 px-3 py-2.5 sm:col-span-1">
                    <p class="text-xs text-bakery-muted">Sobra</p>
                    <p class="mt-0.5 font-bold tabular-nums {{ $raffleProfitCents >= 0 ? 'text-bakery-success' : 'text-bakery-danger' }}">{{ $money::format($raffleProfitCents) }}</p>
                </div>
            </div>
        @endif

        @if ($raffle->isDrawn())
            <div class="mt-4 flex flex-col gap-3 rounded-xl bg-bakery-success-soft p-4 text-bakery-success">
                @if ($prizes->isNotEmpty())
                    @foreach ($prizes as $prize)
                        <div class="flex flex-wrap items-center justify-between gap-2 {{ ! $loop->first ? 'border-t border-bakery-success/20 pt-2.5' : '' }}">
                            <div>
                                <p class="text-xs font-semibold uppercase tracking-wide opacity-90">
                                    {{ $prize->position }}º prêmio · {{ $prize->description }}
                                </p>
                                <p class="text-base font-bold tabular-nums">
                                    Nº {{ $prize->formattedWinnerNumber() }} · {{ $prize->winner_name }}
                                </p>
                            </div>
                            @if (! empty($prizeWinnerWaUrls[$prize->id]))
                                <a href="{{ $prizeWinnerWaUrls[$prize->id] }}" target="_blank" rel="noopener noreferrer" class="inline-flex min-h-[44px] items-center justify-center gap-1.5 rounded-xl bg-bakery-success px-3.5 text-sm font-semibold text-white">
                                    <flux:icon.chat-bubble-left-ellipsis variant="solid" class="size-4" />
                                    Avisar
                                </a>
                            @endif
                        </div>
                    @endforeach
                @else
                    <p class="text-lg font-bold">
                        Ganhador: nº {{ str_pad((string) $raffle->winner_number, 2, '0', STR_PAD_LEFT) }} · {{ $raffle->winner_name }}
                    </p>
                @endif
                <p class="text-xs tabular-nums opacity-90">
                    Sorteado em {{ $raffle->drawn_at?->format('d/m/Y \à\s H:i') }}.
                </p>
                @if ($prizes->isEmpty() && $winnerWaUrl !== '')
                    <a href="{{ $winnerWaUrl }}" target="_blank" rel="noopener noreferrer" class="inline-flex min-h-[48px] items-center justify-center gap-2 rounded-xl bg-bakery-success px-4 text-base font-semibold text-white">
                        <flux:icon.chat-bubble-left-ellipsis variant="solid" class="size-5" />
                        Avisar ganhador no WhatsApp
                    </a>
                @endif
            </div>
        @endif

        <div class="mt-4 grid grid-cols-2 gap-3 text-sm {{ $prizeCostCents > 0 ? 'sm:grid-cols-3' : 'sm:grid-cols-4' }}">
            <div class="rounded-xl bg-bakery-bg p-3">
                <p class="text-bakery-muted">Pagos</p>
                <p class="text-lg font-bold tabular-nums text-bakery-success">{{ $paidCount }}/{{ $raffle->total_numbers }}</p>
            </div>
            <div class="rounded-xl bg-bakery-bg p-3">
                <p class="text-bakery-muted">Reservados</p>
                <p class="text-lg font-bold tabular-nums text-bakery-warning">{{ $reservedCount }}</p>
                @if ($pendingCents > 0)
                    <p class="text-xs font-medium tabular-nums text-bakery-warning">Falta {{ $money::format($pendingCents) }}</p>
                @endif
            </div>
            <div class="rounded-xl bg-bakery-bg p-3">
                <p class="text-bakery-muted">Livres</p>
                <p class="text-lg font-bold tabular-nums text-bakery-ink">{{ $availableCount }}</p>
            </div>
            @if ($prizeCostCents === 0)
                <div class="rounded-xl bg-bakery-bg p-3">
                    <p class="text-bakery-muted">Arrecadado</p>
                    <p class="text-lg font-bold tabular-nums text-bakery-success">{{ $money::format($collectedCents) }}</p>
                </div>
            @endif
        </div>

        <div class="mt-4">
            <button
                type="button"
                wire:click="openShareModal"
                class="flex min-h-[48px] w-full items-center justify-center gap-2 rounded-xl border border-bakery-border bg-bakery-bg px-4 text-sm font-semibold text-bakery-ink transition hover:bg-bakery-surface-muted"
            >
                <flux:icon.clipboard-document-check variant="solid" class="size-5 text-bakery-accent" />
                <span>{{ $raffle->isDrawn() ? 'Conferir e copiar resultado para WhatsApp' : 'Conferir e copiar rifa para WhatsApp' }}</span>
            </button>
        </div>
    </section>

    @if ($actionError !== '')
        <div role="alert" class="rounded-xl border border-bakery-danger/40 bg-bakery-danger-soft px-4 py-3 text-sm font-semibold text-bakery-danger">
            {{ $actionError }}
        </div>
    @endif

    <div class="flex flex-wrap gap-3 text-xs font-semibold text-bakery-muted">
        <span class="inline-flex items-center gap-1.5"><span class="size-3 rounded-sm border border-bakery-border bg-bakery-surface"></span> Livre</span>
        <span class="inline-flex items-center gap-1.5"><span class="size-3 rounded-sm border border-bakery-warning/40 bg-bakery-warning-soft"></span> Reservado</span>
        <span class="inline-flex items-center gap-1.5"><span class="size-3 rounded-sm border border-bakery-success/40 bg-bakery-success-soft"></span> Pago</span>
        @if (! $raffle->isDrawn())
            <span class="inline-flex items-center gap-1.5"><span class="size-3 rounded-sm bg-bakery-accent"></span> Selecionado</span>
        @else
            <span class="inline-flex items-center gap-1.5"><span class="size-3 rounded-sm bg-amber-500"></span> Ganhador</span>
        @endif
    </div>

    <div class="grid grid-cols-5 gap-2 sm:grid-cols-10">
        @foreach ($tickets as $ticket)
            @php
                $isSelected = in_array($ticket->number, $selectedNumbers, true);
                $isWinner = $raffle->isDrawn() && in_array($ticket->number, $winnerNumbers, true);
                $firstName = filled($ticket->buyer_name) ? strtok(trim($ticket->buyer_name), ' ') : '';
                $classes = match (true) {
                    $isWinner => 'border-amber-600 bg-amber-500 text-white ring-2 ring-amber-500 ring-offset-2',
                    $isSelected => 'border-bakery-accent bg-bakery-accent text-white',
                    $ticket->status === RaffleTicketStatus::Paid => 'border-bakery-success/40 bg-bakery-success-soft text-bakery-success',
                    $ticket->status === RaffleTicketStatus::Reserved => 'border-bakery-warning/40 bg-bakery-warning-soft text-bakery-warning',
                    default => 'border-bakery-border bg-bakery-surface text-bakery-ink hover:bg-bakery-surface-muted',
                };
            @endphp
            <button
                type="button"
                wire:key="ticket-{{ $ticket->id }}"
                wire:click="tapNumber({{ $ticket->number }})"
                class="flex min-h-[54px] flex-col items-center justify-center rounded-xl border px-1 py-1 text-base font-bold leading-tight tabular-nums transition {{ $classes }}"
                aria-label="Número {{ $ticket->formattedNumber() }}, {{ $ticket->status->label() }}{{ $firstName !== '' ? ', '.$ticket->buyer_name : '' }}"
            >
                <span>{{ $ticket->formattedNumber() }}</span>
                @if ($firstName !== '')
                    <span class="mt-0.5 w-full truncate text-center text-[11px] font-semibold leading-none opacity-90">{{ $firstName }}</span>
                @endif
            </button>
        @endforeach
    </div>

    @if ($selectedNumbers !== [])
        <div class="sticky sticky-above-nav z-20 flex flex-col gap-2 rounded-2xl border border-bakery-accent/30 bg-bakery-surface p-3.5 shadow-lg sm:p-4 lg:bottom-4">
            <p class="text-sm font-bold text-bakery-ink tabular-nums">
                {{ count($selectedNumbers) }} selecionado(s) · Total: {{ $money::format(count($selectedNumbers) * $raffle->ticket_price_cents) }}
            </p>
            <div class="grid grid-cols-2 gap-2">
                <flux:button type="button" wire:click="openReserveModal(false)" class="font-semibold">
                    Reservar
                </flux:button>
                <flux:button type="button" wire:click="openReserveModal(true)" variant="primary" class="!bg-bakery-success !text-white font-semibold">
                    Já está pago
                </flux:button>
            </div>
        </div>
    @endif

    <flux:modal wire:model="showReserveModal" class="w-full max-w-md">
        <form wire:submit="confirmReservation" class="flex flex-col gap-4">
            <div>
                <h2 class="text-xl font-bold text-bakery-ink">
                    {{ $mark_paid_now ? 'Marcar como pago' : 'Reservar números' }}
                </h2>
                <p class="mt-0.5 text-sm text-bakery-muted tabular-nums">
                    Números: {{ implode(', ', array_map(fn (int $n) => str_pad((string) $n, 2, '0', STR_PAD_LEFT), $selectedNumbers)) }}
                    ({{ $money::format(count($selectedNumbers) * $raffle->ticket_price_cents) }})
                </p>
            </div>

            @if ($customerOptions !== [])
                <x-select wire:model.live="customer_id" label="Escolher cliente salvo (opcional)" :options="$customerOptions" :value="$customer_id" searchable placeholder="Preencher manualmente" />
            @endif

            <flux:input wire:model="buyer_name" label="Nome de quem pegou" required />
            <flux:input wire:model="buyer_phone" label="WhatsApp (opcional)" type="tel" inputmode="tel" placeholder="(11) 99999-8888" />

            <div class="flex gap-3">
                <flux:button type="button" wire:click="$set('showReserveModal', false)" class="flex-1">Cancelar</flux:button>
                <flux:button type="submit" variant="primary" class="flex-1 !bg-bakery-accent !text-white font-semibold">
                    {{ $mark_paid_now ? 'Salvar como pago' : 'Reservar e cobrar' }}
                </flux:button>
            </div>
        </form>
    </flux:modal>

    <flux:modal wire:model="showTicketModal" class="w-full max-w-md">
        @if ($activeTicket)
            <div class="flex flex-col gap-4">
                <div>
                    <p class="text-sm font-semibold text-bakery-muted">Número {{ $activeTicket->formattedNumber() }}</p>
                    <h2 class="text-xl font-bold text-bakery-ink">{{ $activeTicket->buyer_name }}</h2>
                    <p class="text-sm text-bakery-muted tabular-nums">{{ Phone::format($activeTicket->buyer_phone) }}</p>
                </div>

                @if ($buyerPixCode !== '')
                    <div class="flex flex-col items-center gap-3 rounded-xl bg-bakery-bg p-4" x-data="{ copied: false }">
                        <p class="text-base font-bold tabular-nums text-bakery-ink">
                            Pix pendente: {{ $money::format($buyerTotalCents) }}
                        </p>
                        <img src="{{ $buyerPixQr }}" alt="QR Code Pix" class="size-40 rounded-xl bg-white p-2" />
                        <button
                            type="button"
                            x-on:click="navigator.clipboard?.writeText(@js($buyerPixCode)); copied = true; setTimeout(() => copied = false, 2000)"
                            class="flex min-h-[44px] w-full items-center justify-center rounded-xl bg-bakery-ink px-3 text-sm font-semibold text-white"
                        >
                            <span x-text="copied ? 'Copiado!' : 'Copiar Pix copia e cola'">Copiar Pix copia e cola</span>
                        </button>
                    </div>
                @endif

                <div class="flex flex-col gap-2">
                    @if ($activeTicket->status === RaffleTicketStatus::Reserved && ! $raffle->isDrawn())
                        <flux:button type="button" wire:click="markActivePaid" variant="primary" class="w-full !bg-bakery-success !text-white font-semibold">
                            Marcar número {{ $activeTicket->formattedNumber() }} como pago
                        </flux:button>
                        @if ($buyerUnpaidCount > 1)
                            <flux:button type="button" wire:click="markAllActiveBuyerPaid" class="w-full font-semibold">
                                Marcar todos os {{ $buyerUnpaidCount }} números como pagos
                            </flux:button>
                        @endif
                    @endif

                    @if ($buyerWaUrl !== '')
                        <a href="{{ $buyerWaUrl }}" target="_blank" rel="noopener noreferrer" class="flex min-h-[48px] w-full items-center justify-center gap-2 rounded-xl border border-bakery-border bg-bakery-bg px-4 text-base font-semibold text-bakery-ink">
                            <flux:icon.chat-bubble-left-ellipsis variant="solid" class="size-5 text-bakery-success" />
                            Enviar cobrança no WhatsApp
                        </a>
                    @elseif ($buyerWaMessage !== '')
                        <div x-data="{ copiedMsg: false }">
                            <button
                                type="button"
                                x-on:click="navigator.clipboard?.writeText(@js($buyerWaMessage)); copiedMsg = true; setTimeout(() => copiedMsg = false, 2000)"
                                class="flex min-h-[48px] w-full items-center justify-center gap-2 rounded-xl border border-bakery-border bg-bakery-bg px-4 text-base font-semibold text-bakery-ink"
                            >
                                <flux:icon.clipboard-document-check variant="solid" class="size-5 text-bakery-accent" />
                                <span x-text="copiedMsg ? 'Mensagem copiada!' : 'Copiar mensagem de cobrança'">Copiar mensagem de cobrança</span>
                            </button>
                        </div>
                    @endif

                    @if (! $raffle->isDrawn())
                        <flux:button type="button" wire:click="releaseActiveTicket" wire:confirm="Liberar este número para outra pessoa?" class="w-full !text-bakery-danger font-semibold">
                            Liberar número
                        </flux:button>
                    @endif
                </div>
            </div>
        @endif
    </flux:modal>

    <flux:modal wire:model="showDrawModal" class="w-full max-w-md">
        @php
            $eligibleCount = $includeReservedInDraw ? ($paidCount + $reservedCount) : $paidCount;
        @endphp
        <div class="flex flex-col gap-4">
            <h2 class="text-xl font-bold text-bakery-ink">Confirmar sorteio</h2>

            @if ($isBeforeDrawDate)
                <div role="alert" class="rounded-xl border border-bakery-warning/40 bg-bakery-warning-soft p-3.5 text-sm font-semibold text-bakery-warning">
                    Atenção: a data marcada para o sorteio é {{ $raffle->draw_date->format('d/m/Y') }}. Você está sorteando antes da data combinada.
                </div>
            @endif

            <div class="rounded-xl border border-bakery-border bg-bakery-bg p-4 text-sm text-bakery-ink">
                @if ($availableCount > 0)
                    <p class="font-semibold tabular-nums">
                        {{ $availableCount }} {{ $availableCount === 1 ? 'número livre será ignorado' : 'números livres serão ignorados' }}; sorteio entre {{ $eligibleCount === 1 ? 'o 1 número' : 'os '.$eligibleCount.' números' }} {{ $includeReservedInDraw ? 'pagos e reservados' : 'pagos' }}.
                    </p>
                @else
                    <p class="font-semibold tabular-nums">
                        Sorteio entre {{ $eligibleCount === 1 ? 'o 1 número' : 'os '.$eligibleCount.' números' }} {{ $includeReservedInDraw ? 'pagos e reservados' : 'pagos' }}.
                    </p>
                @endif
                <p class="mt-1 text-bakery-muted">
                    Depois de sortear, o resultado fica gravado e não pode ser desfeito.
                </p>
            </div>

            @if ($reservedCount > 0)
                <div class="rounded-xl border border-bakery-warning/40 bg-bakery-warning-soft p-3.5 text-sm text-bakery-warning">
                    <p class="font-semibold tabular-nums">
                        {{ $reservedCount }} {{ $reservedCount === 1 ? 'número reservado ainda não foi pago' : 'números reservados ainda não foram pagos' }} (por padrão ficam fora).
                    </p>
                    <div class="mt-2.5">
                        <flux:checkbox
                            wire:model.live="includeReservedInDraw"
                            label="Incluir reservados não pagos neste sorteio"
                        />
                    </div>
                </div>
            @endif

            @if ($drawBlockReason !== null)
                <div role="alert" class="rounded-xl border border-bakery-danger/40 bg-bakery-danger-soft p-3.5 text-sm font-semibold text-bakery-danger">
                    {{ $drawBlockReason }}
                </div>
            @endif

            <div class="flex gap-3">
                <flux:button type="button" wire:click="$set('showDrawModal', false)" class="flex-1">Cancelar</flux:button>
                <flux:button type="button" wire:click="confirmDraw" :disabled="$drawBlockReason !== null" variant="primary" class="flex-1 !bg-bakery-accent !text-white font-semibold disabled:opacity-50">
                    Realizar sorteio
                </flux:button>
            </div>
        </div>
    </flux:modal>

    <flux:modal wire:model="showEditPrizeModal" class="w-full max-w-md">
        <form wire:submit="savePrizeEdit" class="flex flex-col gap-4">
            <h2 class="text-xl font-bold text-bakery-ink">Editar prêmio</h2>
            <p class="text-xs text-bakery-muted">Ajuste o peso/quantidade real ou o custo sem precisar refazer a rifa.</p>

            <flux:input wire:model="editPrizeDescription" label="Descrição do prêmio" required />

            <div class="grid grid-cols-2 gap-3">
                <flux:input wire:model.live.debounce.250ms="editPrizeQuantity" label="Qtd. / peso real" inputmode="decimal" />
                <x-money-input wire:model="editPrizeCost" label="Custo do prêmio (R$)" />
            </div>

            <div class="flex gap-3">
                <flux:button type="button" wire:click="$set('showEditPrizeModal', false)" class="flex-1">Cancelar</flux:button>
                <flux:button type="submit" variant="primary" class="flex-1 !bg-bakery-accent !text-white font-semibold">
                    Salvar prêmio
                </flux:button>
            </div>
        </form>
    </flux:modal>

    <flux:modal wire:model="showShareModal" class="w-full max-w-lg">
        <div class="flex flex-col gap-4" x-data="{ copied: false }">
            <div>
                <h2 class="text-xl font-bold text-bakery-ink">
                    {{ $raffle->isDrawn() ? 'Texto do resultado para WhatsApp' : 'Texto da rifa para WhatsApp' }}
                </h2>
                <p class="mt-0.5 text-xs text-bakery-muted">Confira ou edite a mensagem abaixo antes de copiar ou abrir no WhatsApp.</p>
            </div>

            <flux:textarea
                wire:model.live.debounce.250ms="shareDraft"
                rows="10"
                aria-label="Texto formatado para WhatsApp"
                class="font-mono text-sm"
            />

            <div class="flex flex-col gap-2 sm:flex-row">
                <button
                    type="button"
                    x-on:click="navigator.clipboard?.writeText(@js($shareDraft)); copied = true; setTimeout(() => copied = false, 2200)"
                    class="flex min-h-[48px] flex-1 items-center justify-center gap-2 rounded-xl bg-bakery-ink px-4 text-sm font-semibold text-white"
                >
                    <flux:icon.clipboard-document-check variant="solid" class="size-5" />
                    <span x-text="copied ? 'Texto copiado!' : 'Copiar texto'">Copiar texto</span>
                </button>
                <a
                    href="https://wa.me/?text={{ rawurlencode($shareDraft) }}"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="flex min-h-[48px] flex-1 items-center justify-center gap-2 rounded-xl bg-bakery-success px-4 text-sm font-semibold text-white"
                >
                    <flux:icon.chat-bubble-left-ellipsis variant="solid" class="size-5" />
                    Abrir no WhatsApp
                </a>
            </div>
        </div>
    </flux:modal>
</div>
