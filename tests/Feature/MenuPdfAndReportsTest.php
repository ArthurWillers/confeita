<?php

use App\Enums\OrderStatus;
use App\Enums\ProductAvailability;
use App\Jobs\GenerateMenuPdf;
use App\Models\BakerySetting;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    $this->user = User::factory()->create();
    BakerySetting::factory()->create(['bakery_name' => 'Doces da Maria']);
    $this->actingAs($this->user);
});

test('generate menu pdf job creates a valid pdf file and marks setting ready', function () {
    Storage::fake('public');

    Product::factory()->create([
        'name' => 'Bolo de cenoura',
        'availability' => ProductAvailability::Available,
        'is_active' => true,
        'price_cents' => 5500,
    ]);
    Product::factory()->create([
        'name' => 'Bolo só encomenda',
        'availability' => ProductAvailability::OrderOnly,
        'is_active' => true,
        'price_cents' => 14000,
    ]);

    (new GenerateMenuPdf)->handle();

    $setting = BakerySetting::current();

    expect($setting->menu_pdf_status)->toBe('ready')
        ->and($setting->menu_pdf_path)->toBe('cardapio.pdf')
        ->and(Storage::disk('public')->exists('cardapio.pdf'))->toBeTrue();

    $bytes = Storage::disk('public')->get('cardapio.pdf');
    expect($bytes)->toStartWith('%PDF');

    $this->get(route('menu.download'))
        ->assertOk();
});

test('reports page ranks customers by value and order count accurately', function () {
    $ana = Customer::factory()->create(['name' => 'Ana Alta']);
    $bia = Customer::factory()->create(['name' => 'Bia Frequente']);

    Order::factory()->create([
        'customer_id' => $ana->id,
        'total_cents' => 50000,
        'deposit_cents' => 10000,
        'deposit_paid_at' => null,
        'status' => OrderStatus::Delivered,
    ]);

    Order::factory()->count(3)->create([
        'customer_id' => $bia->id,
        'total_cents' => 5000,
        'deposit_cents' => 0,
        'status' => OrderStatus::Confirmed,
    ]);

    Livewire::test('pages::reports.index')
        ->assertSee('Ana Alta')
        ->assertSee('R$ 500,00')
        ->assertSee('R$ 100,00')
        ->set('rankBy', 'count')
        ->assertSeeInOrder(['Bia Frequente', 'Ana Alta']);
});

test('bakery settings can be updated', function () {
    Livewire::test('pages::settings.bakery')
        ->set('bakery_name', 'Ateliê Doce Lar')
        ->set('daily_order_limit', 9)
        ->set('default_margin_percent', 120)
        ->set('pix_key', 'atelie@pix.com')
        ->call('save')
        ->assertHasNoErrors();

    $setting = BakerySetting::current();

    expect($setting->bakery_name)->toBe('Ateliê Doce Lar')
        ->and($setting->daily_order_limit)->toBe(9)
        ->and($setting->default_margin_percent)->toBe(120)
        ->and($setting->pix_key)->toBe('atelie@pix.com');
});
