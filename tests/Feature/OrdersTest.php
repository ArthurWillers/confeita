<?php

use App\Enums\OrderStatus;
use App\Models\BakerySetting;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Services\OrderCapacityChecker;
use App\Services\WhatsAppMessageBuilder;
use Livewire\Livewire;

beforeEach(function () {
    $this->user = User::factory()->create();
    BakerySetting::factory()->create(['daily_order_limit' => 2, 'pix_key' => '+5511999998888', 'pix_city' => 'São Paulo']);
    $this->actingAs($this->user);
});

test('can create an order with items and toggle deposit and status', function () {
    $customer = Customer::factory()->create(['name' => 'Ana Silva', 'phone' => '11988887777']);
    $product = Product::factory()->create(['name' => 'Bolo de chocolate', 'price_cents' => 8000, 'unit' => 'kg']);

    Livewire::test('pages::orders.form')
        ->set('customer_id', (string) $customer->id)
        ->set('delivery_date', today()->addDay()->format('Y-m-d'))
        ->set('delivery_time', '15:30')
        ->set('items', [
            [
                'product_id' => (string) $product->id,
                'product_name' => $product->name,
                'unit' => 'kg',
                'quantity' => '1,5',
                'unit_price' => '80,00',
                'notes' => 'Escrever Parabéns',
            ],
        ])
        ->set('deposit', '60,00')
        ->call('save')
        ->assertHasNoErrors();

    $order = Order::query()->with('items')->firstOrFail();

    expect($order->total_cents)->toBe(12000)
        ->and($order->deposit_cents)->toBe(6000)
        ->and($order->status)->toBe(OrderStatus::Pending)
        ->and($order->items->first()->notes)->toBe('Escrever Parabéns');

    Livewire::test('pages::orders.show', ['order' => $order])
        ->assertSee('Cobrar no Pix')
        ->assertSee('Confirmar pedido')
        ->call('toggleDepositPaid');

    $order->refresh();

    // Marking deposit paid automatically advances Pending -> Confirmed
    expect($order->isDepositPaid())->toBeTrue()
        ->and($order->status)->toBe(OrderStatus::Confirmed);

    Livewire::test('pages::orders.show', ['order' => $order])
        ->call('advanceStatus');
    expect($order->fresh()->status)->toBe(OrderStatus::Preparing);

    Livewire::test('pages::orders.show', ['order' => $order])
        ->call('advanceStatus');
    expect($order->fresh()->status)->toBe(OrderStatus::Ready);

    Livewire::test('pages::orders.show', ['order' => $order])
        ->call('advanceStatus');
    expect($order->fresh()->status)->toBe(OrderStatus::Delivered);
});

test('daily capacity checker ignores cancelled orders and flags full day', function () {
    $date = today()->addDays(2);
    $checker = new OrderCapacityChecker;

    Order::factory()->create(['delivery_at' => $date, 'status' => OrderStatus::Confirmed]);
    Order::factory()->create(['delivery_at' => $date, 'status' => OrderStatus::Cancelled]);

    expect($checker->check($date)['count'])->toBe(1)
        ->and($checker->check($date)['is_full'])->toBeFalse();

    Order::factory()->create(['delivery_at' => $date, 'status' => OrderStatus::Pending]);

    expect($checker->check($date)['count'])->toBe(2)
        ->and($checker->check($date)['is_full'])->toBeTrue();
});

test('order show defaults pix target to remaining balance when deposit is already paid', function () {
    $order = Order::factory()->create([
        'total_cents' => 17000,
        'deposit_cents' => 8500,
        'deposit_paid_at' => now(),
    ]);

    Livewire::test('pages::orders.show', ['order' => $order])
        ->assertSet('pixTarget', 'total')
        ->call('toggleDepositPaid')
        ->assertSet('pixTarget', 'deposit');
});

test('whatsapp builder normalizes brazilian phone and includes pix code', function () {
    $order = Order::factory()->create(['deposit_cents' => 5000]);
    $builder = new WhatsAppMessageBuilder;
    $msg = $builder->orderDepositRequest($order, '000201PIXCODE');
    $url = $builder->url('11999998888', $msg);

    expect($url)->toStartWith('https://wa.me/5511999998888?text=')
        ->and(urldecode($url))->toContain('R$ 50,00')
        ->and(urldecode($url))->toContain('000201PIXCODE');
});

test('orders calendar shows day capacity, non-working days, and allows switching to list view', function () {
    $targetDay = today()->addDays(2);
    $customer = Customer::factory()->create(['name' => 'Lucas Calendário']);
    Order::factory()->create([
        'customer_id' => $customer->id,
        'delivery_at' => $targetDay->copy()->setTime(14, 0),
        'status' => OrderStatus::Confirmed,
    ]);

    Livewire::test('pages::orders.index')
        ->assertSet('viewMode', 'calendar')
        ->call('selectDay', $targetDay->format('Y-m-d'))
        ->assertSeeText('Lucas Calendário')
        ->assertSeeText('1/2')
        ->set('calendarScale', 'week')
        ->assertSeeText('Semana')
        ->set('viewMode', 'list')
        ->assertSeeText('Lucas Calendário');
});

test('cancelling an order via confirmation modal hides billing, pix and whatsapp messages', function () {
    $order = Order::factory()->create([
        'total_cents' => 15000,
        'deposit_cents' => 5000,
        'status' => OrderStatus::Confirmed,
    ]);

    Livewire::test('pages::orders.show', ['order' => $order])
        ->assertSeeText('Falta receber')
        ->assertSeeText('Cobrar no Pix')
        ->assertSeeText('Cobrar sinal com Pix')
        ->call('openCancelModal')
        ->assertSet('showCancelModal', true)
        ->call('cancelOrder')
        ->assertSet('showCancelModal', false)
        ->assertSeeText('Esta encomenda foi cancelada.')
        ->assertDontSeeText('Falta receber')
        ->assertDontSeeText('Cobrar no Pix')
        ->assertDontSeeText('Cobrar sinal com Pix')
        ->assertDontSeeText('Cancelar encomenda');

    $order->refresh();

    expect($order->status)->toBe(OrderStatus::Cancelled)
        ->and($order->remainingCents())->toBe(0);
});
