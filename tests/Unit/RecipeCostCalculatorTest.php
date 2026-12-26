<?php

use App\Services\RecipeCostCalculator;

test('calculates cost, profit and suggested price for a single unit', function () {
    $calculator = new RecipeCostCalculator;

    $result = $calculator->calculateFromValues(
        ingredientCostsCents: [1500, 650, 850], // 30,00
        packagingCents: 400,                     // 4,00
        energyCents: 600,                        // 6,00 -> total 40,00
        yieldQty: 1,
        salePriceCents: 9000,                    // 90,00
        marginPercent: 100,
    );

    expect($result['ingredients_cost_cents'])->toBe(3000)
        ->and($result['batch_cost_cents'])->toBe(4000)
        ->and($result['unit_cost_cents'])->toBe(4000)
        ->and($result['profit_cents'])->toBe(5000)
        ->and($result['suggested_price_cents'])->toBe(8000);
});

test('divides batch cost by yield quantity', function () {
    $calculator = new RecipeCostCalculator;

    $result = $calculator->calculateFromValues(
        ingredientCostsCents: [2400], // 24,00
        packagingCents: 300,          // 3,00
        energyCents: 300,             // 3,00 -> batch 30,00
        yieldQty: 3,                  // unit 10,00
        salePriceCents: 2500,         // 25,00 -> profit 15,00
        marginPercent: 150,           // suggested 25,00
    );

    expect($result['batch_cost_cents'])->toBe(3000)
        ->and($result['unit_cost_cents'])->toBe(1000)
        ->and($result['profit_cents'])->toBe(1500)
        ->and($result['profit_margin_percent'])->toBe(60)
        ->and($result['suggested_price_cents'])->toBe(2500);
});

test('handles zero sale price without division by zero', function () {
    $calculator = new RecipeCostCalculator;

    $result = $calculator->calculateFromValues(
        ingredientCostsCents: [1000],
        packagingCents: 0,
        energyCents: 0,
        yieldQty: 1,
        salePriceCents: 0,
        marginPercent: 100,
    );

    expect($result['profit_cents'])->toBe(-1000)
        ->and($result['profit_margin_percent'])->toBe(0);
});

test('recipe of 25 reais yielding 2 units costs 12,50 and suggests 25,00 at 100 percent', function () {
    $calculator = new RecipeCostCalculator;

    $one = $calculator->calculateFromValues([2500], 0, 0, 1, 5000, 100);
    $two = $calculator->calculateFromValues([2500], 0, 0, 2, 5000, 100);
    $twelve = $calculator->calculateFromValues([3000], 0, 0, 12, 500, 100);

    expect($one['unit_cost_cents'])->toBe(2500)
        ->and($one['suggested_price_cents'])->toBe(5000)
        ->and($one['markup_percent'])->toBe(100)
        ->and($two['unit_cost_cents'])->toBe(1250)
        ->and($two['suggested_price_cents'])->toBe(2500)
        ->and($two['markup_percent'])->toBe(300)
        ->and($twelve['unit_cost_cents'])->toBe(250)
        ->and($twelve['suggested_price_cents'])->toBe(500)
        ->and($twelve['markup_percent'])->toBe(100);
});
