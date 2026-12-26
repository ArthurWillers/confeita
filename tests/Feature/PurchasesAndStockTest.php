<?php

use App\Enums\OrderStatus;
use App\Models\BakerySetting;
use App\Models\Ingredient;
use App\Models\IngredientPurchase;
use App\Models\Order;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\User;
use App\Services\StockService;
use Livewire\Livewire;

beforeEach(function () {
    $this->user = User::factory()->create();
    BakerySetting::factory()->create();
    $this->actingAs($this->user);
});

test('can register ingredient purchase with supplier, increment stock, and filter history by ingredient or supplier', function () {
    $leite = Ingredient::factory()->create([
        'name' => 'Leite condensado',
        'kind' => 'ingredient',
        'unit' => 'g',
        'package_quantity' => 395,
        'package_price_cents' => 790,
        'stock_quantity' => 0,
    ]);
    $caixa = Ingredient::factory()->create([
        'name' => 'Caixa para bolo',
        'kind' => 'packaging',
        'unit' => 'un',
        'package_quantity' => 10,
        'package_price_cents' => 3500,
        'stock_quantity' => 0,
    ]);

    Livewire::test('pages::purchases.index')
        ->set('ingredient_id', (string) $leite->id)
        ->assertSeeText('Quantidade')
        ->assertSeeText('Valor pago')
        ->assertSeeText('Data da compra')
        ->set('quantity', '790')
        ->set('total_paid', '15,00')
        ->set('new_supplier_name', 'Atacadão Centro')
        ->call('savePurchase')
        ->assertHasNoErrors()
        ->assertSeeText('Leite condensado')
        ->assertSeeText('Atacadão Centro')
        ->assertSeeText('R$ 15,00');

    expect((float) $leite->fresh()->stock_quantity)->toBe(790.0);

    $supplier = Supplier::query()->where('name', 'Atacadão Centro')->firstOrFail();

    IngredientPurchase::query()->create([
        'ingredient_id' => $caixa->id,
        'supplier_id' => null,
        'quantity' => 10,
        'total_paid_cents' => 3500,
        'purchased_at' => today(),
    ]);

    Livewire::test('pages::purchases.index')
        ->set('filterIngredient', (string) $leite->id)
        ->assertSeeText('Leite condensado')
        ->assertDontSeeText('Caixa para bolo')
        ->set('filterIngredient', '')
        ->set('filterSupplier', (string) $supplier->id)
        ->assertSeeText('Leite condensado')
        ->assertDontSeeText('Caixa para bolo');
});

test('stock deducts on order production, supports acabou and manual adjustment with reason, and builds weekly shopping list', function () {
    $farinha = Ingredient::factory()->create([
        'name' => 'Farinha Especial',
        'unit' => 'g',
        'package_quantity' => 1000,
        'package_price_cents' => 1000,
        'stock_quantity' => 500,
    ]);

    $product = Product::factory()->create([
        'name' => 'Bolo de Cenoura',
        'yield_quantity' => 1,
        'price_cents' => 5000,
    ]);
    $product->ingredients()->create([
        'ingredient_id' => $farinha->id,
        'name' => $farinha->name,
        'quantity_label' => '300 g',
        'used_quantity' => 300,
        'used_unit' => 'g',
        'cost_cents' => 300,
    ]);

    $order = Order::factory()->create([
        'delivery_at' => today()->addDays(2),
        'status' => OrderStatus::Confirmed,
    ]);
    $order->items()->create([
        'product_id' => $product->id,
        'product_name' => $product->name,
        'unit' => 'un',
        'quantity' => 1,
        'unit_price_cents' => 5000,
        'subtotal_cents' => 5000,
    ]);

    // Avançar para Em preparo dá baixa de 300g (500 -> 200)
    $order->transitionTo(OrderStatus::Preparing);
    expect((float) $farinha->fresh()->stock_quantity)->toBe(200.0);

    // Nova encomenda na semana precisando de 300g (só tem 200g -> falta 100g na lista de compras)
    $order2 = Order::factory()->create([
        'delivery_at' => today()->addDays(3),
        'status' => OrderStatus::Confirmed,
    ]);
    $order2->items()->create([
        'product_id' => $product->id,
        'product_name' => $product->name,
        'unit' => 'un',
        'quantity' => 1,
        'unit_price_cents' => 5000,
        'subtotal_cents' => 5000,
    ]);

    Livewire::test('pages::ingredients.index')
        ->assertSeeText('Lista de compras')
        ->assertSeeText('Comprar 100 g')
        ->call('openShoppingListModal')
        ->assertSet('showShoppingModal', true)
        ->assertSee('https://wa.me/?text=')
        ->assertSee('Farinha Especial')
        ->call('openAdjustModal', $farinha->id)
        ->set('adjust_quantity', '120')
        ->set('adjust_reason', 'estragou')
        ->call('saveAdjustment')
        ->assertHasNoErrors();

    expect((float) $farinha->fresh()->stock_quantity)->toBe(120.0);

    Livewire::test('pages::ingredients.index')
        ->call('markOutOfStock', $farinha->id);

    expect((float) $farinha->fresh()->stock_quantity)->toBe(0.0);
});

