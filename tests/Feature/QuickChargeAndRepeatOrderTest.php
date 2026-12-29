<?php

use App\Enums\DeliveryType;
use App\Enums\OrderStatus;
use App\Models\BakerySetting;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Services\PixPayload;
use App\Services\WhatsAppMessageBuilder;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->user = User::factory()->create();
    BakerySetting::current()->update([
        'bakery_name' => 'Doces da Maria',
        'pix_key' => '+5511999998888',
        'pix_recipient' => 'Maria Silva',
        'pix_city' => 'Sao Paulo',
        'onboarding_completed_at' => now(),
    ]);
    $this->actingAs($this->user);
});

test('dashboard generates one-tap WhatsApp Pix charge links for pending deposit and pending balance', function (): void {
    $customerA = Customer::factory()->create(['name' => 'Ana Sinal', 'phone' => '11988881111']);
    $customerB = Customer::factory()->create(['name' => 'Bia Restante', 'phone' => '11977772222']);

    $depositOrder = Order::factory()->create([
        'customer_id' => $customerA->id,
        'delivery_at' => today()->addDays(2)->setTime(14, 0),
        'status' => OrderStatus::Pending,
        'total_cents' => 10000,
        'deposit_cents' => 5000,
        'deposit_paid_at' => null,
    ]);

    $balanceOrder = Order::factory()->create([
        'customer_id' => $customerB->id,
        'delivery_at' => today()->addDays(1)->setTime(16, 0),
        'status' => OrderStatus::Confirmed,
        'total_cents' => 12000,
        'deposit_cents' => 4000,
        'deposit_paid_at' => now()->subDay(),
        'balance_paid_at' => null,
    ]);

    $builder = app(WhatsAppMessageBuilder::class);
    $pix = app(PixPayload::class);
    $setting = BakerySetting::current();

    $depositUrl = $builder->orderPixChargeUrl($depositOrder, $setting, $pix, isDeposit: true);
    $balanceUrl = $builder->orderPixChargeUrl($balanceOrder, $setting, $pix, isDeposit: false);

    expect($depositUrl)->toStartWith('https://wa.me/5511988881111?text=')
        ->and(rawurldecode($depositUrl))->toContain('sinal é de R$ 50,00')
        ->and(rawurldecode($depositUrl))->toContain('Pix copia e cola:')
        ->and(rawurldecode($depositUrl))->toContain('br.gov.bcb.pix');

    expect($balanceUrl)->toStartWith('https://wa.me/5511977772222?text=')
        ->and(rawurldecode($balanceUrl))->toContain('restante da sua encomenda')
        ->and(rawurldecode($balanceUrl))->toContain('R$ 80,00')
        ->and(rawurldecode($balanceUrl))->toContain('Pix copia e cola:');

    $this->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Cobrar sinal de Ana Sinal no WhatsApp')
        ->assertSee('Cobrar restante de Bia Restante no WhatsApp');
});

test('customer history has repeat order link that pre-fills new order form without altering original', function (): void {
    $customer = Customer::factory()->create(['name' => 'Carla Cliente', 'phone' => '11966663333']);
    $product = Product::factory()->create(['name' => 'Bolo de Cenoura', 'price_cents' => 6500]);

    $original = Order::factory()->create([
        'customer_id' => $customer->id,
        'delivery_at' => today()->subDays(5)->setTime(15, 30),
        'delivery_type' => DeliveryType::Delivery,
        'delivery_address' => 'Rua das Flores, 50',
        'status' => OrderStatus::Delivered,
        'total_cents' => 13000,
        'deposit_cents' => 6500,
        'deposit_paid_at' => now()->subDays(6),
        'notes' => 'Sem nozes',
    ]);

    $original->items()->create([
        'product_id' => $product->id,
        'product_name' => $product->name,
        'unit' => 'un',
        'quantity' => 2,
        'unit_price_cents' => 6500,
        'subtotal_cents' => 13000,
        'notes' => 'Calda extra',
    ]);

    $this->get(route('customers.show', $customer))
        ->assertOk()
        ->assertSeeText('Repetir')
        ->assertSee(route('orders.create', ['repeat' => $original->id]), false);

    Livewire::withQueryParams(['repeat' => $original->id])
        ->test('pages::orders.form')
        ->assertSet('customer_id', (string) $customer->id)
        ->assertSet('delivery_type', DeliveryType::Delivery->value)
        ->assertSet('delivery_address', 'Rua das Flores, 50')
        ->assertSet('deposit_paid', false)
        ->assertSet('status', OrderStatus::Pending->value)
        ->assertSet('notes', 'Sem nozes')
        ->assertSet('items.0.product_name', 'Bolo de Cenoura')
        ->assertSet('items.0.quantity', '2')
        ->call('save')
        ->assertRedirect();

    expect(Order::query()->count())->toBe(2)
        ->and($original->fresh()->status)->toBe(OrderStatus::Delivered);
});

test('quick customer creation inside order form selects the newly created customer', function (): void {
    Livewire::test('pages::orders.form')
        ->set('showNewCustomer', true)
        ->set('new_customer_name', 'Fernanda Rápida')
        ->set('new_customer_phone', '(11) 95555-4444')
        ->call('createQuickCustomer')
        ->assertHasNoErrors()
        ->assertSet('showNewCustomer', false);

    $created = Customer::query()->where('name', 'Fernanda Rápida')->first();
    expect($created)->not->toBeNull()
        ->and($created->phone)->toBe('(11) 95555-4444');
});
