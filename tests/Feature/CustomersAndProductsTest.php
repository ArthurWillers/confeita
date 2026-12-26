<?php

use App\Models\BakerySetting;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Services\DemoDataManager;
use Livewire\Livewire;

beforeEach(function () {
    $this->user = User::factory()->create();
    BakerySetting::factory()->create();
    $this->actingAs($this->user);
});

test('can create, search and edit a customer', function () {
    Livewire::test('pages::customers.index')
        ->set('name', 'Mariana Ferreira')
        ->set('phone', '11987654321')
        ->set('notes', 'Sem lactose')
        ->call('saveCustomer')
        ->assertHasNoErrors();

    $customer = Customer::query()->where('name', 'Mariana Ferreira')->firstOrFail();

    Livewire::test('pages::customers.index')
        ->set('search', 'Mariana')
        ->assertSee('Mariana Ferreira');

    Livewire::test('pages::customers.show', ['customer' => $customer])
        ->set('name', 'Mariana F. Silva')
        ->call('updateCustomer')
        ->assertHasNoErrors();

    expect($customer->fresh()->name)->toBe('Mariana F. Silva');
});

test('can create a product with recipe ingredients and calculate cost', function () {
    Livewire::test('pages::products.form')
        ->set('name', 'Bolo de cenoura')
        ->set('description', 'Com calda de chocolate')
        ->set('price', '60,00')
        ->set('unit', 'un')
        ->set('availability', 'available')
        ->set('min_lead_days', 1)
        ->set('packaging_cost', '4,00')
        ->set('energy_cost', '3,00')
        ->set('yield_quantity', 1)
        ->set('margin_percent', 100)
        ->set('ingredients', [
            ['name' => 'Cenoura e ovos', 'quantity_label' => '1 receita', 'cost' => '8,00'],
            ['name' => 'Calda de chocolate', 'quantity_label' => '1 calda', 'cost' => '10,00'],
        ])
        ->assertSeeText('Custa R$ 25,00 para fazer · você vende por R$ 60,00 · sobra R$ 35,00.')
        ->assertSeeText('Sugerido com +100% em cima do custo: R$ 50,00')
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('products.index'));

    $product = Product::query()->where('name', 'Bolo de cenoura')->with('ingredients')->firstOrFail();

    expect($product->price_cents)->toBe(6000)
        ->and($product->packaging_cost_cents)->toBe(400)
        ->and($product->energy_cost_cents)->toBe(300)
        ->and($product->ingredients)->toHaveCount(2);
});

test('demo data can be seeded and cleared cleanly', function () {
    $realCustomer = Customer::factory()->create(['name' => 'Cliente Real', 'is_demo' => false]);

    $manager = app(DemoDataManager::class);
    $manager->seed();

    expect(Customer::query()->where('is_demo', true)->count())->toBeGreaterThan(0)
        ->and(Product::query()->where('is_demo', true)->count())->toBeGreaterThan(0);

    $manager->clear();

    expect(Customer::query()->where('is_demo', true)->count())->toBe(0)
        ->and(Product::query()->where('is_demo', true)->count())->toBe(0)
        ->and(Customer::query()->whereKey($realCustomer->id)->exists())->toBeTrue();
});

test('changing recipe yield recalculates unit cost and suggested price live', function () {
    $user = User::factory()->create();
    BakerySetting::factory()->create(['default_margin_percent' => 100]);

    $this->actingAs($user);

    Livewire::test('pages::products.form')
        ->set('name', 'Bolo teste')
        ->set('price', '50,00')
        ->set('ingredients', [
            ['name' => 'Base', 'quantity_label' => '1 receita', 'cost' => '25,00'],
        ])
        ->set('yield_quantity', 1)
        ->assertSeeText('Custa R$ 25,00 para fazer')
        ->assertSeeText('R$ 50,00')
        ->set('yield_quantity', '')
        ->set('yield_quantity', '2')
        ->assertSeeText('Custa R$ 12,50 para fazer')
        ->assertSeeText('Receita inteira: R$ 25,00 ÷ 2 unidades = R$ 12,50 por unidade.')
        ->assertSeeText('Sugerido com +100% em cima do custo: R$ 25,00');
});

test('customer history shows item quantities and product list shows cost and profit', function () {
    $user = User::factory()->create();
    BakerySetting::factory()->create();
    $this->actingAs($user);

    $customer = Customer::factory()->create(['name' => 'Cliente Histórico']);
    $product = Product::factory()->create([
        'name' => 'Torta de limão',
        'price_cents' => 8000,
        'packaging_cost_cents' => 500,
        'energy_cost_cents' => 500,
        'yield_quantity' => 1,
    ]);
    $product->ingredients()->create([
        'name' => 'Base e recheio',
        'quantity_label' => '1 un',
        'cost_cents' => 2000, // cost = 30,00, profit = 50,00
    ]);

    $order = Order::factory()->create(['customer_id' => $customer->id, 'total_cents' => 16000]);
    $order->items()->create([
        'product_id' => $product->id,
        'product_name' => $product->name,
        'unit' => 'un',
        'quantity' => 2,
        'unit_price_cents' => 8000,
        'subtotal_cents' => 16000,
    ]);

    $this->get(route('customers.show', $customer))
        ->assertOk()
        ->assertSeeText('2 un Torta de limão');

    $this->get(route('products.index'))
        ->assertOk()
        ->assertSeeText('R$ 80,00')
        ->assertSeeText('R$ 30,00')
        ->assertSeeText('R$ 50,00');
});
