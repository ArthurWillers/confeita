<?php

namespace Database\Factories;

use App\Models\Product;
use App\Models\RecipeIngredient;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RecipeIngredient>
 */
class RecipeIngredientFactory extends Factory
{
    public function definition(): array
    {
        return [
            'product_id' => Product::factory(),
            'name' => 'Leite condensado',
            'quantity_label' => '1 lata',
            'cost_cents' => 750,
        ];
    }
}
