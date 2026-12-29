<?php

use App\Enums\OrderStatus;
use App\Models\BakerySetting;
use App\Models\Customer;
use App\Models\Ingredient;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Services\RaffleService;

test('guests are redirected to the login page', function () {
    $response = $this->get(route('dashboard'));
    $response->assertRedirect(route('login'));
});

test('authenticated users can visit the dashboard', function () {
    $user = User::factory()->create();
    BakerySetting::factory()->create();
    $this->actingAs($user);

    $response = $this->get(route('dashboard'));
    $response->assertOk();
});

test('authenticated users can navigate all main tabs', function () {
    $user = User::factory()->create();
    BakerySetting::factory()->create();
    $this->actingAs($user);

    $this->get(route('orders.index'))->assertOk();
    $this->get(route('customers.index'))->assertOk();
    $this->get(route('raffles.index'))->assertOk();
    $this->get(route('more'))->assertOk();
});

test('dashboard shows today, tomorrow, pending deposits, pending balance, open raffle and month sales', function () {
    $user = User::factory()->create();
    BakerySetting::factory()->create(['owner_name' => 'joão', 'daily_order_limit' => 5]);
    $this->actingAs($user);

    $todayCustomer = Customer::factory()->create(['name' => 'Cliente Hoje']);
    $tomorrowCustomer = Customer::factory()->create(['name' => 'Cliente Amanhã']);

    Order::factory()->create([
        'customer_id' => $todayCustomer->id,
        'delivery_at' => today()->setTime(15, 0),
        'status' => OrderStatus::Confirmed,
        'total_cents' => 10000,
        'deposit_cents' => 4000,
        'deposit_paid_at' => now(),
    ]);

    Order::factory()->create([
        'customer_id' => $tomorrowCustomer->id,
        'delivery_at' => today()->addDay()->setTime(10, 0),
        'status' => OrderStatus::Pending,
        'total_cents' => 8000,
        'deposit_cents' => 3000,
        'deposit_paid_at' => null,
    ]);

    $raffleService = new RaffleService;
    $raffle = $raffleService->createRaffle('Rifa do Mês', 1000, 10, today()->addWeek()->toDateString());
    $raffleService->reserveTickets($raffle, [1, 2], 'Pagador', '11999990000', markPaid: true);

    $expectedMonthSales = today()->addDay()->isSameMonth(today()) ? 'R$ 200,00' : 'R$ 120,00';

    $this->get(route('dashboard'))
        ->assertOk()
        ->assertSeeText('Olá, João')
        ->assertSeeText('1 de 5 encomendas de hoje')
        ->assertSeeText('Cliente Hoje')
        ->assertSeeText('Cliente Amanhã')
        ->assertSeeText('Falta pagar sinal')
        ->assertSeeText('Falta pagar restante')
        ->assertSeeText('Rifa do Mês')
        ->assertSeeText($expectedMonthSales); // active non-cancelled orders in month + paid raffle tickets
});

test('dashboard and more screens display pwa install prompt with android and iphone instructions', function () {
    $user = User::factory()->create();
    BakerySetting::factory()->create();
    $this->actingAs($user);

    $this->get(route('dashboard'))
        ->assertOk()
        ->assertSeeText('Instalar app no celular')
        ->assertSeeText('Android (Chrome)')
        ->assertSeeText('iPhone (Safari)')
        ->assertSee('display-mode: standalone');

    $this->get(route('more'))
        ->assertOk()
        ->assertSeeText('Instalar app no celular')
        ->assertSeeText('Android (Chrome)')
        ->assertSeeText('iPhone (Safari)');
});

test('dashboard aggregates today and tomorrow production for confirmed/preparing orders and flags missing ingredients', function () {
    $user = User::factory()->create();
    BakerySetting::factory()->create();
    $this->actingAs($user);

    $customer = Customer::factory()->create();
    $chocolate = Ingredient::factory()->create([
        'name' => 'Chocolate 50%',
        'unit' => 'g',
        'stock_quantity' => 300,
    ]);
    $sugar = Ingredient::factory()->create([
        'name' => 'Açúcar refinado',
        'unit' => 'g',
        'stock_quantity' => 5000,
    ]);

    $cake = Product::factory()->create(['name' => 'Bolo Trufado', 'yield_quantity' => 1]);
    $cake->ingredients()->create([
        'ingredient_id' => $chocolate->id,
        'name' => $chocolate->name,
        'quantity_label' => '200 g',
        'used_quantity' => 200,
        'cost_cents' => 800,
    ]);
    $cake->ingredients()->create([
        'ingredient_id' => $sugar->id,
        'name' => $sugar->name,
        'quantity_label' => '150 g',
        'used_quantity' => 150,
        'cost_cents' => 200,
    ]);

    $orderToday = Order::factory()->create([
        'customer_id' => $customer->id,
        'delivery_at' => today()->setTime(14, 0),
        'status' => OrderStatus::Confirmed,
    ]);
    $orderToday->items()->create([
        'product_id' => $cake->id,
        'product_name' => $cake->name,
        'unit' => 'kg',
        'quantity' => 2,
        'unit_price_cents' => 9000,
        'subtotal_cents' => 18000,
    ]);

    $orderTomorrow = Order::factory()->create([
        'customer_id' => $customer->id,
        'delivery_at' => today()->addDay()->setTime(10, 0),
        'status' => OrderStatus::Preparing,
    ]);
    $orderTomorrow->items()->create([
        'product_id' => $cake->id,
        'product_name' => $cake->name,
        'unit' => 'kg',
        'quantity' => 1,
        'unit_price_cents' => 9000,
        'subtotal_cents' => 9000,
    ]);

    // Pedido apenas "Pedido" (não confirmado) não deve entrar na produção
    $pendingOrder = Order::factory()->create([
        'customer_id' => $customer->id,
        'delivery_at' => today()->setTime(18, 0),
        'status' => OrderStatus::Pending,
    ]);
    $pendingOrder->items()->create([
        'product_id' => $cake->id,
        'product_name' => $cake->name,
        'unit' => 'kg',
        'quantity' => 5,
        'unit_price_cents' => 9000,
        'subtotal_cents' => 45000,
    ]);

    // Total esperado: 3 kg de Bolo Trufado (2 encomendas); Chocolate 50%: precisa 600 g, tem 300 g, falta 300 g
    $this->get(route('dashboard'))
        ->assertOk()
        ->assertSeeText('Produção de hoje e amanhã')
        ->assertSeeText('Bolo Trufado')
        ->assertSeeText('3 kg')
        ->assertSeeText('2 encomendas')
        ->assertSeeText('Insumos faltando para esta produção')
        ->assertSeeText('Chocolate 50%:')
        ->assertSeeText('falta 300 g')
        ->assertDontSeeText('Açúcar refinado:');
});
