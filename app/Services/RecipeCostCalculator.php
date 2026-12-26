<?php

namespace App\Services;

use App\Models\BakerySetting;
use App\Models\Product;

class RecipeCostCalculator
{
    /**
     * @return array{
     *     ingredients_cost_cents: int,
     *     batch_cost_cents: int,
     *     unit_cost_cents: int,
     *     price_cents: int,
     *     profit_cents: int,
     *     markup_percent: int,
     *     profit_margin_percent: int,
     *     suggested_price_cents: int
     * }
     */
    public function calculate(Product $product, ?int $marginPercent = null): array
    {
        $ingredients = $product->relationLoaded('ingredients')
            ? $product->ingredients->loadMissing('ingredient')
            : $product->ingredients()->with('ingredient')->get();

        $costs = $ingredients
            ->map(fn ($line): int => $line->effectiveCostCents())
            ->all();
        $margin = $marginPercent ?? BakerySetting::current()->default_margin_percent;

        return $this->calculateFromValues(
            ingredientCostsCents: $costs,
            packagingCents: $product->packaging_cost_cents,
            energyCents: $product->energy_cost_cents,
            yieldQty: $product->yield_quantity,
            salePriceCents: $product->price_cents,
            marginPercent: $margin,
        );
    }

    /**
     * @param  array<int, int>  $ingredientCostsCents
     * @return array{
     *     ingredients_cost_cents: int,
     *     batch_cost_cents: int,
     *     unit_cost_cents: int,
     *     price_cents: int,
     *     profit_cents: int,
     *     markup_percent: int,
     *     profit_margin_percent: int,
     *     suggested_price_cents: int
     * }
     */
    public function calculateFromValues(
        array $ingredientCostsCents,
        int $packagingCents,
        int $energyCents,
        int $yieldQty,
        int $salePriceCents,
        int $marginPercent,
    ): array {
        $ingredientsCostCents = array_sum(array_map('intval', $ingredientCostsCents));
        $batchCostCents = $ingredientsCostCents + max(0, $packagingCents) + max(0, $energyCents);
        $yield = max(1, $yieldQty);
        $unitCostCents = (int) round($batchCostCents / $yield);
        $profitCents = $salePriceCents - $unitCostCents;
        $markupPercent = $unitCostCents > 0
            ? (int) round(($profitCents / $unitCostCents) * 100)
            : 0;
        $profitMarginPercent = $salePriceCents > 0
            ? (int) round(($profitCents / $salePriceCents) * 100)
            : 0;
        $suggestedPriceCents = (int) round($unitCostCents * (1 + max(0, $marginPercent) / 100));

        return [
            'ingredients_cost_cents' => $ingredientsCostCents,
            'batch_cost_cents' => $batchCostCents,
            'unit_cost_cents' => $unitCostCents,
            'price_cents' => $salePriceCents,
            'profit_cents' => $profitCents,
            'markup_percent' => $markupPercent,
            'profit_margin_percent' => $profitMarginPercent,
            'suggested_price_cents' => $suggestedPriceCents,
        ];
    }
}
