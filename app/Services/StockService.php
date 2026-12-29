<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\OrderStatus;
use App\Models\Ingredient;
use App\Models\Order;
use App\Models\StockMovement;
use Illuminate\Support\Collection;

class StockService
{
    /**
     * Deduct ingredient stock for an order based on linked recipes.
     * Never blocks production even if stock goes to zero.
     */
    public function deductForOrder(Order $order): int
    {
        $alreadyDeducted = StockMovement::query()
            ->where('order_id', $order->id)
            ->where('type', 'production')
            ->exists();

        if ($alreadyDeducted) {
            return 0;
        }

        $order->loadMissing('items.product.ingredients.ingredient');
        $movements = 0;

        foreach ($order->items as $item) {
            $product = $item->product;
            if ($product === null) {
                continue;
            }

            $yield = max(1, (int) $product->yield_quantity);
            $factor = (float) $item->quantity / $yield;

            foreach ($product->ingredients as $recipeLine) {
                if ($recipeLine->ingredient_id === null || $recipeLine->ingredient === null) {
                    continue;
                }

                $usedQty = (float) ($recipeLine->used_quantity ?? 0);
                if ($usedQty <= 0) {
                    continue;
                }

                $needed = round($usedQty * $factor, 2);
                $ingredient = $recipeLine->ingredient;
                $newStock = max(0.0, round((float) $ingredient->stock_quantity - $needed, 2));

                $ingredient->update(['stock_quantity' => $newStock]);

                StockMovement::query()->create([
                    'ingredient_id' => $ingredient->id,
                    'order_id' => $order->id,
                    'type' => 'production',
                    'quantity_delta' => -$needed,
                    'reason' => 'producao',
                    'notes' => "Encomenda #{$order->id} ({$item->product_name})",
                ]);

                $movements++;
            }
        }

        return $movements;
    }

    public function markOutOfStock(Ingredient $ingredient): StockMovement
    {
        $previous = (float) $ingredient->stock_quantity;
        $ingredient->update(['stock_quantity' => 0]);

        return StockMovement::query()->create([
            'ingredient_id' => $ingredient->id,
            'type' => 'out_of_stock',
            'quantity_delta' => -$previous,
            'reason' => 'acabou',
            'notes' => 'Marcado como acabou',
        ]);
    }

    public function undoOutOfStock(int $movementId): bool
    {
        $movement = StockMovement::query()
            ->whereHas('ingredient')
            ->with('ingredient')
            ->where('type', 'out_of_stock')
            ->find($movementId);

        if ($movement === null) {
            return false;
        }

        $restored = round((float) $movement->ingredient->stock_quantity + abs((float) $movement->quantity_delta), 2);
        $movement->ingredient->update(['stock_quantity' => $restored]);
        $movement->delete();

        return true;
    }

    public function adjust(Ingredient $ingredient, float $newQuantity, string $reason, ?string $notes = null): void
    {
        $sanitized = max(0.0, round($newQuantity, 2));
        $delta = round($sanitized - (float) $ingredient->stock_quantity, 2);

        $ingredient->update(['stock_quantity' => $sanitized]);

        StockMovement::query()->create([
            'ingredient_id' => $ingredient->id,
            'type' => 'adjustment',
            'quantity_delta' => $delta,
            'reason' => $reason,
            'notes' => $notes !== null && trim($notes) !== '' ? trim($notes) : null,
        ]);
    }

