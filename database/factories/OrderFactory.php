<?php

namespace Database\Factories;

use App\Enums\DeliveryType;
use App\Enums\OrderStatus;
use App\Models\Customer;
use App\Models\Order;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Order>
 */
class OrderFactory extends Factory
{
    public function definition(): array
    {
        return [
            'customer_id' => Customer::factory(),
            'delivery_at' => now()->addDay()->setTime(15, 0),
            'delivery_type' => DeliveryType::Pickup,
            'delivery_address' => null,
            'status' => OrderStatus::Confirmed,
            'total_cents' => 12000,
            'deposit_cents' => 6000,
            'deposit_paid_at' => null,
            'notes' => null,
            'is_demo' => false,
        ];
    }
}
