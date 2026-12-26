<?php

namespace App\Models;

use Database\Factories\RecipeIngredientFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $product_id
 * @property int|null $ingredient_id
 * @property string $name
 * @property string $quantity_label
 * @property float|null $used_quantity
 * @property string|null $used_unit
 * @property int $cost_cents
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Product $product
 * @property-read Ingredient|null $ingredient
 */
#[Fillable(['product_id', 'ingredient_id', 'name', 'quantity_label', 'used_quantity', 'used_unit', 'cost_cents'])]
class RecipeIngredient extends Model
{
    /** @use HasFactory<RecipeIngredientFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'ingredient_id' => 'integer',
            'used_quantity' => 'float',
            'cost_cents' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * @return BelongsTo<Ingredient, $this>
     */
    public function ingredient(): BelongsTo
    {
        return $this->belongsTo(Ingredient::class);
    }

    public function effectiveCostCents(): int
    {
        if ($this->ingredient_id !== null && $this->used_quantity !== null && $this->used_quantity > 0) {
            $ingredient = $this->relationLoaded('ingredient')
                ? $this->ingredient
                : $this->ingredient()->first();

            if ($ingredient !== null) {
                return $ingredient->costForQuantity((float) $this->used_quantity);
            }
        }

        return $this->cost_cents;
    }
}
