<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Ingredient;
use App\Models\IngredientPurchase;
use App\Support\Money;

class PurchasePriceAnalyzer
{
    /**
     * @return array<int, array{
     *     ingredient: Ingredient,
     *     unit_label: string,
     *     headline: string,
     *     best_price_cents: int,
     *     best_supplier: string,
     *     best_date: string,
     *     last_price_cents: int,
     *     last_supplier: string,
     *     last_date: string,
     *     variation_percent: ?int,
     *     by_supplier: array<int, array{supplier: string, price_cents: int, date: string}>
     * }>
     */
    public function analyzeAll(?int $ingredientId = null, ?int $supplierId = null): array
    {
        $purchases = IngredientPurchase::query()
            ->whereHas('ingredient')
            ->with(['ingredient', 'supplier'])
            ->when($ingredientId !== null, fn ($q) => $q->where('ingredient_id', $ingredientId))
            ->when($supplierId !== null, fn ($q) => $q->where('supplier_id', $supplierId))
            ->orderByDesc('purchased_at')
            ->orderByDesc('id')
            ->get()
            ->filter(fn (IngredientPurchase $p): bool => $p->normalizedUnitPriceCents() > 0)
            ->groupBy('ingredient_id');

        $results = [];

        foreach ($purchases as $group) {
            /** @var IngredientPurchase $latest */
            $latest = $group->first();
            $ingredient = $latest->ingredient;
            $unitLabel = $latest->normalizedUnitLabel();

            /** @var IngredientPurchase $cheapest */
            $cheapest = $group->sortBy(fn (IngredientPurchase $p): int => $p->normalizedUnitPriceCents())->first();

            $bestPrice = $cheapest->normalizedUnitPriceCents();
            $bestSupplier = $cheapest->supplier !== null ? $cheapest->supplier->name : 'Fornecedor não informado';
            $lastPrice = $latest->normalizedUnitPriceCents();
            $lastSupplier = $latest->supplier !== null ? $latest->supplier->name : 'Fornecedor não informado';

            $variationPercent = null;
            if ($group->count() >= 2) {
                /** @var IngredientPurchase $oldest */
                $oldest = $group->last();
                $oldPrice = $oldest->normalizedUnitPriceCents();
                if ($oldPrice > 0) {
                    $variationPercent = (int) round((($lastPrice - $oldPrice) / $oldPrice) * 100);
                }
            }

            $bySupplier = [];
            foreach ($group->groupBy(fn (IngredientPurchase $p): string => $p->supplier !== null ? $p->supplier->name : 'Fornecedor não informado') as $supplierName => $supGroup) {
                /** @var IngredientPurchase $supLatest */
                $supLatest = $supGroup->first();
                $bySupplier[] = [
                    'supplier' => $supplierName,
                    'price_cents' => $supLatest->normalizedUnitPriceCents(),
                    'date' => $supLatest->purchased_at->format('d/m/Y'),
                ];
            }
            usort($bySupplier, fn (array $a, array $b): int => $a['price_cents'] <=> $b['price_cents']);

            $headline = $cheapest->supplier !== null
                ? "{$ingredient->name} mais barato em {$bestSupplier}: ".Money::format($bestPrice)." por {$unitLabel}"
                : "Menor preço de {$ingredient->name}: ".Money::format($bestPrice)." por {$unitLabel}";

            $results[] = [
                'ingredient' => $ingredient,
                'unit_label' => $unitLabel,
                'headline' => $headline,
                'best_price_cents' => $bestPrice,
                'best_supplier' => $bestSupplier,
                'best_date' => $cheapest->purchased_at->format('d/m/Y'),
                'last_price_cents' => $lastPrice,
                'last_supplier' => $lastSupplier,
                'last_date' => $latest->purchased_at->format('d/m/Y'),
                'variation_percent' => $variationPercent,
                'by_supplier' => $bySupplier,
            ];
        }

        usort($results, fn (array $a, array $b): int => strcmp($a['ingredient']->name, $b['ingredient']->name));

        return $results;
    }
}
