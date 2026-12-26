<?php

use App\Models\BakerySetting;
use App\Models\Ingredient;
use App\Models\Product;
use App\Models\User;
use App\Services\RecipeCostCalculator;
use Livewire\Livewire;

test('ingredient calculates proportional cost by used quantity', function () {
    $ingredient = Ingredient::factory()->create([
        'name' => 'Chocolate 50%',
        'unit' => 'g',
        'package_quantity' => 1000,
        'package_price_cents' => 3000, // R$ 30,00 / 1000g
    ]);

    expect($ingredient->costForQuantity(250))->toBe(750)
        ->and($ingredient->costForQuantity(500))->toBe(1500);
});

test('updating ingredient package price recalculates all recipes using it', function () {
    $user = User::factory()->create();
    BakerySetting::factory()->create(['default_margin_percent' => 100]);

    $ingredient = Ingredient::factory()->create([
        'name' => 'Leite condensado',
        'unit' => 'g',
        'package_quantity' => 395,
        'package_price_cents' => 790, // R$ 7,90 / 395g -> R$ 0,02/g
    ]);

    $this->actingAs($user);

    Livewire::test('pages::products.form')
        ->set('name', 'Brigadeiro gourmet')
        ->set('price', '30,00')
        ->set('yield_quantity', '1')
        ->set('ingredients', [
            ['ingredient_id' => (string) $ingredient->id, 'name' => '', 'used_quantity' => '395', 'quantity_label' => '', 'cost' => ''],
        ])
        ->assertSeeText('Custa R$ 7,90 para fazer')
        ->call('save')
        ->assertRedirect(route('products.index'));

    $product = Product::query()->where('name', 'Brigadeiro gourmet')->firstOrFail();
    $calculator = app(RecipeCostCalculator::class);

    expect($calculator->calculate($product)['unit_cost_cents'])->toBe(790);

    // Preço da embalagem sobe de R$ 7,90 para R$ 11,85
    Livewire::test('pages::ingredients.index')
        ->call('startEdit', $ingredient->id)
        ->set('package_price', '11,85')
        ->call('save')
        ->assertHasNoErrors();

    $product->refresh()->load('ingredients.ingredient');

    expect($calculator->calculate($product)['unit_cost_cents'])->toBe(1185);
});

test('selecting catalog ingredient keeps used_quantity empty and computes proportional cost (farinha R$10/1000g -> 250g = R$2,50)', function () {
    $user = User::factory()->create();
    BakerySetting::factory()->create(['default_margin_percent' => 100]);

    $flour = Ingredient::factory()->create([
        'name' => 'Farinha de trigo',
        'unit' => 'g',
        'package_quantity' => 1000,
        'package_price_cents' => 1000, // R$ 10,00 / 1000g
    ]);

    $this->actingAs($user);

    Livewire::test('pages::products.form')
        ->set('name', 'Bolo simples')
        ->set('price', '20,00')
        ->set('ingredients.0.ingredient_id', (string) $flour->id)
        ->assertSet('ingredients.0.used_quantity', '')
        ->set('ingredients.0.used_quantity', '250')
        ->assertSeeText('R$ 2,50')
        ->assertSeeText('Custa R$ 2,50 para fazer')
        ->call('save')
        ->assertRedirect(route('products.index'));

    $product = Product::query()->where('name', 'Bolo simples')->firstOrFail();
    $calculator = app(RecipeCostCalculator::class);
    expect($calculator->calculate($product)['unit_cost_cents'])->toBe(250);

    // Mudar preço da embalagem para R$ 16,00 recalcula para R$ 4,00
    Livewire::test('pages::ingredients.index')
        ->call('startEdit', $flour->id)
        ->set('package_price', '16,00')
        ->call('save')
        ->assertHasNoErrors();

    $product->refresh()->load('ingredients.ingredient');
    expect($calculator->calculate($product)['unit_cost_cents'])->toBe(400);
});

test('new product recipe starts with first catalog ingredient selected when ingredients exist, or custom otherwise', function () {
    $user = User::factory()->create();
    BakerySetting::factory()->create(['default_margin_percent' => 100]);
    $this->actingAs($user);

    // Sem insumos cadastrados -> nasce em item avulso
    Livewire::test('pages::products.form')
        ->assertSet('ingredients.0.ingredient_id', '');

    // Com insumo cadastrado -> nasce já em insumo cadastrado
    $first = Ingredient::factory()->create(['name' => 'Açúcar refinado', 'unit' => 'g']);
    Ingredient::factory()->create(['name' => 'Farinha de trigo', 'unit' => 'g']);

    Livewire::test('pages::products.form')
        ->assertSet('ingredients.0.ingredient_id', (string) $first->id)
        ->assertSeeText('Quantidade usada (g)');
});
