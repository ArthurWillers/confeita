<?php

use App\Models\BakerySetting;
use App\Models\Customer;
use App\Models\Order;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->user = User::factory()->create();
    BakerySetting::current()->update(['onboarding_completed_at' => now()]);
    $this->actingAs($this->user);
});

test('bakery settings shows and allows demo actions when there is no real data', function (): void {
    Livewire::test('pages::settings.bakery')
        ->assertSee('Carregar dados de exemplo')
        ->call('seedDemo')
        ->assertSet('isDemoSeeded', true)
        ->assertSee('Apagar dados de exemplo')
        ->call('clearDemo')
        ->assertSet('isDemoSeeded', false);

    expect(Customer::query()->where('is_demo', true)->count())->toBe(0)
        ->and(Order::query()->where('is_demo', true)->count())->toBe(0);
});

test('bakery settings hides and blocks seedDemo when real customers or orders exist', function (): void {
    Customer::factory()->create(['is_demo' => false]);

    Livewire::test('pages::settings.bakery')
        ->assertSet('hasRealData', true)
        ->assertDontSee('Carregar dados de exemplo')
        ->call('seedDemo')
        ->assertSet('isDemoSeeded', false);

    expect(Customer::query()->where('is_demo', true)->count())->toBe(0)
        ->and(Order::query()->where('is_demo', true)->count())->toBe(0);
});
