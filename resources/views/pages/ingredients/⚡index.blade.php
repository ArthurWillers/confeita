<?php

use App\Models\Ingredient;
use App\Models\StockMovement;
use App\Services\StockService;
use App\Support\Money;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts::app')] #[Title('Insumos')] class extends Component
{
    public string $search = '';

    public ?int $editingId = null;

    public string $name = '';

    public string $kind = 'ingredient';

    public string $unit = 'g';

    public string $package_quantity = '';

    public string $package_price = '';

    public string $min_stock_quantity = '';

    public bool $showForm = false;

    public bool $showAdjustModal = false;

    public ?int $adjustingId = null;

    public string $adjust_quantity = '';

    public string $adjust_reason = 'correcao';

    public string $adjust_notes = '';

    public bool $showShoppingModal = false;

    public string $shoppingListDraft = '';

    public bool $showOutOfStockModal = false;

    public ?int $outOfStockId = null;

    public ?int $undoMovementId = null;

    public string $undoLabel = '';

    public function startCreate(): void
    {
        $this->resetForm();
        $this->showForm = true;
    }

    public function startEdit(int $ingredientId): void
    {
        $ingredient = Ingredient::query()->findOrFail($ingredientId);
        $this->editingId = $ingredient->id;
        $this->name = $ingredient->name;
        $this->kind = $ingredient->kind;
        $this->unit = $ingredient->unit;
        $this->package_quantity = fmod($ingredient->package_quantity, 1.0) === 0.0
            ? (string) (int) $ingredient->package_quantity
            : str_replace('.', ',', (string) $ingredient->package_quantity);
        $this->package_price = Money::toInput($ingredient->package_price_cents);
        $this->min_stock_quantity = $ingredient->min_stock_quantity !== null && $ingredient->min_stock_quantity > 0
            ? (fmod((float) $ingredient->min_stock_quantity, 1.0) === 0.0
                ? (string) (int) $ingredient->min_stock_quantity
                : str_replace('.', ',', (string) $ingredient->min_stock_quantity))
            : '';
        $this->showForm = true;
    }

    public function cancelForm(): void
    {
        $this->resetForm();
        $this->showForm = false;
    }

    public function save(): void
    {
        $normalizedQty = (float) str_replace(',', '.', trim($this->package_quantity));

        $this->validate([
            'name' => ['required', 'string', 'max:120'],
            'kind' => ['required', 'in:ingredient,packaging'],
            'unit' => ['required', 'in:g,ml,un'],
            'package_quantity' => ['required', 'string'],
            'package_price' => ['required', 'string'],
        ], [
            'name.required' => 'Escreva o nome do insumo.',
            'package_quantity.required' => 'Informe quanto vem na embalagem.',
            'package_price.required' => 'Informe o preço da embalagem.',
        ]);

        if ($normalizedQty <= 0) {
            $this->addError('package_quantity', 'A quantidade da embalagem precisa ser maior que zero.');

            return;
        }

        $priceCents = max(0, Money::parseToCents($this->package_price));
        if ($priceCents <= 0) {
            $this->addError('package_price', 'Informe o preço pago pela embalagem.');

            return;
        }

        $minStockRaw = trim($this->min_stock_quantity);
        $minStock = $minStockRaw !== '' ? max(0.0, (float) str_replace(',', '.', $minStockRaw)) : null;

        $data = [
            'name' => trim($this->name),
            'kind' => $this->kind,
            'unit' => $this->unit,
            'package_quantity' => $normalizedQty,
            'package_price_cents' => $priceCents,
            'min_stock_quantity' => $minStock !== null && $minStock > 0 ? $minStock : null,
        ];

        if ($this->editingId !== null) {
            $ingredient = Ingredient::query()->findOrFail($this->editingId);
            $ingredient->update($data);
            $updatedRecipes = $ingredient->syncRecipeCosts();

            $message = $updatedRecipes > 0
                ? "Insumo atualizado e {$updatedRecipes} ".($updatedRecipes === 1 ? 'receita recalculada.' : 'receitas recalculadas.')
                : 'Insumo atualizado.';
        } else {
            Ingredient::query()->create($data);
            $message = 'Insumo cadastrado.';
        }

        $this->resetForm();
        $this->showForm = false;
        session()->flash('status', $message);
    }

    public function deleteIngredient(int $ingredientId): void
    {
        Ingredient::query()->whereKey($ingredientId)->delete();
        session()->flash('status', 'Insumo removido.');
    }

    public function requestOutOfStock(int $ingredientId): void
    {
        $ingredient = Ingredient::query()->find($ingredientId);
        if ($ingredient === null || $ingredient->stock_quantity <= 0) {
            return;
        }

        $this->outOfStockId = $ingredient->id;
        $this->showOutOfStockModal = true;
    }

    public function confirmOutOfStock(StockService $stock): void
    {
        $ingredient = $this->outOfStockId ? Ingredient::query()->find($this->outOfStockId) : null;
        if ($ingredient === null) {
            $this->reset(['showOutOfStockModal', 'outOfStockId']);

            return;
        }

        $previousLabel = Ingredient::formatQuantityWithUnit((float) $ingredient->stock_quantity, $ingredient->unit);
        $movement = $stock->markOutOfStock($ingredient);

        $this->undoMovementId = $movement->id;
        $this->undoLabel = "{$ingredient->name} ({$previousLabel})";
        $this->reset(['showOutOfStockModal', 'outOfStockId']);
    }

    public function undoOutOfStock(StockService $stock): void
    {
        if ($this->undoMovementId !== null) {
            $stock->undoOutOfStock($this->undoMovementId);
        }

        $this->reset(['undoMovementId', 'undoLabel']);
    }

    public function markOutOfStock(int $ingredientId, StockService $stock): void
    {
        $this->outOfStockId = $ingredientId;
        $this->confirmOutOfStock($stock);
    }

    public function openAdjustModal(int $ingredientId): void
    {
        $ingredient = Ingredient::query()->find($ingredientId);
        if ($ingredient === null) {
            return;
        }

        $this->adjustingId = $ingredient->id;
        $this->adjust_quantity = fmod((float) $ingredient->stock_quantity, 1.0) === 0.0
            ? (string) (int) $ingredient->stock_quantity
            : str_replace('.', ',', (string) $ingredient->stock_quantity);
        $this->adjust_reason = 'correcao';
        $this->adjust_notes = '';
        $this->showAdjustModal = true;
    }

    public function saveAdjustment(StockService $stock): void
    {
        $this->validate([
            'adjust_quantity' => ['required', 'string'],
            'adjust_reason' => ['required', 'in:quebrou,estragou,uso_externo,rendeu_menos,correcao'],
            'adjust_notes' => ['nullable', 'string', 'max:255'],
        ]);

        $ingredient = $this->adjustingId ? Ingredient::query()->find($this->adjustingId) : null;
        if ($ingredient === null) {
            return;
        }

        $qty = max(0.0, (float) str_replace(',', '.', trim($this->adjust_quantity)));
        $stock->adjust($ingredient, $qty, $this->adjust_reason, $this->adjust_notes);

        $this->reset(['showAdjustModal', 'adjustingId', 'adjust_quantity', 'adjust_notes']);
        $this->adjust_reason = 'correcao';
        session()->flash('status', "Estoque de {$ingredient->name} ajustado.");
    }

    public function openShoppingListModal(StockService $stock): void
    {
        $this->shoppingListDraft = $stock->formatShoppingListForWhatsApp();
        $this->showShoppingModal = true;
    }

    private function resetForm(): void
    {
        $this->editingId = null;
        $this->name = '';
        $this->kind = 'ingredient';
        $this->unit = 'g';
        $this->package_quantity = '';
        $this->package_price = '';
        $this->min_stock_quantity = '';
        $this->resetValidation();
    }

    public function with(StockService $stock): array
    {
        $query = Ingredient::query()
            ->withCount('recipeIngredients')
            ->orderBy('name');

        $term = trim($this->search);
        if ($term !== '') {
            $query->where('name', 'like', '%'.$term.'%');
        }

        $adjustingIngredient = $this->adjustingId ? Ingredient::query()->find($this->adjustingId) : null;
        $outOfStockIngredient = $this->outOfStockId ? Ingredient::query()->find($this->outOfStockId) : null;

        return [
            'ingredients' => $query->get(),
            'unitOptions' => Ingredient::unitOptions(),
            'kindOptions' => Ingredient::kindOptions(),
            'adjustmentReasons' => StockMovement::adjustmentReasons(),
            'adjustingIngredient' => $adjustingIngredient,
            'outOfStockIngredient' => $outOfStockIngredient,
            'lowStockAlerts' => $stock->lowStockAlerts(),
            'weeklyShoppingList' => $stock->weeklyShoppingList(),
            'shoppingList' => $stock->shoppingList(),
        ];
    }
};
?>

