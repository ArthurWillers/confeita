<?php

use App\Enums\ProductAvailability;
use App\Models\Product;
use App\Services\RecipeCostCalculator;
use App\Support\Money;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts::app')] #[Title('Produtos e receitas')] class extends Component
{
    public string $search = '';

    public string $availability = 'all';

    /**
     * @return Collection<int, Product>
     */
    public function products(): Collection
    {
        $term = trim($this->search);

        return Product::query()
            ->with('ingredients')
            ->when($term !== '', fn ($q) => $q->where('name', 'like', "%{$term}%"))
            ->when(
                in_array($this->availability, ['available', 'order_only'], true),
                fn ($q) => $q->where('availability', $this->availability),
            )
            ->orderBy('name')
            ->get();
    }

    public function with(RecipeCostCalculator $calculator): array
    {
        return [
            'products' => $this->products(),
            'calculator' => $calculator,
            'money' => Money::class,
            'availableEnum' => ProductAvailability::Available,
        ];
    }
};
?>

<div class="flex flex-col gap-4">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold tracking-tight text-bakery-ink">Produtos e receitas</h1>
            <p class="mt-0.5 text-sm text-bakery-muted tabular-nums">
                {{ $products->count() }} {{ $products->count() === 1 ? 'produto' : 'produtos' }}
            </p>
        </div>

        <div class="flex items-center gap-2">
            <a
                href="{{ route('data.index', ['tipo' => 'products']) }}"
                wire:navigate
                class="inline-flex min-h-[44px] shrink-0 items-center justify-center gap-1.5 rounded-xl border border-bakery-border bg-bakery-surface px-3.5 text-sm font-semibold text-bakery-ink hover:bg-bakery-surface-muted"
            >
                <flux:icon.arrow-up-tray variant="solid" class="size-4 text-bakery-muted" />
                CSV
            </a>
            <a
                href="{{ route('products.create') }}"
                wire:navigate
                class="inline-flex min-h-[44px] shrink-0 items-center justify-center gap-1.5 rounded-xl bg-bakery-accent px-4 text-sm font-semibold text-white transition hover:bg-bakery-accent-dark"
            >
                <flux:icon.plus variant="solid" class="size-5" />
                Novo produto
            </a>
        </div>
    </div>

    <flux:input
        wire:model.live.debounce.250ms="search"
        type="search"
        icon="magnifying-glass"
        icon:variant="solid"
        placeholder="Buscar produto"
        aria-label="Buscar produto"
    />

    <div class="scroll-fade-x -mx-1 flex gap-2 overflow-x-auto px-1 pb-0.5">
        @foreach (['all' => 'Todos', 'available' => 'Disponíveis', 'order_only' => 'Só encomenda'] as $key => $label)
            <button
                type="button"
                wire:click="$set('availability', '{{ $key }}')"
                class="min-h-[44px] shrink-0 rounded-xl border px-4 text-sm font-semibold transition {{ $availability === $key ? 'border-bakery-accent bg-bakery-accent text-white' : 'border-bakery-border bg-bakery-surface text-bakery-ink' }}"
            >
                {{ $label }}
            </button>
        @endforeach
    </div>

    @if ($products->isEmpty())
        <div class="rounded-2xl border border-bakery-border bg-bakery-surface p-8 text-center">
            <div class="mx-auto mb-3 flex size-12 items-center justify-center rounded-xl bg-bakery-surface-muted text-bakery-muted">
                <flux:icon.cake variant="solid" class="size-6" />
            </div>
            <p class="text-base font-bold text-bakery-ink">Nenhum produto encontrado</p>
            <p class="mt-1 text-sm text-bakery-muted">Cadastre seus bolos, doces ou tortas para calcular o custo e montar o cardápio.</p>
        </div>
    @else
        <div class="flex flex-col gap-3 md:hidden">
            @foreach ($products as $product)
                @php($cost = $calculator->calculate($product))
                <a
                    wire:key="product-m-{{ $product->id }}"
                    href="{{ route('products.edit', $product) }}"
                    wire:navigate
                    class="flex items-center gap-3.5 rounded-xl border border-bakery-border bg-bakery-surface p-3.5 transition hover:bg-bakery-surface-muted"
                >
                    @if ($product->photoUrl())
                        <img src="{{ $product->photoUrl() }}" alt="{{ $product->name }}" class="size-16 shrink-0 rounded-xl object-cover" />
                    @else
                        <div class="flex size-16 shrink-0 items-center justify-center rounded-xl bg-bakery-accent-soft text-bakery-accent">
                            <flux:icon.cake variant="solid" class="size-7" />
                        </div>
                    @endif

                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-start justify-between gap-x-2 gap-y-1">
                            <div class="min-w-0">
                                <p class="text-base font-bold leading-snug text-bakery-ink">{{ $product->name }}</p>
                                @if (filled($product->category))
                                    <p class="text-xs font-medium text-bakery-muted">{{ $product->category }}</p>
                                @endif
                            </div>
                            @if ($product->availability !== $availableEnum)
                                <span class="shrink-0 rounded-full bg-bakery-warning-soft px-2.5 py-0.5 text-xs font-semibold text-bakery-warning">
                                    {{ $product->availability->label() }}
                                </span>
                            @endif
                        </div>
                        <p class="mt-1 text-sm font-semibold text-bakery-accent tabular-nums">
                            <span class="whitespace-nowrap">{{ $money::format($product->price_cents) }}</span> / {{ $product->unit->shortLabel() }}
                            @if ($product->min_lead_days > 0)
                                <span class="font-normal text-bakery-muted">
                                    · prazo {{ $product->min_lead_days }} {{ $product->min_lead_days === 1 ? 'dia' : 'dias' }}
                                </span>
                            @endif
                        </p>
                        <p class="mt-0.5 text-xs text-bakery-muted tabular-nums">
                            Custa <span class="whitespace-nowrap">{{ $money::format($cost['unit_cost_cents']) }}</span> · Sobra <span class="whitespace-nowrap font-semibold text-bakery-success">{{ $money::format($cost['profit_cents']) }}</span>
                        </p>
                    </div>
                </a>
            @endforeach
        </div>

        <div class="hidden overflow-hidden rounded-xl border border-bakery-border bg-bakery-surface md:block">
            <table class="w-full text-left text-sm">
                <thead class="border-b border-bakery-border bg-bakery-bg text-xs font-semibold text-bakery-muted">
                    <tr>
                        <th class="px-4 py-3">Produto</th>
                        <th class="px-4 py-3">Categoria</th>
                        <th class="px-4 py-3">Venda</th>
                        <th class="px-4 py-3">Custo</th>
                        <th class="px-4 py-3">Sobra</th>
                        <th class="px-4 py-3">Disponibilidade</th>
                        <th class="px-4 py-3 text-right">Ação</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-bakery-border">
                    @foreach ($products as $product)
                        @php($cost = $calculator->calculate($product))
                        <tr wire:key="product-d-{{ $product->id }}" class="transition hover:bg-bakery-surface-muted/60">
                            <td class="px-4 py-3">
                                <a href="{{ route('products.edit', $product) }}" wire:navigate class="flex items-center gap-3 font-semibold text-bakery-ink hover:text-bakery-accent">
                                    @if ($product->photoUrl())
                                        <img src="{{ $product->photoUrl() }}" alt="{{ $product->name }}" class="size-10 shrink-0 rounded-lg object-cover" />
                                    @else
                                        <div class="flex size-10 shrink-0 items-center justify-center rounded-lg bg-bakery-accent-soft text-bakery-accent">
                                            <flux:icon.cake variant="solid" class="size-5" />
                                        </div>
                                    @endif
                                    <span class="truncate">{{ $product->name }}</span>
                                </a>
                            </td>
                            <td class="px-4 py-3 text-bakery-muted">
                                {{ $product->category ?: '-' }}
                            </td>
                            <td class="px-4 py-3 font-bold tabular-nums text-bakery-ink whitespace-nowrap">
                                {{ $money::format($product->price_cents) }} / {{ $product->unit->shortLabel() }}
                            </td>
                            <td class="px-4 py-3 tabular-nums text-bakery-muted whitespace-nowrap">
                                {{ $money::format($cost['unit_cost_cents']) }}
                            </td>
                            <td class="px-4 py-3 font-bold tabular-nums whitespace-nowrap {{ $cost['profit_cents'] >= 0 ? 'text-bakery-success' : 'text-bakery-danger' }}">
                                {{ $money::format($cost['profit_cents']) }}
                            </td>
                            <td class="px-4 py-3">
                                @if ($product->availability === $availableEnum)
                                    <span class="text-xs font-medium text-bakery-muted">{{ $product->availability->label() }}</span>
                                @else
                                    <span class="rounded-full bg-bakery-warning-soft px-2.5 py-0.5 text-xs font-semibold text-bakery-warning">
                                        {{ $product->availability->label() }}
                                    </span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-right">
                                <a href="{{ route('products.edit', $product) }}" wire:navigate class="inline-flex min-h-[36px] items-center font-semibold text-bakery-accent hover:underline">
                                    Editar
                                </a>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
