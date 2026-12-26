<?php

use App\Enums\OrderStatus;
use App\Models\BakerySetting;
use App\Models\Customer;
use App\Models\Order;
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