<div class="flex flex-col gap-5">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-bakery-ink">Insumos</h1>
            <p class="mt-0.5 text-sm text-bakery-muted">
                Cadastre o preço da embalagem. Se o preço subir, todas as receitas recalculam sozinhas.
            </p>
        </div>

        @if (! $showForm)
            <div class="flex items-center gap-2">
                <a
                    href="{{ route('data.index', ['tipo' => 'ingredients']) }}"
                    wire:navigate
                    class="inline-flex min-h-[44px] items-center gap-1.5 rounded-xl border border-bakery-border bg-bakery-surface px-3.5 text-sm font-semibold text-bakery-ink hover:bg-bakery-surface-muted"
                >
                    <flux:icon.arrow-up-tray variant="solid" class="size-4 text-bakery-muted" />
                    CSV
                </a>
                <flux:button
                    type="button"
                    wire:click="startCreate"
                    variant="primary"
                    icon="plus"
                    icon:variant="solid"
                    class="!bg-bakery-accent !text-white hover:!bg-bakery-accent-dark font-semibold"
                >
                    Novo insumo
                </flux:button>
            </div>
        @endif
    </div>

    @if ($undoMovementId !== null)
        <div role="status" class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-bakery-warning/40 bg-bakery-warning-soft px-4 py-3 text-sm text-bakery-warning">
            <span class="font-semibold">
                Estoque de {{ $undoLabel }} foi zerado.
            </span>
            <button
                type="button"
                wire:click="undoOutOfStock"
                class="min-h-[36px] rounded-lg bg-bakery-ink px-3.5 text-xs font-bold text-white"
            >
                Desfazer
            </button>
        </div>
    @endif

    @if ($showForm)
        <form wire:submit="save" class="flex flex-col gap-4 rounded-2xl border border-bakery-border bg-bakery-surface p-5">
            <h2 class="text-lg font-bold text-bakery-ink">
                {{ $editingId ? 'Editar insumo' : 'Cadastrar insumo' }}
            </h2>

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                <div class="sm:col-span-2">
                    <flux:input wire:model="name" label="Nome do insumo" placeholder="Ex: Leite condensado ou Caixa para bolo" required autofocus />
                </div>
                <x-select wire:model="kind" label="Tipo" :options="$kindOptions" required />
            </div>

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <x-money-input wire:model="package_price" label="Preço da embalagem" required />
                <flux:input wire:model="package_quantity" label="Quantidade na embalagem" placeholder="Ex: 395" inputmode="decimal" required />
                <x-select wire:model="unit" label="Unidade" :options="$unitOptions" required />
                <flux:input wire:model="min_stock_quantity" label="Avisar quando baixar de (opcional)" placeholder="Ex: 500" inputmode="decimal" />
            </div>

            <div class="flex flex-wrap items-center gap-3 pt-1">
                <flux:button type="submit" variant="primary" class="flex-1 !bg-bakery-accent !text-white hover:!bg-bakery-accent-dark font-semibold">
                    Salvar insumo
                </flux:button>
                <flux:button type="button" wire:click="cancelForm" class="font-semibold">
                    Cancelar
                </flux:button>
            </div>
        </form>
    @endif

    <section class="flex flex-col gap-3 rounded-xl border border-bakery-border bg-bakery-surface p-4">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div>
                <h2 class="text-sm font-bold text-bakery-ink">Lista de compras</h2>
                <p class="text-xs text-bakery-muted">
                    Junta o que falta para as encomendas dos próximos 7 dias e os insumos acabando.
                </p>
            </div>
            <div class="flex items-center gap-2">
                @if ($shoppingList !== [])
                    <flux:button
                        type="button"
                        size="sm"
                        wire:click="openShoppingListModal"
                        variant="primary"
                        class="!bg-bakery-success !text-white font-semibold"
                    >
                        Copiar / mandar no WhatsApp
                    </flux:button>
                @endif
                <a href="{{ route('purchases.index') }}" wire:navigate class="text-xs font-semibold text-bakery-accent hover:underline">
                    Registrar compra
                </a>
            </div>
        </div>

        @if ($shoppingList === [])
            <p class="text-sm text-bakery-muted">Tudo em dia para as encomendas da semana.</p>
        @else
            <ul class="divide-y divide-bakery-border/70 text-sm">
                @foreach ($shoppingList as $need)
                    <li wire:key="shop-item-{{ $need['ingredient']->id }}" class="flex items-center justify-between gap-2 py-2">
                        <div class="min-w-0">
                            <span class="font-semibold text-bakery-ink">{{ $need['ingredient']->name }}</span>
                            <span class="block text-xs text-bakery-muted">{{ $need['reason'] }}</span>
                        </div>
                        <span class="whitespace-nowrap font-bold tabular-nums text-bakery-accent">
                            Comprar {{ \App\Models\Ingredient::formatQuantityWithUnit($need['quantity_to_buy'], $need['ingredient']->unit) }}
                        </span>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    <flux:input
        wire:model.live.debounce.250ms="search"
        type="search"
        placeholder="Buscar insumo..."
        icon="magnifying-glass"
    />

    @if ($ingredients->isEmpty())
        <div class="rounded-2xl border border-bakery-border bg-bakery-surface p-6 text-center">
            <p class="text-base font-bold text-bakery-ink">Nenhum insumo cadastrado ainda</p>
            <p class="mt-1 text-sm text-bakery-muted">
                Cadastre seus ingredientes principais pelo preço e peso da embalagem para calcular o custo certo de cada receita.
            </p>
        </div>
    @else
        @php($alertsById = $lowStockAlerts->keyBy(fn (array $a): int => $a['ingredient']->id))
        <div class="divide-y divide-bakery-border overflow-hidden rounded-2xl border border-bakery-border bg-bakery-surface">
            @foreach ($ingredients as $item)
                @php($itemAlert = $alertsById->get($item->id))
                <div wire:key="ing-item-{{ $item->id }}" class="flex flex-col gap-2.5 px-3.5 py-3 sm:flex-row sm:items-center sm:justify-between sm:gap-3 sm:px-4 sm:py-3.5">
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <p class="truncate text-base font-semibold text-bakery-ink">{{ $item->name }}</p>
                            @if ($itemAlert && $itemAlert['status'] === 'acabou')
                                <span class="rounded-full bg-bakery-danger-soft px-2.5 py-0.5 text-xs font-bold text-bakery-danger">Acabou</span>
                            @elseif ($itemAlert && $itemAlert['status'] === 'acabando')
                                <span class="rounded-full bg-bakery-warning-soft px-2.5 py-0.5 text-xs font-bold text-bakery-warning">Acabando</span>
                            @endif
                        </div>
                        <p class="mt-0.5 text-sm tabular-nums text-bakery-muted">
                            {{ $item->packageSummary() }} ·
                            <strong class="{{ $item->stock_quantity <= 0 ? 'text-bakery-danger' : 'text-bakery-ink' }}">
                                Estoque: {{ \App\Models\Ingredient::formatQuantityWithUnit((float) $item->stock_quantity, $item->unit) }}
                            </strong>
                            @if ($item->min_stock_quantity !== null && $item->min_stock_quantity > 0)
                                · mínimo {{ \App\Models\Ingredient::formatQuantityWithUnit((float) $item->min_stock_quantity, $item->unit) }}
                            @endif
                            @if ($item->recipe_ingredients_count > 0)
                                · {{ $item->recipe_ingredients_count }} {{ $item->recipe_ingredients_count === 1 ? 'receita' : 'receitas' }}
                            @endif
                        </p>
                    </div>
                    <div class="flex shrink-0 flex-wrap items-center gap-1.5">
                        @if ($item->stock_quantity > 0)
                            <flux:button
                                type="button"
                                size="sm"
                                wire:click="requestOutOfStock({{ $item->id }})"
                                class="!text-bakery-warning font-semibold"
                            >
                                Acabou
                            </flux:button>
                        @endif
                        <flux:button
                            type="button"
                            size="sm"
                            wire:click="openAdjustModal({{ $item->id }})"
                            class="font-semibold"
                        >
                            Ajustar
                        </flux:button>
                        <flux:button
                            type="button"
                            size="sm"
                            wire:click="startEdit({{ $item->id }})"
                            class="font-semibold"
                        >
                            Editar
                        </flux:button>
                        <button
                            type="button"
                            wire:click="deleteIngredient({{ $item->id }})"
                            wire:confirm="Remover este insumo?"
                            aria-label="Remover {{ $item->name }}"
                            class="ms-auto flex size-10 items-center justify-center rounded-xl text-bakery-danger hover:bg-bakery-danger-soft sm:ms-0 sm:size-11"
                        >
                            <flux:icon.trash variant="solid" class="size-5" />
                        </button>
                    </div>
                </div>
            @endforeach
        </div>
    @endif

    <flux:modal wire:model="showAdjustModal" class="w-full max-w-md">
        <form wire:submit="saveAdjustment" class="flex flex-col gap-4">
            <div>
                <h2 class="text-lg font-bold text-bakery-ink">Ajustar estoque</h2>
                @if ($adjustingIngredient)
                    <p class="text-xs text-bakery-muted">{{ $adjustingIngredient->name }} ({{ $adjustingIngredient->unit }})</p>
                @endif
            </div>

            <flux:input
                wire:model="adjust_quantity"
                label="Quantidade real disponível ({{ $adjustingIngredient?->unit ?? '' }})"
                inputmode="decimal"
                required
            />

            <x-select
                wire:model="adjust_reason"
                label="Motivo do ajuste"
                :options="$adjustmentReasons"
                :value="$adjust_reason"
                required
            />

            <flux:input wire:model="adjust_notes" label="Observação (opcional)" placeholder="Ex: pacote furou, usou em teste..." />

            <div class="flex gap-3">
                <flux:button type="button" wire:click="$set('showAdjustModal', false)" class="flex-1">Cancelar</flux:button>
                <flux:button type="submit" variant="primary" class="flex-1 !bg-bakery-accent !text-white font-semibold">Salvar ajuste</flux:button>
            </div>
        </form>
    </flux:modal>

    <flux:modal wire:model="showShoppingModal" class="w-full max-w-lg">
        <div class="flex flex-col gap-4" x-data="{ copied: false }">
            <div>
                <h2 class="text-xl font-bold text-bakery-ink">Lista de compras para WhatsApp</h2>
                <p class="mt-0.5 text-xs text-bakery-muted">Confira ou edite a lista abaixo antes de copiar ou abrir no WhatsApp.</p>
            </div>

            <flux:textarea
                wire:model.live.debounce.200ms="shoppingListDraft"
                rows="8"
                aria-label="Lista de compras para WhatsApp"
                class="font-mono text-sm"
            />

            <div class="flex flex-col gap-2 sm:flex-row">
                <button
                    type="button"
                    x-on:click="navigator.clipboard?.writeText(@js($shoppingListDraft)); copied = true; setTimeout(() => copied = false, 2200)"
                    class="flex min-h-[48px] flex-1 items-center justify-center gap-2 rounded-xl bg-bakery-ink px-4 text-sm font-semibold text-white"
                >
                    <flux:icon.clipboard-document-check variant="solid" class="size-5" />
                    <span x-text="copied ? 'Lista copiada!' : 'Copiar lista'">Copiar lista</span>
                </button>
                <a
                    href="https://wa.me/?text={{ rawurlencode($shoppingListDraft) }}"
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

    <flux:modal wire:model="showOutOfStockModal" class="w-full max-w-md">
        <div class="flex flex-col gap-4">
            <h2 class="text-lg font-bold text-bakery-ink">Marcar como acabou?</h2>
            @if ($outOfStockIngredient)
                <p class="text-sm text-bakery-muted">
                    Zerar estoque de <strong>{{ $outOfStockIngredient->name }}</strong>
                    ({{ \App\Models\Ingredient::formatQuantityWithUnit((float) $outOfStockIngredient->stock_quantity, $outOfStockIngredient->unit) }})?
                    Você poderá desfazer logo em seguida se clicar por engano.
                </p>
            @endif
            <div class="flex flex-col gap-2 sm:flex-row sm:justify-end">
                <flux:button type="button" wire:click="$set('showOutOfStockModal', false)" class="font-semibold">
                    Cancelar
                </flux:button>
                <flux:button type="button" wire:click="confirmOutOfStock" variant="danger" class="font-semibold">
                    Zerar estoque
                </flux:button>
            </div>
        </div>
    </flux:modal>
</div>
