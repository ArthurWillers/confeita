<?php

namespace App\Models;

use App\Enums\RaffleStatus;
use Database\Factories\RaffleFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $title
 * @property int $ticket_price_cents
 * @property int $total_numbers
 * @property Carbon $draw_date
 * @property RaffleStatus $status
 * @property bool $allow_repeat_winners
 * @property int|null $winner_number
 * @property string|null $winner_name
 * @property string|null $winner_phone
 * @property Carbon|null $drawn_at
 * @property bool $is_demo
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Collection<int, RaffleTicket> $tickets
 * @property-read Collection<int, RafflePrize> $prizes
 */
#[Fillable([
    'title',
    'ticket_price_cents',
    'total_numbers',
    'draw_date',
    'status',
    'allow_repeat_winners',
    'winner_number',
    'winner_name',
    'winner_phone',
    'drawn_at',
    'is_demo',
])]
class Raffle extends Model
{
    /** @use HasFactory<RaffleFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'ticket_price_cents' => 'integer',
            'total_numbers' => 'integer',
            'draw_date' => 'date',
            'status' => RaffleStatus::class,
            'allow_repeat_winners' => 'boolean',
            'winner_number' => 'integer',
            'drawn_at' => 'datetime',
            'is_demo' => 'boolean',
        ];
    }

    /**
     * @return HasMany<RaffleTicket, $this>
     */
    public function tickets(): HasMany
    {
        return $this->hasMany(RaffleTicket::class)->orderBy('number');
    }

    /**
     * @return HasMany<RafflePrize, $this>
     */
    public function prizes(): HasMany
    {
        return $this->hasMany(RafflePrize::class)->orderBy('position');
    }

    public function isDrawn(): bool
    {
        return $this->status === RaffleStatus::Drawn;
    }

    public function totalPrizeCostCents(): int
    {
        if ($this->relationLoaded('prizes')) {
            return (int) $this->prizes->sum('cost_cents');
        }

        return (int) $this->prizes()->sum('cost_cents');
    }
}
