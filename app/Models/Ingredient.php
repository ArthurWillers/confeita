<?php

namespace App\Models;

use App\Support\Money;
use Database\Factories\IngredientFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $name
 * @property string $unit
 * @property float $package_quantity
 * @property int $package_price_cents
 * @property bool $is_demo
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Collection<int, RecipeIngredient> $recipeIngredients
 */
#[Fillable([
    'name',
    'unit',
    'package_quantity',
    'package_price_cents',
    'is_demo',
])]
class Ingredient extends Model
{
    /** @use HasFactory<IngredientFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'package_quantity' => 'float',
            'package_price_cents' => 'integer',
            'is_demo' => 'boolean',
        ];
    }

    /**
     * @return HasMany<RecipeIngredient, $this>
     */
    public function recipeIngredients(): HasMany
    {
        return $this->hasMany(RecipeIngredient::class);
    }

    /**
     * Calculate proportional cost in cents for the given used quantity in the ingredient's unit.
     */
    public function costForQuantity(float $usedQuantity): int
    {
        if ($usedQuantity <= 0 || $this->package_quantity <= 0 || $this->package_price_cents <= 0) {
            return 0;
        }

        return (int) round(($this->package_price_cents / $this->package_quantity) * $usedQuantity);
    }

    public function formattedPackageQuantity(): string
    {
        $qty = $this->package_quantity;
        $formatted = fmod($qty, 1.0) === 0.0
            ? number_format($qty, 0, ',', '.')
            : rtrim(rtrim(number_format($qty, 2, ',', '.'), '0'), ',');

        return $formatted.' '.$this->unit;
    }

    public function packageSummary(): string
    {
        return Money::format($this->package_price_cents).' / '.$this->formattedPackageQuantity();
    }

    /**
     * Sync stored cost_cents on all recipe lines referencing this ingredient.
     */
    public function syncRecipeCosts(): int
    {
        $updated = 0;

        foreach ($this->recipeIngredients()->get() as $line) {
            if ($line->used_quantity === null || $line->used_quantity <= 0) {
                continue;
            }

            $newCost = $this->costForQuantity((float) $line->used_quantity);
            $line->update([
                'name' => $this->name,
                'used_unit' => $this->unit,
                'quantity_label' => self::formatQuantityWithUnit((float) $line->used_quantity, $this->unit),
                'cost_cents' => $newCost,
            ]);
            $updated++;
        }

        return $updated;
    }

    public static function formatQuantityWithUnit(float $quantity, string $unit): string
    {
        $formatted = fmod($quantity, 1.0) === 0.0
            ? number_format($quantity, 0, ',', '.')
            : rtrim(rtrim(number_format($quantity, 2, ',', '.'), '0'), ',');

        return $formatted.' '.$unit;
    }

    /**
     * @return array<string, string>
     */
    public static function unitOptions(): array
    {
        return [
            'g' => 'Gramas (g)',
            'ml' => 'Mililitros (ml)',
            'un' => 'Unidades (un)',
        ];
    }
}
