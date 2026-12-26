<?php

use App\Enums\RaffleTicketStatus;
use App\Models\Customer;
use App\Models\Ingredient;
use App\Models\IngredientPurchase;
use App\Models\Order;
use App\Models\Product;
use App\Models\Raffle;
use App\Models\Supplier;

test('clean-test-data command removes TESTE/QA/demo records and duplicates while preserving real or ambiguous ones', function () {
    $testCustomer = Customer::factory()->create(['name' => 'Cliente TESTE Maria', 'phone' => '11999990001']);
    $realCustomer = Customer::factory()->create(['name' => 'Ana Real', 'phone' => '11988887777']);
    Customer::factory()->create(['name' => 'Ana Real', 'phone' => '11988887777']); // duplicado exato

    Order::factory()->create(['customer_id' => $testCustomer->id]);
    Order::factory()->create(['customer_id' => $realCustomer->id]);

    Product::factory()->create(['name' => 'Bolo QA Chocolate']);
    Product::factory()->create(['name' => 'Torta Morango']);

    $testIng = Ingredient::factory()->create(['name' => 'Farinha Teste QA']);
    $realIng = Ingredient::factory()->create(['name' => 'Chocolate 50%']);
    $testSup = Supplier::query()->create(['name' => 'Mercado QA']);
    IngredientPurchase::query()->create([
        'ingredient_id' => $testIng->id,
        'supplier_id' => $testSup->id,
        'quantity' => 1000,
        'total_paid_cents' => 800,
        'purchased_at' => today(),
    ]);

    Raffle::factory()->create(['title' => 'Rifa TESTE Páscoa']);
    $keptRaffle = Raffle::factory()->create(['title' => 'sim']);
    $testTicket = $keptRaffle->tickets()->create([
        'number' => 4,
        'status' => RaffleTicketStatus::Paid,
        'buyer_name' => 'Cliente TESTE reteste 26/12',
        'buyer_phone' => '11999990002',
        'paid_at' => now(),
    ]);

    $this->artisan('confeita:clean-test-data')
        ->assertSuccessful();

    $testTicket->refresh();

    expect(Customer::query()->pluck('name')->all())->toBe(['Ana Real'])
        ->and(Order::query()->count())->toBe(1)
        ->and(Product::query()->pluck('name')->all())->toBe(['Torta Morango'])
        ->and(Ingredient::query()->pluck('name')->all())->toBe(['Chocolate 50%'])
        ->and(Supplier::query()->count())->toBe(0)
        ->and(IngredientPurchase::query()->count())->toBe(0)
        ->and(Raffle::query()->pluck('title')->all())->toBe(['sim'])
        ->and($testTicket->status)->toBe(RaffleTicketStatus::Available)
        ->and($testTicket->buyer_name)->toBeNull()
        ->and($testTicket->paid_at)->toBeNull();
});
