<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $raffle_id
 * @property int $position
 * @property string $description
 * @property int|null $winner_number
 * @property string|null $winner_name
 * @property string|null $winner_phone
 * @property Carbon|null $drawn_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Raffle $raffle
 */
#[Fillable([
    'raffle_id',
    'position',
    'description',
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

    public function formattedWinnerNumber(): string
    {
        if ($this->winner_number === null) {
            return '';
        }

        return str_pad((string) $this->winner_number, 2, '0', STR_PAD_LEFT);
    }
}
