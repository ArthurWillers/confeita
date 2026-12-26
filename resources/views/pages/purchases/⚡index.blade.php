<?php

use App\Models\Ingredient;
use App\Models\IngredientPurchase;
use App\Models\Supplier;
use App\Services\PurchasePriceAnalyzer;
use App\Services\StockService;
use App\Support\Money;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts::app')] #[Title('Compras de insumos')] class extends Component
{
    public string $ingredient_id = '';

    public string $supplier_id = '';

    public string $new_supplier_name = '';

    public string $quantity = '';

    public string $total_paid = '';

    public string $purchased_at = '';

    public string $notes = '';

    public string $filterIngredient = '';

    public string $filterSupplier = '';

    public function mount(): void
    {
        $this->purchased_at = today()->format('Y-m-d');
    }

    public function updatedIngredientId(string $value): void
    {
        if ($value === '') {
            return;
        }

        $ingredient = Ingredient::query()->find((int) $value);
        if ($ingredient !== null && trim($this->quantity) === '') {
            $this->quantity = fmod($ingredient->package_quantity, 1.0) === 0.0
                ? (string) (int) $ingredient->package_quantity
                : str_replace('.', ',', (string) $ingredient->package_quantity);
        }
    }

    public function savePurchase(): void
    {
        $this->validate([
            'ingredient_id' => ['required', 'exists:ingredients,id'],
            'quantity' => ['required', 'string'],
            'total_paid' => ['required', 'string'],
            'purchased_at' => ['required', 'date'],
            'new_supplier_name' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:255'],
        ], [
            'ingredient_id.required' => 'Escolha o insumo comprado.',
            'quantity.required' => 'Informe a quantidade comprada.',
            'total_paid.required' => 'Informe o valor pago.',
        ]);

        $qty = (float) str_replace(',', '.', trim($this->quantity));
        if ($qty <= 0) {
            $this->addError('quantity', 'A quantidade precisa ser maior que zero.');

            return;
        }

        $paidCents = max(0, Money::parseToCents($this->total_paid));
        if ($paidCents <= 0) {
            $this->addError('total_paid', 'Informe o valor pago na compra.');

            return;
        }

        $supplierId = $this->supplier_id !== '' ? (int) $this->supplier_id : null;
        if (trim($this->new_supplier_name) !== '') {
            $supplier = Supplier::query()->firstOrCreate(['name' => trim($this->new_supplier_name)]);
            $supplierId = $supplier->id;
        }

        $ingredient = Ingredient::query()->findOrFail((int) $this->ingredient_id);

        IngredientPurchase::query()->create([
            'ingredient_id' => $ingredient->id,
            'supplier_id' => $supplierId,
            'quantity' => $qty,
            'total_paid_cents' => $paidCents,
            'purchased_at' => $this->purchased_at,
            'notes' => trim($this->notes) !== '' ? trim($this->notes) : null,
        ]);

        // Entrada automática no estoque do insumo
        $ingredient->increment('stock_quantity', $qty);

        $this->reset(['ingredient_id', 'supplier_id', 'new_supplier_name', 'quantity', 'total_paid', 'notes']);
        $this->purchased_at = today()->format('Y-m-d');
        session()->flash('status', 'Compra registrada e adicionada ao estoque!');
    }

    public function deletePurchase(int $purchaseId): void
    {
        $purchase = IngredientPurchase::query()->with('ingredient')->find($purchaseId);
        if ($purchase === null) {
            return;
        }

        if ($purchase->ingredient !== null) {
            $newStock = max(0.0, (float) $purchase->ingredient->stock_quantity - (float) $purchase->quantity);
            $purchase->ingredient->update(['stock_quantity' => $newStock]);
        }

        $purchase->delete();
        session()->flash('status', 'Compra removida.');
    }

    public function with(PurchasePriceAnalyzer $analyzer, StockService $stock): array
    {
        $ingredients = Ingredient::query()->orderBy('name')->get();
        $suppliers = Supplier::query()->orderBy('name')->get();

        $ingredientOptions = [];
        foreach ($ingredients as $ing) {
            $ingredientOptions[(string) $ing->id] = $ing->name.' ('.$ing->kindLabel().' · '.$ing->unit.')';
        }

        $supplierOptions = ['' => 'Sem fornecedor / digitar novo abaixo'];
        foreach ($suppliers as $sup) {
            $supplierOptions[(string) $sup->id] = $sup->name;
        }

        $purchases = IngredientPurchase::query()
            ->with(['ingredient', 'supplier'])
            ->when($this->filterIngredient !== '', fn ($q) => $q->where('ingredient_id', (int) $this->filterIngredient))
            ->when($this->filterSupplier !== '', fn ($q) => $q->where('supplier_id', (int) $this->filterSupplier))
            ->latest('purchased_at')
            ->latest('id')
            ->limit(50)
            ->get();

        $selectedIngredient = $this->ingredient_id !== '' ? $ingredients->firstWhere('id', (int) $this->ingredient_id) : null;

        return [
            'ingredientOptions' => $ingredientOptions,
            'supplierOptions' => $supplierOptions,
            'filterIngredientOptions' => ['' => 'Todos os insumos', ...$ingredientOptions],
            'filterSupplierOptions' => ['' => 'Todos os fornecedores', ...$suppliers->pluck('name', 'id')->all()],
            'selectedIngredient' => $selectedIngredient,
            'purchases' => $purchases,
            'totalFilteredCents' => (int) $purchases->sum('total_paid_cents'),
            'priceInsights' => $analyzer->analyzeAll(
                $this->filterIngredient !== '' ? (int) $this->filterIngredient : null,
                $this->filterSupplier !== '' ? (int) $this->filterSupplier : null,
            ),
            'shoppingListCount' => count($stock->shoppingList()),
            'money' => Money::class,
        ];
    }
};
?>

