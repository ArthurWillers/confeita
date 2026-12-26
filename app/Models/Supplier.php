<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $name
 * @property string|null $notes
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Collection<int, IngredientPurchase> $purchases
 */
#[Fillable([
    'name',
    'notes',
])]
class Supplier extends Model
{
    /**
     * @return HasMany<IngredientPurchase, $this>
     */
    public function purchases(): HasMany
    {
        return $this->hasMany(IngredientPurchase::class)->latest('purchased_at');
    }
}
