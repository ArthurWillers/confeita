<?php

namespace App\Models;

use App\Enums\RaffleTicketStatus;
use Database\Factories\RaffleTicketFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $raffle_id
 * @property int $number
 * @property RaffleTicketStatus $status
 * @property int|null $customer_id
 * @property string|null $buyer_name
 * @property string|null $buyer_phone
 * @property Carbon|null $reserved_at
 * @property Carbon|null $paid_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Raffle $raffle
 */
#[Fillable([
    'raffle_id',
    'number',
    'status',
    'customer_id',
    'buyer_name',
    'buyer_phone',
    'reserved_at',
    'paid_at',
])]
class RaffleTicket extends Model
{
    /** @use HasFactory<RaffleTicketFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'number' => 'integer',
            'status' => RaffleTicketStatus::class,
            'reserved_at' => 'datetime',
            'paid_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Raffle, $this>
     */
    public function raffle(): BelongsTo
    {
        return $this->belongsTo(Raffle::class);
    }

    public function formattedNumber(): string
    {
        return str_pad((string) $this->number, 2, '0', STR_PAD_LEFT);
    }
}
