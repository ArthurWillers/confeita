<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $ingredient_id
 * @property int|null $supplier_id
 * @property float $quantity
 * @property int $total_paid_cents
 * @property Carbon $purchased_at
 * @property string|null $notes
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Ingredient $ingredient
 * @property-read Supplier|null $supplier
 */
#[Fillable([
    'ingredient_id',
    'supplier_id',
    'quantity',
    'total_paid_cents',
    'purchased_at',
    'notes',
])]
class IngredientPurchase extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'quantity' => 'float',
            'total_paid_cents' => 'integer',
            'purchased_at' => 'date',
        ];
    }

    /**
     * @return BelongsTo<Ingredient, $this>
     */
    public function ingredient(): BelongsTo
    {
        return $this->belongsTo(Ingredient::class);
    }

    /**
     * @return BelongsTo<Supplier, $this>
     */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /**
     * Price in cents normalized to standard display unit (per 1000g = kg, per 1000ml = L, or per 1 un).
     */
    public function normalizedUnitPriceCents(): int
    {
        if ($this->quantity <= 0 || $this->total_paid_cents <= 0) {
            return 0;
        }

        $unit = $this->ingredient->unit ?? 'un';
        $multiplier = in_array($unit, ['g', 'ml'], true) ? 1000.0 : 1.0;

        return (int) round(($this->total_paid_cents / $this->quantity) * $multiplier);
    }

    public function normalizedUnitLabel(): string
    {
        return match ($this->ingredient->unit ?? 'un') {
            'g' => 'kg',
            'ml' => 'litro',
            default => 'un',
        };
    }
}
