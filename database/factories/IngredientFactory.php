<?php

namespace Database\Factories;

use App\Models\Ingredient;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Ingredient>
 */
class IngredientFactory extends Factory
{
    protected $model = Ingredient::class;

    public function definition(): array
    {
        return [
            'name' => fake()->randomElement(['Leite condensado', 'Creme de leite', 'Chocolate em pó', 'Farinha de trigo', 'Açúcar refinado']),
            'unit' => 'g',
            'package_quantity' => 1000,
            'package_price_cents' => 1200,
            'is_demo' => false,
        ];
    }
}
