<?php

namespace Database\Factories;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<OrderItem>
 */
class OrderItemFactory extends Factory
{
    public function definition(): array
    {
        return [
            'order_id' => Order::factory(),
            'product_id' => Product::factory(),
            'product_name' => 'Bolo de chocolate',
            'unit' => 'kg',
            'quantity' => 1,
            'unit_price_cents' => 8500,
            'subtotal_cents' => 8500,
            'notes' => null,
        ];
    }
}