test('price analyzer compares suppliers per kg/liter/unit, tracks variation, and highlights cheapest place', function () {
    $leite = Ingredient::factory()->create([
        'name' => 'Leite condensado',
        'unit' => 'un',
        'package_quantity' => 1,
        'package_price_cents' => 800,
    ]);

    $mercadoA = Supplier::query()->create(['name' => 'Mercado Barato']);
    $mercadoB = Supplier::query()->create(['name' => 'Mercado Caro']);

    IngredientPurchase::query()->create([
        'ingredient_id' => $leite->id,
        'supplier_id' => $mercadoA->id,
        'quantity' => 10,
        'total_paid_cents' => 6000, // R$ 6,00 / un
        'purchased_at' => today()->subDays(10),
    ]);

    IngredientPurchase::query()->create([
        'ingredient_id' => $leite->id,
        'supplier_id' => $mercadoB->id,
        'quantity' => 5,
        'total_paid_cents' => 4500, // R$ 9,00 / un (+50%)
        'purchased_at' => today(),
    ]);

    Livewire::test('pages::purchases.index')
        ->assertSeeText('Onde é mais barato')
        ->assertSeeText('Leite condensado mais barato em Mercado Barato: R$ 6,00 por un')
        ->assertSeeText('+50%');
});

test('acabou requires confirmation, allows undo restoring exact quantity, and does not trigger false low-stock alert', function () {
    $acucar = Ingredient::factory()->create([
        'name' => 'Açúcar refinado',
        'unit' => 'g',
        'package_quantity' => 1000,
        'package_price_cents' => 600,
        'stock_quantity' => 2750,
    ]);

    $component = Livewire::test('pages::ingredients.index')
        ->call('requestOutOfStock', $acucar->id)
        ->assertSet('showOutOfStockModal', true);

    // Ainda não zerou antes de confirmar
    expect((float) $acucar->fresh()->stock_quantity)->toBe(2750.0);

    $component->call('confirmOutOfStock')
        ->assertSet('showOutOfStockModal', false)
        ->assertSeeText('Desfazer');

    expect((float) $acucar->fresh()->stock_quantity)->toBe(0.0);

    $component->call('undoOutOfStock');

    expect((float) $acucar->fresh()->stock_quantity)->toBe(2750.0);

    // 2.750g cheio não pode aparecer como "acabando" por causa do out_of_stock desfeito
    $alerts = app(StockService::class)->lowStockAlerts();
    expect($alerts->pluck('ingredient.id')->all())->not->toContain($acucar->id);
});

test('zero stock or below min_stock_quantity alerts even without recipes or orders, on ingredients page and dashboard', function () {
    $leite = Ingredient::factory()->create([
        'name' => 'Leite Integral',
        'unit' => 'ml',
        'stock_quantity' => 0,
        'min_stock_quantity' => null,
    ]);

    $cacau = Ingredient::factory()->create([
        'name' => 'Cacau em Pó',
        'unit' => 'g',
        'stock_quantity' => 400,
        'min_stock_quantity' => 500,
    ]);

    $alerts = app(StockService::class)->lowStockAlerts()->keyBy(fn (array $a): int => $a['ingredient']->id);

    expect($alerts->has($leite->id))->toBeTrue()
        ->and($alerts->get($leite->id)['status'])->toBe('acabou')
        ->and($alerts->has($cacau->id))->toBeTrue()
        ->and($alerts->get($cacau->id)['status'])->toBe('acabando');

    Livewire::test('pages::ingredients.index')
        ->assertSeeText('Leite Integral')
        ->assertSeeText('Acabou')
        ->assertSeeText('Cacau em Pó')
        ->assertSeeText('Acabando');

    $this->get(route('dashboard'))
        ->assertOk()
        ->assertSeeText('Estoque precisando de atenção')
        ->assertSeeText('Leite Integral')
        ->assertSeeText('Cacau em Pó');
});