<div class="flex flex-col gap-5">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold tracking-tight text-bakery-ink">Compras de insumos</h1>
            <p class="mt-0.5 text-sm text-bakery-muted">Registre o que comprou, onde pagou e o estoque já entra automaticamente.</p>
        </div>

        <a
            href="{{ route('ingredients.index') }}"
            wire:navigate
            class="inline-flex min-h-[44px] items-center gap-1.5 rounded-xl border border-bakery-border bg-bakery-surface px-3.5 text-sm font-semibold text-bakery-ink hover:bg-bakery-surface-muted"
        >
            <flux:icon.archive-box variant="solid" class="size-4 text-bakery-accent" />
            @if ($shoppingListCount > 0)
                Lista de compras ({{ $shoppingListCount }})
            @else
                Ver insumos e estoque
            @endif
        </a>
    </div>

    <div class="grid grid-cols-1 gap-5 lg:grid-cols-12 lg:items-start">
        <form wire:submit="savePurchase" class="flex flex-col gap-4 rounded-xl border border-bakery-border bg-bakery-surface p-5 lg:col-span-5">
            <h2 class="text-lg font-bold text-bakery-ink">Registrar compra</h2>

            @if ($ingredientOptions === [])
                <p class="rounded-xl bg-bakery-bg p-3.5 text-sm text-bakery-muted">
                    Cadastre pelo menos um insumo antes de lançar compras.
                    <a href="{{ route('ingredients.index') }}" wire:navigate class="font-semibold text-bakery-accent underline">Ir para Insumos</a>
                </p>
            @else
                <x-select
                    wire:model.live="ingredient_id"
                    label="Insumo (ingrediente ou embalagem)"
                    :options="$ingredientOptions"
                    :value="$ingredient_id"
                    searchable
                    placeholder="Escolha o insumo"
                    required
                />

                <div class="grid grid-cols-2 gap-3">
                    <flux:input
                        wire:model="quantity"
                        label="Quantidade ({{ $selectedIngredient?->unit ?? 'g / ml / un' }})"
                        placeholder="Ex: 1000"
                        inputmode="decimal"
                        required
                    />
                    <x-money-input wire:model="total_paid" label="Valor pago" required />
                </div>

                <div class="flex flex-col gap-1">
                    <flux:input wire:model.live="purchased_at" label="Data da compra (dd/mm/aaaa)" type="date" lang="pt-BR" required />
                    @if ($purchased_at !== '')
                        <p class="text-xs text-bakery-muted tabular-nums">
                            Selecionada: <strong class="text-bakery-ink">{{ \Carbon\Carbon::parse($purchased_at)->format('d/m/Y') }}</strong>
                        </p>
                    @endif
                </div>

                <x-select
                    wire:model="supplier_id"
                    label="Onde comprou (mercado/loja)"
                    :options="$supplierOptions"
                    :value="$supplier_id"
                    searchable
                />

                <flux:input
                    wire:model="new_supplier_name"
                    label="Ou cadastrar novo mercado/fornecedor"
                    placeholder="Ex: Atacadão, Mercado São José"
                />

                <flux:input wire:model="notes" label="Observação (opcional)" placeholder="Ex: promoção, marca X" />

                <flux:button type="submit" variant="primary" class="w-full !bg-bakery-accent !text-white hover:!bg-bakery-accent-dark text-base font-semibold">
                    Salvar compra
                </flux:button>
            @endif
        </form>

        <section class="flex flex-col gap-4 rounded-xl border border-bakery-border bg-bakery-surface p-5 lg:col-span-7">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 class="text-lg font-bold text-bakery-ink">Histórico de compras</h2>
                @if ($purchases->isNotEmpty())
                    <span class="text-sm font-bold tabular-nums text-bakery-accent">
                        Total: {{ $money::format($totalFilteredCents) }}
                    </span>
                @endif
            </div>

            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                <x-select
                    wire:model.live="filterIngredient"
                    label="Filtrar por insumo"
                    :options="$filterIngredientOptions"
                    :value="$filterIngredient"
                    searchable
                />
                <x-select
                    wire:model.live="filterSupplier"
                    label="Filtrar por fornecedor"
                    :options="$filterSupplierOptions"
                    :value="$filterSupplier"
                    searchable
                />
            </div>

            @if ($purchases->isEmpty())
                <p class="rounded-xl bg-bakery-bg p-5 text-center text-sm text-bakery-muted">
                    Nenhuma compra registrada neste filtro ainda.
                </p>
            @else
                <div class="divide-y divide-bakery-border">
                    @foreach ($purchases as $purchase)
                        <div wire:key="purchase-{{ $purchase->id }}" class="flex items-start justify-between gap-3 py-3">
                            <div class="min-w-0 flex-1">
                                <p class="text-base font-bold text-bakery-ink">
                                    {{ $purchase->ingredient->name }}
                                </p>
                                <p class="text-xs text-bakery-muted tabular-nums">
                                    {{ $purchase->purchased_at->format('d/m/Y') }} ·
                                    {{ \App\Models\Ingredient::formatQuantityWithUnit($purchase->quantity, $purchase->ingredient->unit) }}
                                    @if ($purchase->supplier)
                                        · {{ $purchase->supplier->name }}
                                    @endif
                                </p>
                                @if (filled($purchase->notes))
                                    <p class="mt-0.5 text-xs text-bakery-muted">{{ $purchase->notes }}</p>
                                @endif
                            </div>
                            <div class="flex items-center gap-2">
                                <div class="text-right">
                                    <p class="whitespace-nowrap text-base font-bold tabular-nums text-bakery-ink">
                                        {{ $money::format($purchase->total_paid_cents) }}
                                    </p>
                                    <p class="whitespace-nowrap text-[11px] tabular-nums text-bakery-muted">
                                        {{ $money::format($purchase->normalizedUnitPriceCents()) }} / {{ $purchase->normalizedUnitLabel() }}
                                    </p>
                                </div>
                                <button
                                    type="button"
                                    wire:click="deletePurchase({{ $purchase->id }})"
                                    aria-label="Apagar compra"
                                    class="flex size-10 items-center justify-center rounded-xl text-bakery-danger hover:bg-bakery-danger-soft"
                                >
                                    <flux:icon.trash variant="solid" class="size-4" />
                                </button>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </section>
    </div>

    @if ($priceInsights !== [])
        <section class="flex flex-col gap-3 rounded-xl border border-bakery-border bg-bakery-surface p-5">
            <div>
                <h2 class="text-lg font-bold text-bakery-ink">Onde é mais barato</h2>
                <p class="text-xs text-bakery-muted">Comparação automática por kg, litro ou unidade com base nas suas compras.</p>
            </div>

            <div class="grid grid-cols-1 gap-3 md:grid-cols-2">
                @foreach ($priceInsights as $insight)
                    <div wire:key="insight-{{ $insight['ingredient']->id }}" class="flex flex-col gap-2 rounded-xl border border-bakery-border bg-bakery-bg p-4">
                        <p class="text-sm font-bold text-bakery-success">{{ $insight['headline'] }}</p>

                        <p class="text-xs text-bakery-muted tabular-nums">
                            Última compra: <strong class="text-bakery-ink">{{ $money::format($insight['last_price_cents']) }} / {{ $insight['unit_label'] }}</strong>
                            ({{ $insight['last_supplier'] }}, {{ $insight['last_date'] }})
                            @if ($insight['variation_percent'] !== null && $insight['variation_percent'] !== 0)
                                · <span class="font-bold {{ $insight['variation_percent'] > 0 ? 'text-bakery-danger' : 'text-bakery-success' }}">
                                    {{ $insight['variation_percent'] > 0 ? '+' : '' }}{{ $insight['variation_percent'] }}%
                                </span>
                            @endif
                        </p>

                        @if (count($insight['by_supplier']) > 1)
                            <div class="mt-1 flex flex-col gap-1 border-t border-bakery-border/70 pt-2 text-xs">
                                @foreach ($insight['by_supplier'] as $supRow)
                                    <div class="flex items-center justify-between gap-2 tabular-nums">
                                        <span class="truncate text-bakery-muted">{{ $supRow['supplier'] }} ({{ $supRow['date'] }})</span>
                                        <span class="shrink-0 font-bold text-bakery-ink">{{ $money::format($supRow['price_cents']) }} / {{ $insight['unit_label'] }}</span>
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    </div>
                @endforeach
            </div>
        </section>
    @endif
</div>
