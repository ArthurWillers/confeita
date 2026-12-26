<?php

use App\Enums\ProductAvailability;
use App\Enums\ProductUnit;
use App\Jobs\ProcessProductPhoto;
use App\Models\BakerySetting;
use App\Models\Product;
use App\Services\RecipeCostCalculator;
use App\Support\Money;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

new #[Layout('layouts::app')] #[Title('Produto e receita')] class extends Component
{
    use WithFileUploads;

    public ?Product $product = null;

    public string $name = '';

    public string $description = '';

    public string $price = '';

    public string $unit = 'un';

    public string $availability = 'available';

    public int $min_lead_days = 1;

    public string $packaging_cost = '';

    public string $energy_cost = '';

    public string $yield_quantity = '1';

    public string $margin_percent = '100';

    public bool $is_active = true;

    public UploadedFile|null $photo = null;

    public ?string $existingPhotoUrl = null;

    /** @var array<int, array{name: string, quantity_label: string, cost: string}> */
    public array $ingredients = [];

    public function mount(?Product $product = null): void
    {
        $this->margin_percent = (string) max(0, BakerySetting::current()->default_margin_percent);

        if ($product !== null && $product->exists) {
            $product->load('ingredients');
            $this->product = $product;
            $this->name = $product->name;
            $this->description = $product->description ?? '';
            $this->price = Money::toInput($product->price_cents);
            $this->unit = $product->unit->value;
            $this->availability = $product->availability->value;
            $this->min_lead_days = $product->min_lead_days;
            $this->packaging_cost = Money::toInput($product->packaging_cost_cents);
            $this->energy_cost = Money::toInput($product->energy_cost_cents);
            $this->yield_quantity = (string) max(1, $product->yield_quantity);
            $this->is_active = $product->is_active;
            $this->existingPhotoUrl = $product->photoUrl();
            $this->ingredients = $product->ingredients
                ->map(fn ($ing): array => [
                    'name' => $ing->name,
                    'quantity_label' => $ing->quantity_label,
                    'cost' => Money::toInput($ing->cost_cents),
                ])
                ->all();
        } else {
            $this->addIngredient();
        }
    }

    public function addIngredient(): void
    {
        $this->ingredients[] = [
            'name' => '',
            'quantity_label' => '',
            'cost' => '',
        ];
    }

    public function removeIngredient(int $index): void
    {
        unset($this->ingredients[$index]);
        $this->ingredients = array_values($this->ingredients);
    }

    public function applySuggestedPrice(RecipeCostCalculator $calculator): void
    {
        $summary = $this->costSummary($calculator);
        $this->price = Money::toInput($summary['suggested_price_cents']);
    }

    /**
     * @return array{
     *     ingredients_cost_cents: int,
     *     batch_cost_cents: int,
     *     unit_cost_cents: int,
     *     price_cents: int,
     *     profit_cents: int,
     *     profit_margin_percent: int,
     *     suggested_price_cents: int
     * }
     */
    public function costSummary(RecipeCostCalculator $calculator): array
    {
        $ingredientCosts = array_map(
            fn (array $ing): int => Money::parseToCents($ing['cost'] ?? '0'),
            $this->ingredients,
        );

        return $calculator->calculateFromValues(
            ingredientCostsCents: $ingredientCosts,
            packagingCents: Money::parseToCents($this->packaging_cost),
            energyCents: Money::parseToCents($this->energy_cost),
            yieldQty: max(1, (int) $this->yield_quantity),
            salePriceCents: Money::parseToCents($this->price),
            marginPercent: max(0, (int) $this->margin_percent),
        );
    }

    public function save(): void
    {
        $this->validate([
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:280'],
            'price' => ['required', 'string'],
            'unit' => ['required', 'in:un,kg,cento'],
            'availability' => ['required', 'in:available,order_only'],
            'min_lead_days' => ['required', 'integer', 'min:0', 'max:90'],
            'yield_quantity' => ['required', 'integer', 'min:1', 'max:500'],
            'margin_percent' => ['required', 'integer', 'min:0', 'max:1000'],
            'photo' => ['nullable', 'image', 'max:5120'],
        ], [
            'name.required' => 'Escreva o nome do produto.',
            'price.required' => 'Informe o preço de venda.',
        ]);

        $data = [
            'name' => trim($this->name),
            'description' => trim($this->description) !== '' ? trim($this->description) : null,
            'price_cents' => max(0, Money::parseToCents($this->price)),
            'unit' => $this->unit,
            'availability' => $this->availability,
            'min_lead_days' => $this->min_lead_days,
            'packaging_cost_cents' => max(0, Money::parseToCents($this->packaging_cost)),
            'energy_cost_cents' => max(0, Money::parseToCents($this->energy_cost)),
            'yield_quantity' => max(1, (int) $this->yield_quantity),
            'is_active' => $this->is_active,
        ];

        if ($this->photo !== null) {
            if ($this->product?->photo_path) {
                Storage::disk('public')->delete($this->product->photo_path);
            }

            $storedPath = $this->photo->store('products', 'public');
            if ($storedPath !== false) {
                $data['photo_path'] = $storedPath;
                ProcessProductPhoto::dispatch($storedPath);
            }
        }

        if ($this->product !== null && $this->product->exists) {
            $this->product->update($data);
            $product = $this->product;
        } else {
            $product = Product::query()->create($data);
        }

        $product->ingredients()->delete();

        foreach ($this->ingredients as $ingredient) {
            $ingName = trim($ingredient['name'] ?? '');
            if ($ingName === '') {
                continue;
            }

            $product->ingredients()->create([
                'name' => $ingName,
                'quantity_label' => trim($ingredient['quantity_label'] ?? '') ?: '1 un',
                'cost_cents' => max(0, Money::parseToCents($ingredient['cost'] ?? '0')),
            ]);
        }

        session()->flash('status', 'Produto salvo!');
        $this->redirectRoute('products.index', navigate: true);
    }

    public function deleteProduct(): void
    {
        if ($this->product === null || ! $this->product->exists) {
            return;
        }

        if ($this->product->photo_path) {
            Storage::disk('public')->delete($this->product->photo_path);
        }

        $this->product->delete();
        session()->flash('status', 'Produto removido.');
        $this->redirectRoute('products.index', navigate: true);
    }

    public function with(RecipeCostCalculator $calculator): array
    {
        return [
            'summary' => $this->costSummary($calculator),
            'money' => Money::class,
            'unitOptions' => ProductUnit::options(),
            'availabilityOptions' => ProductAvailability::options(),
        ];
    }
};
?>

