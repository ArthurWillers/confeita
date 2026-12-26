<?php

namespace Database\Factories;

use App\Enums\RaffleStatus;
use App\Models\Raffle;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Raffle>
 */
class RaffleFactory extends Factory
{
    public function definition(): array
    {
        return [
            'title' => 'Pix premiado de R$ 200',
            'ticket_price_cents' => 1000,
            'total_numbers' => 100,
            'draw_date' => now()->addWeek()->toDateString(),
            'status' => RaffleStatus::Open,
            'winner_number' => null,
            'winner_name' => null,
            'winner_phone' => null,
            'drawn_at' => null,
            'is_demo' => false,
        ];
    }
}
