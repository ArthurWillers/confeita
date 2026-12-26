<?php

use App\Enums\RaffleTicketStatus;
use App\Models\Raffle;
use App\Services\RaffleService;
use App\Support\Money;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts::app')] #[Title('Rifas e Pix premiado')] class extends Component
{
    public bool $showCreateModal = false;

    public string $title = '';

    public string $ticket_price = '10,00';

    public int $total_numbers = 100;

    public string $draw_date = '';

    public function mount(): void
    {
        $this->draw_date = today()->addWeek()->format('Y-m-d');
    }

    public function createRaffle(RaffleService $service): void
    {
        $this->validate([
            'title' => ['required', 'string', 'max:120'],
            'ticket_price' => ['required', 'string'],
            'total_numbers' => ['required', 'integer', 'min:2', 'max:500'],
            'draw_date' => ['required', 'date'],
        ], [
            'title.required' => 'Escreva o prêmio da rifa.',
            'draw_date.required' => 'Escolha a data do sorteio.',
        ]);

        $priceCents = Money::parseToCents($this->ticket_price);

        $raffle = $service->createRaffle(
            title: $this->title,
            ticketPriceCents: $priceCents,
            totalNumbers: $this->total_numbers,
            drawDate: $this->draw_date,
        );

        $this->reset(['showCreateModal', 'title']);
        session()->flash('status', 'Rifa criada com sucesso!');

        $this->redirectRoute('raffles.show', ['raffle' => $raffle->id], navigate: true);
    }

    public function with(): array
    {
        $raffles = Raffle::query()
            ->withCount([
                'tickets as paid_count' => fn ($q) => $q->where('status', RaffleTicketStatus::Paid->value),
                'tickets as reserved_count' => fn ($q) => $q->where('status', RaffleTicketStatus::Reserved->value),
            ])
            ->latest()
            ->get();

        return [
            'raffles' => $raffles,
            'money' => Money::class,
        ];
    }
};
?>

<div class="flex flex-col gap-4">
    <div class="flex items-center justify-between gap-3">
        <div>
            <h1 class="text-xl font-bold text-bakery-ink">Rifas e Pix premiado</h1>
            <p class="text-sm text-bakery-muted">Controle os números e sorteie só entre pagos.</p>
        </div>

        <flux:button
            type="button"
            variant="primary"
            wire:click="$set('showCreateModal', true)"
            class="shrink-0 !bg-bakery-accent !text-white hover:!bg-bakery-accent-dark font-semibold"
        >
            <flux:icon.plus variant="solid" class="size-5" />
            Nova
        </flux:button>
    </div>

    @if ($raffles->isEmpty())
        <div class="rounded-2xl border border-bakery-border bg-bakery-surface p-8 text-center">
            <div class="mx-auto mb-3 flex size-12 items-center justify-center rounded-xl bg-bakery-warning-soft text-bakery-warning">
                <flux:icon.ticket variant="solid" class="size-6" />
            </div>
            <p class="text-base font-bold text-bakery-ink">Nenhuma rifa criada ainda</p>
            <p class="mt-1 text-sm text-bakery-muted">Toque em Nova para começar uma rifa ou Pix premiado.</p>
        </div>
    @else
        <div class="flex flex-col gap-3">
            @foreach ($raffles as $raffle)
                @php($sold = $raffle->paid_count + $raffle->reserved_count)
                <a
                    wire:key="raffle-{{ $raffle->id }}"
                    href="{{ route('raffles.show', $raffle) }}"
                    wire:navigate
                    class="flex flex-col gap-3 rounded-2xl border border-bakery-border bg-bakery-surface p-4 transition hover:bg-bakery-surface-muted"
                >
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <p class="text-lg font-bold text-bakery-ink">{{ $raffle->title }}</p>
                            <p class="text-sm text-bakery-muted tabular-nums">
                                {{ $money::format($raffle->ticket_price_cents) }} por número · Sorteio {{ $raffle->draw_date->format('d/m/Y') }}
                            </p>
                        </div>
                        <span class="shrink-0 rounded-full px-3 py-1 text-xs font-bold {{ $raffle->isDrawn() ? 'bg-bakery-success-soft text-bakery-success' : 'bg-bakery-accent-soft text-bakery-accent' }}">
                            {{ $raffle->status->label() }}
                        </span>
                    </div>

                    @if ($raffle->isDrawn())
                        <p class="rounded-xl bg-bakery-success-soft px-3 py-2 text-sm font-bold text-bakery-success">
                            Ganhador: nº {{ str_pad((string) $raffle->winner_number, 2, '0', STR_PAD_LEFT) }} — {{ $raffle->winner_name }}
                        </p>
                    @else
                        <div class="flex flex-col gap-1.5">
                            <div class="h-2.5 overflow-hidden rounded-full bg-bakery-surface-muted">
                                <div class="h-full rounded-full bg-bakery-accent" style="width: {{ min(100, (int) round(($sold / max(1, $raffle->total_numbers)) * 100)) }}%"></div>
                            </div>
                            <p class="text-xs font-semibold text-bakery-muted tabular-nums">
                                {{ $sold }}/{{ $raffle->total_numbers }} vendidos · {{ $raffle->paid_count }} pagos
                            </p>
                        </div>
                    @endif
                </a>
            @endforeach
        </div>
    @endif

    <flux:modal wire:model="showCreateModal" class="w-full max-w-md">
        <form wire:submit="createRaffle" class="flex flex-col gap-4">
            <h2 class="text-xl font-bold text-bakery-ink">Nova rifa / Pix premiado</h2>
            <flux:input wire:model="title" label="Prêmio" placeholder="Ex: Bolo de 2kg ou Pix de R$ 200" required />
            <div class="grid grid-cols-2 gap-3">
                <x-money-input wire:model="ticket_price" label="Valor do número" required />
                <flux:input wire:model="total_numbers" label="Qtd. números" type="number" min="2" max="500" inputmode="numeric" required />
            </div>
            <flux:input wire:model="draw_date" label="Data do sorteio" type="date" required />

            <div class="flex gap-3 pt-1">
                <flux:button type="button" wire:click="$set('showCreateModal', false)" class="flex-1">Cancelar</flux:button>
                <flux:button type="submit" variant="primary" class="flex-1 !bg-bakery-accent !text-white font-semibold">Criar rifa</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
