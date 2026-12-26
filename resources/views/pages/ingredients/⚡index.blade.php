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

    public bool $showForm = false;

    public bool $showAdjustModal = false;

    public ?int $adjustingId = null;

    public string $adjust_quantity = '';

    public string $adjust_reason = 'correcao';

    public string $adjust_notes = '';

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

        $data = [
            'name' => trim($this->name),
            'kind' => $this->kind,
            'unit' => $this->unit,
            'package_quantity' => $normalizedQty,
            'package_price_cents' => $priceCents,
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

    public function markOutOfStock(int $ingredientId, StockService $stock): void
    {
        $ingredient = Ingredient::query()->find($ingredientId);
        if ($ingredient === null) {
            return;
        }

        $stock->markOutOfStock($ingredient);
        session()->flash('status', "{$ingredient->name} marcado como acabou.");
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

    private function resetForm(): void
    {
        $this->editingId = null;
        $this->name = '';
        $this->kind = 'ingredient';
        $this->unit = 'g';
        $this->package_quantity = '';
        $this->package_price = '';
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

        return [
            'ingredients' => $query->get(),
            'unitOptions' => Ingredient::unitOptions(),
            'kindOptions' => Ingredient::kindOptions(),
            'adjustmentReasons' => StockMovement::adjustmentReasons(),
            'adjustingIngredient' => $adjustingIngredient,
            'lowStockAlerts' => $stock->lowStockAlerts(),
            'weeklyShoppingList' => $stock->weeklyShoppingList(),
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

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                <x-money-input wire:model="package_price" label="Preço da embalagem" required />
                <flux:input wire:model="package_quantity" label="Quantidade na embalagem" placeholder="Ex: 395" inputmode="decimal" required />
                <x-select wire:model="unit" label="Unidade" :options="$unitOptions" required />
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

    @if ($weeklyShoppingList !== [] || $lowStockAlerts->isNotEmpty())
        <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
            @if ($weeklyShoppingList !== [])
                <section class="flex flex-col gap-2.5 rounded-xl border border-bakery-accent/30 bg-bakery-accent-soft/50 p-4">
                    <div class="flex items-center justify-between gap-2">
                        <h2 class="text-sm font-bold text-bakery-ink">Lista de compras da semana</h2>
                        <a href="{{ route('purchases.index') }}" wire:navigate class="text-xs font-semibold text-bakery-accent hover:underline">
                            Registrar compra
                        </a>
                    </div>
                    <ul class="flex flex-col gap-1.5 text-sm">
                        @foreach ($weeklyShoppingList as $need)
                            <li class="flex items-center justify-between gap-2">
                                <span class="font-semibold text-bakery-ink">{{ $need['ingredient']->name }}</span>
                                <span class="whitespace-nowrap font-bold tabular-nums text-bakery-accent">
                                    Falta {{ \App\Models\Ingredient::formatQuantityWithUnit($need['missing'], $need['ingredient']->unit) }}
                                </span>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif

            @if ($lowStockAlerts->isNotEmpty())
                <section class="flex flex-col gap-2.5 rounded-xl border border-bakery-warning/30 bg-bakery-warning-soft/60 p-4">
                    <h2 class="text-sm font-bold text-bakery-warning">Insumos acabando</h2>
                    <ul class="flex flex-col gap-1.5 text-sm">
                        @foreach ($lowStockAlerts as $alert)
                            <li class="flex items-center justify-between gap-2">
                                <span class="font-semibold text-bakery-ink">{{ $alert['ingredient']->name }}</span>
                                <span class="whitespace-nowrap text-xs font-bold tabular-nums text-bakery-warning">
                                    {{ $alert['status'] === 'acabou' ? 'Acabou' : 'Resta '.\App\Models\Ingredient::formatQuantityWithUnit((float) $alert['ingredient']->stock_quantity, $alert['ingredient']->unit) }}
                                </span>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif
        </div>
    @endif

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
        <div class="divide-y divide-bakery-border overflow-hidden rounded-2xl border border-bakery-border bg-bakery-surface">
            @foreach ($ingredients as $item)
                <div wire:key="ing-item-{{ $item->id }}" class="flex items-center justify-between gap-3 px-4 py-3.5">
                    <div class="min-w-0 flex-1">
                        <p class="truncate text-base font-semibold text-bakery-ink">{{ $item->name }}</p>
                        <p class="mt-0.5 text-sm tabular-nums text-bakery-muted">
                            {{ $item->packageSummary() }} ·
                            <strong class="{{ $item->stock_quantity <= 0 ? 'text-bakery-warning' : 'text-bakery-ink' }}">
                                Estoque: {{ \App\Models\Ingredient::formatQuantityWithUnit((float) $item->stock_quantity, $item->unit) }}
                            </strong>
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
                                wire:click="markOutOfStock({{ $item->id }})"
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
                            class="flex size-12 items-center justify-center rounded-xl text-bakery-danger hover:bg-bakery-danger-soft"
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
</div>
