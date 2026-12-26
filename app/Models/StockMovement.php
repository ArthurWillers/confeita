<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $ingredient_id
 * @property int|null $order_id
 * @property string $type
 * @property float $quantity_delta
 * @property string|null $reason
 * @property string|null $notes
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Ingredient $ingredient
 * @property-read Order|null $order
 */
#[Fillable([
    'ingredient_id',
    'order_id',
    'type',
    'quantity_delta',
    'reason',
    'notes',
])]
class StockMovement extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'quantity_delta' => 'float',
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
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * @return array<string, string>
     */
    public static function adjustmentReasons(): array
    {
        return [
            'quebrou' => 'Quebrou / derramou',
            'estragou' => 'Estragou / venceu',
            'uso_externo' => 'Usou fora de pedido',
            'rendeu_menos' => 'Rendeu menos que a ficha',
            'correcao' => 'Acerto de contagem',
        ];
    }
}