<form wire:submit="save" class="flex flex-col gap-5">
    <a href="{{ route('products.index') }}" wire:navigate class="inline-flex min-h-[44px] w-fit items-center gap-1.5 text-sm font-semibold text-bakery-muted hover:text-bakery-ink">
        <flux:icon.chevron-left variant="solid" class="size-4" />
        Todos os produtos
    </a>

    <section class="flex flex-col gap-4 rounded-2xl border border-bakery-border bg-bakery-surface p-5">
        <h1 class="text-xl font-bold text-bakery-ink">
            {{ $product?->exists ? 'Editar produto' : 'Novo produto' }}
        </h1>

        <x-photo-upload wire:model="photo" :file="$photo" :existing-url="$existingPhotoUrl" label="Foto do produto (opcional)" />

        <flux:input wire:model="name" label="Nome do produto" placeholder="Ex: Bolo de chocolate" required />
        <flux:textarea wire:model="description" label="Descrição curta (sai no cardápio)" rows="2" placeholder="Ex: Massa fofinha com recheio cremoso de brigadeiro." />

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <x-money-input wire:model.live.debounce.300ms="price" label="Preço de venda" required />
            <x-select wire:model="unit" label="Vendido por" :options="$unitOptions" required />
        </div>

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <x-select wire:model="availability" label="Como você vende" :options="$availabilityOptions" required />
            <flux:input wire:model="min_lead_days" label="Prazo mínimo (dias)" type="number" min="0" max="90" inputmode="numeric" />
        </div>

        <flux:switch wire:model="is_active" label="Produto ativo" />
    </section>

    <section class="flex flex-col gap-4 rounded-2xl border border-bakery-border bg-bakery-surface p-5">
        <div class="flex items-center justify-between gap-3">
            <div>
                <h2 class="text-lg font-bold text-bakery-ink">Custo da receita</h2>
                <p class="text-sm text-bakery-muted">Veja quanto custa fazer e quanto sobra para você.</p>
            </div>
        </div>

        <div class="rounded-xl p-4 {{ $summary['profit_cents'] >= 0 ? 'bg-bakery-success-soft text-bakery-success' : 'bg-bakery-danger-soft text-bakery-danger' }}">
            <p class="text-base font-bold leading-snug tabular-nums">
                Custa <span class="whitespace-nowrap">{{ $money::format($summary['unit_cost_cents']) }}</span> para fazer, você vende por <span class="whitespace-nowrap">{{ $money::format($summary['price_cents']) }}</span>, sobra <span class="whitespace-nowrap">{{ $money::format($summary['profit_cents']) }}</span>{{ $summary['price_cents'] > 0 ? ' ('.$summary['profit_margin_percent'].'% de lucro)' : '' }}.
            </p>
            @if ((int) $yield_quantity > 1)
                <p class="mt-1 text-xs font-medium tabular-nums opacity-90">
                    Receita inteira: {{ $money::format($summary['batch_cost_cents']) }} ÷ {{ (int) $yield_quantity }} unidades = {{ $money::format($summary['unit_cost_cents']) }} por unidade.
                </p>
            @endif
            <div class="mt-2.5 flex flex-wrap items-center justify-between gap-2 text-sm">
                <span class="tabular-nums">
                    Preço sugerido por unidade ({{ (int) $margin_percent }}%): <strong class="whitespace-nowrap">{{ $money::format($summary['suggested_price_cents']) }}</strong>
                </span>
                <button
                    type="button"
                    wire:click="applySuggestedPrice"
                    class="min-h-[44px] rounded-lg bg-white px-3.5 text-sm font-semibold text-bakery-ink transition hover:bg-bakery-bg"
                >
                    Usar sugerido
                </button>
            </div>
        </div>

        <div class="flex flex-col gap-3">
            <div class="flex items-center justify-between">
                <p class="text-sm font-bold text-bakery-ink">Ingredientes</p>
                <flux:button type="button" wire:click="addIngredient" size="sm" icon="plus" icon:variant="solid" class="font-semibold">
                    Ingrediente
                </flux:button>
            </div>

            <div class="divide-y divide-bakery-border">
                @foreach ($ingredients as $index => $ingredient)
                    <div wire:key="ing-{{ $index }}" class="grid grid-cols-1 gap-3 py-4 first:pt-1 last:pb-1 sm:grid-cols-12 sm:items-end">
                        <div class="sm:col-span-5">
                            <flux:input wire:model="ingredients.{{ $index }}.name" label="Ingrediente" placeholder="Ex: Leite condensado" />
                        </div>
                        <div class="sm:col-span-3">
                            <flux:input wire:model="ingredients.{{ $index }}.quantity_label" label="Quantidade" placeholder="Ex: 2 latas" />
                        </div>
                        <div class="sm:col-span-3">
                            <x-money-input wire:model.live.debounce.300ms="ingredients.{{ $index }}.cost" label="Custo" />
                        </div>
                        <div class="flex justify-end sm:col-span-1">
                            <button
                                type="button"
                                wire:click="removeIngredient({{ $index }})"
                                aria-label="Remover ingrediente"
                                class="flex size-12 items-center justify-center rounded-xl text-bakery-danger hover:bg-bakery-danger-soft"
                            >
                                <flux:icon.trash variant="solid" class="size-5" />
                            </button>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <x-money-input wire:model.live.debounce.300ms="packaging_cost" label="Embalagem" />
            <x-money-input wire:model.live.debounce.300ms="energy_cost" label="Gás / energia (estimado)" />
        </div>

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <flux:input wire:model.live="yield_quantity" label="Rende quantas unidades" type="number" min="1" max="500" inputmode="numeric" />
            <flux:input wire:model.live="margin_percent" label="Margem para sugerir preço (%)" type="number" min="0" max="1000" inputmode="numeric" />
        </div>
    </section>

    <div class="flex flex-col gap-3">
        <flux:button type="submit" variant="primary" class="w-full !bg-bakery-accent !text-white hover:!bg-bakery-accent-dark text-base font-semibold">
            Salvar produto
        </flux:button>

        @if ($product?->exists)
            <flux:button
                type="button"
                wire:click="deleteProduct"
                wire:confirm="Tem certeza que deseja apagar este produto?"
                class="w-full !text-bakery-danger font-semibold"
            >
                Apagar produto
            </flux:button>
        @endif
    </div>
</form>
