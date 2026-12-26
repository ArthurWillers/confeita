<?php

use App\Models\BakerySetting;
use App\Models\Ingredient;
use App\Models\IngredientPurchase;
use App\Models\Supplier;
use App\Models\User;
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
