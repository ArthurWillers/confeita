<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $raffle_id
 * @property int|null $product_id
 * @property int $position
 * @property string $prize_type
 * @property string $description
 * @property float $quantity
 * @property int $cost_cents
 * @property int $sale_value_cents
 * @property int|null $winner_number
 * @property string|null $winner_name
 * @property string|null $winner_phone
 * @property Carbon|null $drawn_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Raffle $raffle
 * @property-read Product|null $product
 */
#[Fillable([
    'raffle_id',
    'product_id',
    'position',
    'prize_type',
    'description',
    'quantity',
    'cost_cents',
    'sale_value_cents',
    'winner_number',
    'winner_name',
    'winner_phone',
    'drawn_at',
])]
class RafflePrize extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'quantity' => 'float',
            'cost_cents' => 'integer',
            'sale_value_cents' => 'integer',
            'winner_number' => 'integer',
            'drawn_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Raffle, $this>
     */
    public function raffle(): BelongsTo
    {
        return $this->belongsTo(Raffle::class);
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function formattedWinnerNumber(): string
    {
        if ($this->winner_number === null) {
            return '';
        }

        return str_pad((string) $this->winner_number, 2, '0', STR_PAD_LEFT);
    }
}