    /**
     * Ingredients running low based on recent 14-day usage (or at zero with active usage/recipes).
     *
     * @return Collection<int, array{ingredient: Ingredient, recent_usage: float, status: string}>
     */
    public function lowStockAlerts(): Collection
    {
        $recentUsageById = StockMovement::query()
            ->where('type', 'production')
            ->where('quantity_delta', '<', 0)
            ->where('created_at', '>=', now()->subDays(14))
            ->selectRaw('ingredient_id, SUM(ABS(quantity_delta)) as total_used')
            ->groupBy('ingredient_id')
            ->pluck('total_used', 'ingredient_id');

        return Ingredient::query()
            ->withCount('recipeIngredients')
            ->orderBy('name')
            ->get()
            ->map(function (Ingredient $ingredient) use ($recentUsageById): ?array {
                $recentUsage = (float) ($recentUsageById[$ingredient->id] ?? 0);
                $stock = (float) $ingredient->stock_quantity;

                if ($stock <= 0) {
                    return [
                        'ingredient' => $ingredient,
                        'recent_usage' => $recentUsage,
                        'status' => 'acabou',
                    ];
                }

                if ($ingredient->min_stock_quantity !== null && $ingredient->min_stock_quantity > 0 && $stock <= (float) $ingredient->min_stock_quantity) {
                    return [
                        'ingredient' => $ingredient,
                        'recent_usage' => $recentUsage,
                        'status' => 'acabando',
                    ];
                }

                // Menos de 7 dias de estoque no ritmo de produção dos últimos 14 dias
                if ($recentUsage > 0 && $stock < ($recentUsage / 2)) {
                    return [
                        'ingredient' => $ingredient,
                        'recent_usage' => $recentUsage,
                        'status' => 'acabando',
                    ];
                }

                return null;
            })
            ->filter()
            ->values();
    }

    /**
     * Shopping list of missing ingredients for active orders in the next 7 days.
     *
     * @return array<int, array{ingredient: Ingredient, needed: float, stock: float, missing: float}>
     */
    public function weeklyShoppingList(): array
    {
        $orders = Order::query()
            ->with('items.product.ingredients.ingredient')
            ->whereBetween('delivery_at', [today()->startOfDay(), today()->addDays(7)->endOfDay()])
            ->whereIn('status', [
                OrderStatus::Pending->value,
                OrderStatus::Confirmed->value,
            ])
            ->get();

        $neededById = [];
        $ingredientsMap = [];

        foreach ($orders as $order) {
            foreach ($order->items as $item) {
                $product = $item->product;
                if ($product === null) {
                    continue;
                }

                $yield = max(1, (int) $product->yield_quantity);
                $factor = (float) $item->quantity / $yield;

                foreach ($product->ingredients as $line) {
                    if ($line->ingredient_id === null || $line->ingredient === null || ($line->used_quantity ?? 0) <= 0) {
                        continue;
                    }

                    $id = $line->ingredient_id;
                    $ingredientsMap[$id] = $line->ingredient;
                    $neededById[$id] = ($neededById[$id] ?? 0.0) + ((float) $line->used_quantity * $factor);
                }
            }
        }

        $list = [];
        foreach ($neededById as $id => $needed) {
            $ingredient = $ingredientsMap[$id];
            $stock = (float) $ingredient->stock_quantity;
            $missing = round($needed - $stock, 2);

            if ($missing > 0) {
                $list[] = [
                    'ingredient' => $ingredient,
                    'needed' => round($needed, 2),
                    'stock' => $stock,
                    'missing' => $missing,
                ];
            }
        }

        usort($list, fn (array $a, array $b): int => strcmp($a['ingredient']->name, $b['ingredient']->name));

        return $list;
    }

    /**
     * Consolidated shopping list combining missing weekly order ingredients and low/out-of-stock alerts.
     *
     * @return array<int, array{ingredient: Ingredient, quantity_to_buy: float, reason: string}>
     */
    public function shoppingList(): array
    {
        $items = [];
        $seenIds = [];

        foreach ($this->weeklyShoppingList() as $need) {
            $id = $need['ingredient']->id;
            $seenIds[$id] = true;
            $items[] = [
                'ingredient' => $need['ingredient'],
                'quantity_to_buy' => $need['missing'],
                'reason' => 'Falta para encomendas da semana',
            ];
        }

        foreach ($this->lowStockAlerts() as $alert) {
            $ingredient = $alert['ingredient'];
            if (isset($seenIds[$ingredient->id])) {
                continue;
            }

            $suggestedQty = $ingredient->package_quantity > 0 ? (float) $ingredient->package_quantity : 1.0;
            $items[] = [
                'ingredient' => $ingredient,
                'quantity_to_buy' => round($suggestedQty, 2),
                'reason' => $alert['status'] === 'acabou' ? 'Estoque zerado' : 'Estoque acabando',
            ];
        }

        usort($items, fn (array $a, array $b): int => strcmp($a['ingredient']->name, $b['ingredient']->name));

        return $items;
    }

