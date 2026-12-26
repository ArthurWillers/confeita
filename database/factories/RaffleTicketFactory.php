<?php

namespace Database\Factories;

use App\Enums\RaffleTicketStatus;
use App\Models\Raffle;
use App\Models\RaffleTicket;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RaffleTicket>
 */
class RaffleTicketFactory extends Factory
{
    public function definition(): array
    {
        return [
            'raffle_id' => Raffle::factory(),
            'number' => 1,
            'status' => RaffleTicketStatus::Available,
            'customer_id' => null,
            'buyer_name' => null,
            'buyer_phone' => null,
            'reserved_at' => null,
            'paid_at' => null,
        ];
    }
}
