<?php

use App\Enums\DeliveryType;
use App\Enums\OrderStatus;
use App\Models\BakerySetting;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Services\OrderCapacityChecker;
use App\Support\Money;
use Carbon\Carbon;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts::app')] #[Title('Nova encomenda')] class extends Component
{
    public ?Order $order = null;

    public string $customer_id = '';

    public string $delivery_date = '';

    public string $delivery_time = '15:00';

    public string $delivery_type = 'pickup';

    public string $delivery_address = '';

    public string $deposit = '';

    public bool $deposit_paid = false;

    public string $status = 'pending';

    public string $notes = '';

    public bool $showNewCustomer = false;

    public string $new_customer_name = '';

    public string $new_customer_phone = '';

    /** @var array<int, array{product_id: string, product_name: string, unit: string, quantity: string, unit_price: string, notes: string}> */
    public array $items = [];

    public function mount(?Order $order = null): void
    {
        $workingDays = BakerySetting::current()->working_days ?? [1, 2, 3, 4, 5, 6];
        $defaultDate = today()->addDay();
        if ($workingDays !== []) {
            for ($i = 0; $i < 7; $i++) {
                if (in_array($defaultDate->dayOfWeek, $workingDays, true)) {
                    break;
                }
                $defaultDate = $defaultDate->addDay();
            }
        }
        $this->delivery_date = $defaultDate->format('Y-m-d');

        if ($order !== null && $order->exists) {
            $order->load('items');
            $this->order = $order;
            $this->customer_id = (string) $order->customer_id;
            $this->delivery_date = $order->delivery_at->format('Y-m-d');
            $this->delivery_time = $order->delivery_at->format('H:i');
            $this->delivery_type = $order->delivery_type->value;
            $this->delivery_address = $order->delivery_address ?? '';
            $this->deposit = Money::toInput($order->deposit_cents);
            $this->deposit_paid = $order->isDepositPaid();
            $this->status = $order->status->value;
            $this->notes = $order->notes ?? '';
            $this->items = $order->items
                ->map(fn ($item): array => [
                    'product_id' => (string) ($item->product_id ?? ''),
                    'product_name' => $item->product_name,
                    'unit' => $item->unit,
                    'quantity' => str_replace('.', ',', rtrim(rtrim((string) $item->quantity, '0'), '.')),
                    'unit_price' => Money::toInput($item->unit_price_cents),
                    'notes' => $item->notes ?? '',
                ])
                ->all();
        } else {
            $repeatId = request()->integer('repeat');
            $repeatedOrder = $repeatId > 0 ? Order::query()->with('items')->find($repeatId) : null;

            if ($repeatedOrder !== null) {
                $this->customer_id = (string) $repeatedOrder->customer_id;
                $this->delivery_time = $repeatedOrder->delivery_at->format('H:i');
                $this->delivery_type = $repeatedOrder->delivery_type->value;
                $this->delivery_address = $repeatedOrder->delivery_address ?? '';
                $this->deposit = $repeatedOrder->deposit_cents > 0 ? Money::toInput($repeatedOrder->deposit_cents) : '';
                $this->notes = $repeatedOrder->notes ?? '';
                $this->items = $repeatedOrder->items
                    ->map(fn ($item): array => [
                        'product_id' => (string) ($item->product_id ?? ''),
                        'product_name' => $item->product_name,
                        'unit' => $item->unit,
                        'quantity' => str_replace('.', ',', rtrim(rtrim((string) $item->quantity, '0'), '.')),
                        'unit_price' => Money::toInput($item->unit_price_cents),
                        'notes' => $item->notes ?? '',
                    ])
                    ->all();

                if ($this->items === []) {
                    $this->addItem();
                }
            } else {
                $presetCustomerId = request()->integer('customer');
                if ($presetCustomerId > 0 && Customer::query()->whereKey($presetCustomerId)->exists()) {
                    $this->customer_id = (string) $presetCustomerId;
                }

                $this->addItem();
            }
        }
    }

    public function addItem(): void
    {
        $this->items[] = [
            'product_id' => '',
            'product_name' => '',
            'unit' => 'un',
            'quantity' => '1',
            'unit_price' => '',
            'notes' => '',
        ];
    }

    public function removeItem(int $index): void
    {
        unset($this->items[$index]);
        $this->items = array_values($this->items);
    }

    public function updatedItems(mixed $value, ?string $key = null): void
    {
        if ($key === null || ! str_ends_with($key, '.product_id')) {
            return;
        }

        $index = (int) explode('.', $key)[0];
        $product = Product::query()->find((int) $value);

        if ($product !== null) {
            $this->items[$index]['product_name'] = $product->name;
            $this->items[$index]['unit'] = $product->unit->value;
            $this->items[$index]['unit_price'] = Money::toInput($product->price_cents);
        }
    }

    public function setHalfDeposit(): void
    {
        $half = (int) round($this->totalCents() / 2);
        $this->deposit = Money::toInput($half);
    }

    public function createQuickCustomer(): void
    {
        $this->validate([
            'new_customer_name' => ['required', 'string', 'max:120'],
            'new_customer_phone' => ['nullable', 'string', 'max:30'],
        ], [
            'new_customer_name.required' => 'Escreva o nome do cliente.',
        ]);

        $customer = Customer::query()->create([
            'name' => trim($this->new_customer_name),
            'phone' => trim($this->new_customer_phone),
        ]);

        $this->customer_id = (string) $customer->id;
        $this->reset(['new_customer_name', 'new_customer_phone', 'showNewCustomer']);
    }

    public function totalCents(): int
    {
        $total = 0;

        foreach ($this->items as $item) {
            $qty = (float) str_replace(',', '.', $item['quantity'] ?? '0');
            $unitPrice = Money::parseToCents($item['unit_price'] ?? '0');
            $total += (int) round(max(0, $qty) * max(0, $unitPrice));
        }

        return $total;
    }

    public function save(): void
    {
        $this->validate([
            'customer_id' => ['required', 'exists:customers,id'],
            'delivery_date' => ['required', 'date'],
            'delivery_time' => ['required'],
            'delivery_type' => ['required', 'in:pickup,delivery'],
            'delivery_address' => ['nullable', 'string', 'max:255'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_name' => ['required', 'string', 'max:120'],
        ], [
            'customer_id.required' => 'Escolha um cliente.',
            'delivery_date.required' => 'Escolha a data.',
            'items.min' => 'Adicione pelo menos um item.',
            'items.*.product_name.required' => 'Escolha ou escreva o nome do produto.',
        ]);

        $deliveryAt = Carbon::parse($this->delivery_date.' '.$this->delivery_time);
        $totalCents = $this->totalCents();
        $depositCents = min($totalCents, max(0, Money::parseToCents($this->deposit)));

        $resolvedStatus = $this->status;
        if ($this->deposit_paid && $depositCents > 0 && $resolvedStatus === OrderStatus::Pending->value) {
            $resolvedStatus = OrderStatus::Confirmed->value;
        }

        $data = [
            'customer_id' => (int) $this->customer_id,
            'delivery_at' => $deliveryAt,
            'delivery_type' => $this->delivery_type,
            'delivery_address' => $this->delivery_type === DeliveryType::Delivery->value
                ? (trim($this->delivery_address) ?: null)
                : null,
            'status' => $resolvedStatus,
            'total_cents' => $totalCents,
            'deposit_cents' => $depositCents,
            'deposit_paid_at' => $this->deposit_paid && $depositCents > 0
                ? ($this->order?->deposit_paid_at ?? now())
                : null,
            'notes' => trim($this->notes) !== '' ? trim($this->notes) : null,
        ];

        if ($this->order !== null && $this->order->exists) {
            $this->order->update($data);
            $order = $this->order;
            $order->items()->delete();
        } else {
            $order = Order::query()->create($data);
        }

        foreach ($this->items as $item) {
            $qty = max(0.01, (float) str_replace(',', '.', $item['quantity'] ?? '1'));
            $unitPrice = max(0, Money::parseToCents($item['unit_price'] ?? '0'));

            $order->items()->create([
                'product_id' => ($item['product_id'] ?? '') !== '' ? (int) $item['product_id'] : null,
                'product_name' => trim($item['product_name']),
                'unit' => ($item['unit'] ?? '') !== '' ? $item['unit'] : 'un',
                'quantity' => $qty,
                'unit_price_cents' => $unitPrice,
                'subtotal_cents' => (int) round($qty * $unitPrice),
                'notes' => trim($item['notes'] ?? '') !== '' ? trim($item['notes']) : null,
            ]);
        }

        session()->flash('status', 'Encomenda salva!');
        $this->redirectRoute('orders.show', ['order' => $order->id], navigate: true);
    }

    public function with(OrderCapacityChecker $capacityChecker): array
    {
        $selectedDate = $this->delivery_date !== '' ? Carbon::parse($this->delivery_date) : null;
        $capacity = $selectedDate !== null
            ? $capacityChecker->check($selectedDate, $this->order?->id)
            : null;
        $workingDays = BakerySetting::current()->working_days ?? [1, 2, 3, 4, 5, 6];
        $isNonWorkingDay = $selectedDate !== null && ! in_array($selectedDate->dayOfWeek, $workingDays, true);

        return [
            'customerOptions' => Customer::query()->orderBy('name')->pluck('name', 'id')->all(),
            'productOptions' => Product::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all(),
            'capacity' => $capacity,
            'isNonWorkingDay' => $isNonWorkingDay,
            'totalCents' => $this->totalCents(),
            'money' => Money::class,
            'statusOptions' => OrderStatus::options(),
        ];
    }
};
?>

<form wire:submit="save" class="flex flex-col gap-5">
    <a href="{{ route('orders.index') }}" wire:navigate class="inline-flex min-h-[44px] w-fit items-center gap-1.5 text-sm font-semibold text-bakery-muted hover:text-bakery-ink">
        <flux:icon.chevron-left variant="solid" class="size-4" />
        Todas as encomendas
    </a>

    <section class="flex flex-col gap-4 rounded-2xl border border-bakery-border bg-bakery-surface p-5">
        <h1 class="text-xl font-bold text-bakery-ink">{{ $order?->exists ? 'Editar encomenda' : 'Nova encomenda' }}</h1>

        <div class="flex flex-col gap-2">
            <x-select
                wire:model="customer_id"
                label="Cliente"
                :options="$customerOptions"
                :value="$customer_id"
                searchable
                placeholder="Escolha o cliente"
                required
                wire:key="cust-select-{{ count($customerOptions) }}-{{ $customer_id }}"
            />
            <button
                type="button"
                wire:click="$set('showNewCustomer', true)"
                class="w-fit text-sm font-semibold text-bakery-accent hover:underline"
            >
                + Cadastrar cliente rápido
            </button>
        </div>

        <div class="grid grid-cols-2 gap-3">
            <x-date-br wire:model.live="delivery_date" label="Data (dd/mm/aaaa)" :value="$delivery_date" required />
            <x-time-br wire:model.live="delivery_time" label="Hora (24h)" :value="$delivery_time" required />
        </div>
        @if ($delivery_date !== '')
            <p class="text-xs font-medium text-bakery-muted tabular-nums">
                Entrega marcada para <strong class="text-bakery-ink">{{ \Carbon\Carbon::parse($delivery_date)->locale('pt_BR')->translatedFormat('l, d/m/Y') }}</strong> às <strong class="text-bakery-ink">{{ $delivery_time ?: '15:00' }}</strong>
            </p>
        @endif

        @if ($capacity && $capacity['is_full'])
            <div role="alert" class="flex items-start gap-2.5 rounded-xl bg-bakery-warning-soft px-4 py-3 text-sm font-medium text-bakery-warning">
                <flux:icon.exclamation-triangle variant="solid" class="mt-0.5 size-5 shrink-0" />
                <span>Este dia já está no limite ({{ $capacity['count'] }}/{{ $capacity['limit'] }} encomendas). Confira se dá para encaixar antes de confirmar.</span>
            </div>
        @endif

        @if ($isNonWorkingDay)
            <div role="status" class="flex items-start gap-2.5 rounded-xl bg-bakery-surface-muted px-4 py-3 text-sm font-medium text-bakery-muted">
                <flux:icon.information-circle variant="solid" class="mt-0.5 size-5 shrink-0 text-bakery-accent" />
                <span>Você marcou que normalmente não aceita encomendas neste dia da semana. Pode salvar mesmo assim se quiser.</span>
            </div>
        @endif

        <div class="grid grid-cols-2 gap-2">
            @foreach ([DeliveryType::Pickup->value => 'Retirada', DeliveryType::Delivery->value => 'Entrega'] as $val => $label)
                <button
                    type="button"
                    wire:click="$set('delivery_type', '{{ $val }}')"
                    class="min-h-[48px] rounded-xl border text-base font-semibold transition {{ $delivery_type === $val ? 'border-bakery-accent bg-bakery-accent-soft text-bakery-accent' : 'border-bakery-border bg-bakery-bg text-bakery-ink' }}"
                >
                    {{ $label }}
                </button>
            @endforeach
        </div>

        @if ($delivery_type === 'delivery')
            <flux:input wire:model="delivery_address" label="Endereço de entrega" placeholder="Rua, número, bairro" />
        @endif

        <x-select wire:model="status" label="Situação" :options="$statusOptions" :value="$status" />
    </section>

    <section class="flex flex-col gap-4 rounded-2xl border border-bakery-border bg-bakery-surface p-5">
        <div class="flex items-center justify-between">
            <h2 class="text-lg font-bold text-bakery-ink">Itens do pedido</h2>
            <flux:button type="button" wire:click="addItem" size="sm" icon="plus" icon:variant="solid" class="font-semibold">
                Item
            </flux:button>
        </div>

        <div class="divide-y divide-bakery-border">
            @foreach ($items as $index => $item)
                <div wire:key="order-item-{{ $index }}" class="flex flex-col gap-3 py-4 first:pt-1 last:pb-1">
                    <x-select
                        wire:model.live="items.{{ $index }}.product_id"
                        label="Produto do cadastro (opcional)"
                        :options="$productOptions"
                        :value="$item['product_id']"
                        searchable
                        placeholder="Escolha ou preencha abaixo"
                    />

                    <flux:input wire:model="items.{{ $index }}.product_name" label="Nome do item" placeholder="Ex: Bolo de chocolate" required />

                    <div class="grid grid-cols-2 gap-3">
                        <flux:input wire:model.live.debounce.250ms="items.{{ $index }}.quantity" label="Quantidade" inputmode="decimal" placeholder="1" />
                        <x-money-input wire:model.live.debounce.250ms="items.{{ $index }}.unit_price" label="Preço unitário" />
                    </div>

                    <flux:input wire:model="items.{{ $index }}.notes" label="Observação do item" placeholder="Ex: escrever Parabéns, sem glúten" />

                    @if (count($items) > 1)
                        <div class="flex justify-end">
                            <button type="button" wire:click="removeItem({{ $index }})" class="min-h-[44px] px-2 text-sm font-semibold text-bakery-danger">
                                Remover item
                            </button>
                        </div>
                    @endif
                </div>
            @endforeach
        </div>

        <div class="flex items-center justify-between rounded-xl bg-bakery-accent-soft px-4 py-3.5 text-bakery-ink">
            <span class="text-base font-semibold">Total da encomenda</span>
            <span class="text-xl font-bold tabular-nums whitespace-nowrap text-bakery-accent">{{ $money::format($totalCents) }}</span>
        </div>
    </section>

    <section class="flex flex-col gap-4 rounded-2xl border border-bakery-border bg-bakery-surface p-5">
        <div class="flex items-center justify-between gap-3">
            <h2 class="text-lg font-bold text-bakery-ink">Sinal (opcional)</h2>
            <button type="button" wire:click="setHalfDeposit" class="text-sm font-semibold text-bakery-accent hover:underline">
                Usar 50%
            </button>
        </div>

        <x-money-input wire:model="deposit" label="Valor do sinal" />
        <flux:switch wire:model="deposit_paid" label="Sinal já foi pago" />
        <flux:textarea wire:model="notes" label="Anotações gerais (opcional)" rows="2" placeholder="Algum combinado com a cliente..." />
    </section>

    <flux:button type="submit" variant="primary" class="w-full !bg-bakery-accent !text-white hover:!bg-bakery-accent-dark text-base font-semibold">
        Salvar encomenda
    </flux:button>

    <flux:modal wire:model="showNewCustomer" class="w-full max-w-md">
        <div class="flex flex-col gap-4">
            <h2 class="text-xl font-bold text-bakery-ink">Novo cliente</h2>
            <flux:input wire:model="new_customer_name" label="Nome" placeholder="Ex: Ana Paula" />
            <flux:input wire:model="new_customer_phone" label="WhatsApp (opcional)" type="tel" inputmode="tel" placeholder="(11) 99999-8888" />
            <div class="flex gap-3">
                <flux:button type="button" wire:click="$set('showNewCustomer', false)" class="flex-1">Cancelar</flux:button>
                <flux:button type="button" wire:click="createQuickCustomer" variant="primary" class="flex-1 !bg-bakery-accent !text-white font-semibold">Salvar</flux:button>
            </div>
        </div>
    </flux:modal>
</form>
