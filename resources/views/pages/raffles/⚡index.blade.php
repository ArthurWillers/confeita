<?php

use App\Enums\RaffleTicketStatus;
use App\Models\Product;
use App\Models\Raffle;
use App\Services\RaffleService;
use App\Services\RecipeCostCalculator;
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

    /** @var array<int, array{product_id: string, description: string, quantity: string, cost: string, sale_value: string}> */
    public array $prizes = [];

    public bool $allow_repeat_winners = false;

    public function mount(): void
    {
        $this->draw_date = today()->addWeek()->format('Y-m-d');
        $this->prizes = [$this->emptyPrizeRow()];
    }

    /**
     * @return array{product_id: string, description: string, quantity: string, cost: string, sale_value: string}
     */
    private function emptyPrizeRow(): array
    {
        return [
            'product_id' => '',
            'description' => '',
            'quantity' => '1',
            'cost' => '',
            'sale_value' => '',
        ];
    }

    public function addPrize(): void
    {
        $this->prizes[] = $this->emptyPrizeRow();
    }

    public function removePrize(int $index): void
    {
        if (count($this->prizes) <= 1) {
            return;
        }

        unset($this->prizes[$index]);
        $this->prizes = array_values($this->prizes);
    }

    public function updatedPrizes(mixed $value, ?string $key = null): void
    {
        if ($key === null) {
            return;
        }

        $parts = explode('.', $key);
        $index = (int) $parts[0];
        $field = $parts[1] ?? '';

        if (! isset($this->prizes[$index])) {
            return;
        }

        $productId = (int) ($this->prizes[$index]['product_id'] ?? 0);
        if ($productId > 0 && in_array($field, ['product_id', 'quantity'], true)) {
            $product = Product::query()->with('ingredients.ingredient')->find($productId);
            if ($product !== null) {
                $qty = max(0.01, (float) str_replace(',', '.', trim($this->prizes[$index]['quantity'] ?: '1')));
                $unitCost = app(RecipeCostCalculator::class)->calculate($product)['unit_cost_cents'];
                if ($field === 'product_id') {
                    $this->prizes[$index]['description'] = $product->name;
                    $this->prizes[$index]['quantity'] = '1';
                    $qty = 1.0;
                }
                $this->prizes[$index]['cost'] = Money::toInput((int) round($unitCost * $qty));
                $this->prizes[$index]['sale_value'] = Money::toInput((int) round($product->price_cents * $qty));
            }
        }
    }

    public function createRaffle(RaffleService $service): void
    {
        $this->validate([
            'title' => ['required', 'string', 'max:120'],
            'ticket_price' => ['required', 'string'],
            'total_numbers' => ['required', 'integer', 'min:2', 'max:500'],
            'draw_date' => ['required', 'date'],
        ], [
            'title.required' => 'Escreva o nome ou prêmio principal da rifa.',
            'draw_date.required' => 'Escolha a data do sorteio.',
        ]);

        $priceCents = Money::parseToCents($this->ticket_price);

        $structuredPrizes = [];
        foreach ($this->prizes as $row) {
            $productId = (int) ($row['product_id'] ?? 0);
            $desc = trim((string) ($row['description'] ?? ''));
            if ($desc === '' && $productId === 0) {
                continue;
            }
            $structuredPrizes[] = [
                'product_id' => $productId > 0 ? $productId : null,
                'prize_type' => $productId > 0 ? 'product' : 'cash',
                'description' => $desc,
                'quantity' => max(0.01, (float) str_replace(',', '.', trim((string) ($row['quantity'] ?? '1')) ?: '1')),
                'cost_cents' => max(0, Money::parseToCents($row['cost'] ?? '0')),
                'sale_value_cents' => max(0, Money::parseToCents($row['sale_value'] ?? '0')),
            ];
        }

        $raffle = $service->createRaffle(
            title: $this->title,
            ticketPriceCents: $priceCents,
            totalNumbers: $this->total_numbers,
            drawDate: $this->draw_date,
            prizes: $structuredPrizes,
            allowRepeatWinners: $this->allow_repeat_winners,
        );

        $this->reset(['showCreateModal', 'title', 'allow_repeat_winners']);
        $this->prizes = [$this->emptyPrizeRow()];
        session()->flash('status', 'Rifa criada com sucesso!');

        $this->redirectRoute('raffles.show', ['raffle' => $raffle->id], navigate: true);
    }

    public function with(): array
    {
        $raffles = Raffle::query()
            ->with('prizes')
            ->withCount([
                'tickets as paid_count' => fn ($q) => $q->where('status', RaffleTicketStatus::Paid->value),
                'tickets as reserved_count' => fn ($q) => $q->where('status', RaffleTicketStatus::Reserved->value),
            ])
            ->latest()
            ->get();

        $productOptions = ['' => 'Prêmio livre / dinheiro (Pix)'];
        foreach (Product::query()->where('is_active', true)->orderBy('name')->get() as $product) {
            $productOptions[(string) $product->id] = $product->name.' ('.Money::format($product->price_cents).' / '.$product->unit->shortLabel().')';
        }

        return [
            'raffles' => $raffles,
            'productOptions' => $productOptions,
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
            icon="plus"
            icon:variant="solid"
            wire:click="$set('showCreateModal', true)"
            class="shrink-0 !bg-bakery-accent !text-white hover:!bg-bakery-accent-dark font-semibold"
        >
            Nova rifa
        </flux:button>
    </div>

    @if ($raffles->isEmpty())
        <div class="rounded-2xl border border-bakery-border bg-bakery-surface p-8 text-center">
            <div class="mx-auto mb-3 flex size-12 items-center justify-center rounded-xl bg-bakery-warning-soft text-bakery-warning">
                <flux:icon.ticket variant="solid" class="size-6" />
            </div>
            <p class="text-base font-bold text-bakery-ink">Nenhuma rifa criada ainda</p>
            <p class="mt-1 text-sm text-bakery-muted">Toque em Nova rifa para começar uma rifa ou Pix premiado.</p>
        </div>
    @else
        <div class="grid grid-cols-1 gap-3 md:grid-cols-2">
            @foreach ($raffles as $raffle)
                @php($freeCount = max(0, $raffle->total_numbers - $raffle->paid_count - $raffle->reserved_count))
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
                        @if ($raffle->isDrawn())
                            <span class="shrink-0 rounded-full bg-bakery-success-soft px-3 py-1 text-xs font-bold text-bakery-success">
                                {{ $raffle->status->label() }}
                            </span>
                        @else
                            <span class="shrink-0 text-xs font-semibold text-bakery-muted">
                                {{ $raffle->status->label() }}
                            </span>
                        @endif
                    </div>

                    @if ($raffle->isDrawn())
                        <p class="rounded-xl bg-bakery-success-soft px-3 py-2 text-sm font-bold text-bakery-success">
                            Ganhador: nº {{ str_pad((string) $raffle->winner_number, 2, '0', STR_PAD_LEFT) }} · {{ $raffle->winner_name }}
                        </p>
                    @else
                        <div class="flex flex-col gap-1.5">
                            <div class="h-2.5 overflow-hidden rounded-full bg-bakery-surface-muted">
                                <div class="h-full rounded-full bg-bakery-success" style="width: {{ min(100, (int) round(($raffle->paid_count / max(1, $raffle->total_numbers)) * 100)) }}%"></div>
                            </div>
                            <p class="text-xs font-semibold text-bakery-muted tabular-nums">
                                {{ $raffle->paid_count }} {{ $raffle->paid_count === 1 ? 'pago' : 'pagos' }} ·
                                {{ $raffle->reserved_count }} {{ $raffle->reserved_count === 1 ? 'reservado' : 'reservados' }} ·
                                {{ $freeCount }} {{ $freeCount === 1 ? 'livre' : 'livres' }}
                            </p>
                        </div>
                    @endif
                </a>
            @endforeach
        </div>
    @endif

    <flux:modal wire:model="showCreateModal" class="w-full max-w-lg">
        <form wire:submit="createRaffle" class="flex flex-col gap-4">
            <h2 class="text-xl font-bold text-bakery-ink">Nova rifa / Pix premiado</h2>
            <flux:input wire:model="title" label="Título da rifa" placeholder="Ex: Rifa de Páscoa" required />

            <div class="flex flex-col gap-3">
                <div class="flex items-center justify-between">
                    <span class="text-sm font-semibold text-bakery-ink">Prêmios (em ordem de sorteio)</span>
                    <flux:button type="button" size="sm" wire:click="addPrize" icon="plus" icon:variant="solid">
                        Prêmio
                    </flux:button>
                </div>
                @foreach ($prizes as $idx => $prize)
                    <div wire:key="prize-{{ $idx }}" class="flex flex-col gap-2.5 rounded-xl border border-bakery-border bg-bakery-bg p-3">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-xs font-bold uppercase tracking-wide text-bakery-muted">{{ ($idx + 1) }}º prêmio</span>
                            @if (count($prizes) > 1)
                                <button
                                    type="button"
                                    wire:click="removePrize({{ $idx }})"
                                    aria-label="Remover {{ ($idx + 1) }}º prêmio"
                                    class="inline-flex min-h-[36px] items-center gap-1 rounded-lg px-2 text-xs font-semibold text-bakery-danger hover:bg-bakery-danger-soft"
                                >
                                    <flux:icon.trash variant="solid" class="size-4" />
                                    Remover
                                </button>
                            @endif
                        </div>

                        @if (count($productOptions) > 1)
                            <x-select
                                wire:model.live="prizes.{{ $idx }}.product_id"
                                label="Produto cadastrado (ou livre / Pix)"
                                :options="$productOptions"
                                searchable
                            />
                        @endif

                        <flux:input
                            wire:model="prizes.{{ $idx }}.description"
                            label="Descrição do prêmio"
                            placeholder="Ex: Torta de morango 2kg ou Pix de R$ 200"
                        />

                        <div class="grid grid-cols-2 gap-2.5">
                            @if ((int) ($prize['product_id'] ?? 0) > 0)
                                <flux:input
                                    wire:model.live.debounce.250ms="prizes.{{ $idx }}.quantity"
                                    label="Qtd. / peso"
                                    placeholder="1"
                                    inputmode="decimal"
                                />
                            @endif
                            <x-money-input
                                wire:model="prizes.{{ $idx }}.cost"
                                label="{{ (int) ($prize['product_id'] ?? 0) > 0 ? 'Custo da receita (R$)' : 'Valor / custo do prêmio (R$)' }}"
                            />
                        </div>
                    </div>
                @endforeach
            </div>

            @if (count($prizes) > 1)
                <flux:checkbox wire:model="allow_repeat_winners" label="Permitir que a mesma pessoa ganhe mais de um prêmio" />
            @endif

            <div class="grid grid-cols-2 gap-3">
                <x-money-input wire:model="ticket_price" label="Valor do número" required />
                <flux:input wire:model="total_numbers" label="Qtd. números" type="number" min="2" max="500" inputmode="numeric" required />
            </div>
            <x-date-br wire:model.live="draw_date" label="Data do sorteio" :value="$draw_date" required />

            <div class="flex gap-3 pt-1">
                <flux:button type="button" wire:click="$set('showCreateModal', false)" class="flex-1">Cancelar</flux:button>
                <flux:button type="submit" variant="primary" class="flex-1 !bg-bakery-accent !text-white font-semibold">Criar rifa</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
