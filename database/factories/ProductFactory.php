<?php

namespace Database\Factories;

use App\Enums\ProductAvailability;
use App\Enums\ProductUnit;
use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Product>
 */
class ProductFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => 'Bolo de chocolate',
            'description' => 'Massa fofinha com recheio de brigadeiro.',
            'photo_path' => null,
            'price_cents' => 8500,
            'unit' => ProductUnit::Quilo,
            'availability' => ProductAvailability::Available,
            'min_lead_days' => 2,
            'packaging_cost_cents' => 450,
            'energy_cost_cents' => 300,
            'yield_quantity' => 1,
            'is_active' => true,
            'is_demo' => false,
        ];
    }
}