    /**
     * @param  array<int, array{ingredient: Ingredient, quantity_to_buy: float, reason: string}>|null  $items
     */
    public function formatShoppingListForWhatsApp(?array $items = null): string
    {
        $list = $items ?? $this->shoppingList();
        $date = now('America/Sao_Paulo')->format('d/m/Y');

        if ($list === []) {
            return "*Lista de compras* ({$date})\nTudo em dia para as encomendas da semana.";
        }

        $lines = ["*Lista de compras* ({$date})", ''];
        foreach ($list as $item) {
            $qtyLabel = Ingredient::formatQuantityWithUnit($item['quantity_to_buy'], $item['ingredient']->unit);
            $lines[] = "- {$item['ingredient']->name}: {$qtyLabel} ({$item['reason']})";
        }

        return implode("\n", $lines);
    }

    /**
     * Aggregate products to produce today and tomorrow (confirmed or preparing orders)
     * plus any linked ingredients whose current stock is insufficient for this production.
     *
     * @return array{
     *     products: array<int, array{name: string, unit: string, quantity: float, formatted_quantity: string, orders_count: int}>,
     *     insufficient_ingredients: array<int, array{ingredient: Ingredient, needed: float, stock: float, missing: float}>
     * }
     */
    public function productionSummaryForTodayAndTomorrow(): array
    {
        $orders = Order::query()
            ->with(['items.product.ingredients.ingredient'])
            ->whereBetween('delivery_at', [today()->startOfDay(), today()->addDay()->endOfDay()])
            ->whereIn('status', [
                OrderStatus::Confirmed->value,
                OrderStatus::Preparing->value,
            ])
            ->get();

        $productMap = [];
        $ingredientNeeds = [];

        foreach ($orders as $order) {
            foreach ($order->items as $item) {
                $key = mb_strtolower(trim($item->product_name)).'|'.$item->unit;
                if (! isset($productMap[$key])) {
                    $productMap[$key] = [
                        'name' => $item->product_name,
                        'unit' => $item->unit,
                        'quantity' => 0.0,
                        'order_ids' => [],
                    ];
                }

                $productMap[$key]['quantity'] = round($productMap[$key]['quantity'] + (float) $item->quantity, 2);
                $productMap[$key]['order_ids'][$order->id] = true;

                $product = $item->product;
                if ($product === null) {
                    continue;
                }

                $yield = max(1, (int) $product->yield_quantity);
                $factor = (float) $item->quantity / $yield;

                foreach ($product->ingredients as $recipeLine) {
                    if ($recipeLine->ingredient_id === null || $recipeLine->ingredient === null) {
                        continue;
                    }

                    $usedQty = (float) ($recipeLine->used_quantity ?? 0);
                    if ($usedQty <= 0) {
                        continue;
                    }

                    $ing = $recipeLine->ingredient;
                    if (! isset($ingredientNeeds[$ing->id])) {
                        $ingredientNeeds[$ing->id] = [
                            'ingredient' => $ing,
                            'needed' => 0.0,
                        ];
                    }

                    $ingredientNeeds[$ing->id]['needed'] = round($ingredientNeeds[$ing->id]['needed'] + ($usedQty * $factor), 2);
                }
            }
        }

        $products = [];
        foreach ($productMap as $row) {
            $qty = $row['quantity'];
            $formatted = fmod($qty, 1.0) === 0.0
                ? (string) (int) $qty
                : str_replace('.', ',', rtrim(rtrim(number_format($qty, 2, '.', ''), '0'), '.'));

            $products[] = [
                'name' => $row['name'],
                'unit' => $row['unit'],
                'quantity' => $qty,
                'formatted_quantity' => $formatted,
                'orders_count' => count($row['order_ids']),
            ];
        }

        usort($products, static fn (array $a, array $b): int => strcmp($a['name'], $b['name']));

        $insufficient = [];
        foreach ($ingredientNeeds as $need) {
            $stock = (float) $need['ingredient']->stock_quantity;
            if ($need['needed'] > $stock) {
                $insufficient[] = [
                    'ingredient' => $need['ingredient'],
                    'needed' => $need['needed'],
                    'stock' => $stock,
                    'missing' => round($need['needed'] - $stock, 2),
                ];
            }
        }

        usort($insufficient, static fn (array $a, array $b): int => strcmp($a['ingredient']->name, $b['ingredient']->name));

        return [
            'products' => $products,
            'insufficient_ingredients' => $insufficient,
        ];
    }
}
