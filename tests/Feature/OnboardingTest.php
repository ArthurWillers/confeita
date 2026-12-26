<?php

use App\Models\BakerySetting;
use App\Models\User;
use Livewire\Livewire;

test('user with pending onboarding is redirected to onboarding', function () {
    $user = User::factory()->create();
    BakerySetting::factory()->pendingOnboarding()->create();

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertRedirect(route('onboarding'));
});

test('user can complete the guided onboarding', function () {
    $user = User::factory()->create();
    BakerySetting::factory()->pendingOnboarding()->create();

    $this->actingAs($user);

    Livewire::test('pages::onboarding')
        ->set('bakery_name', 'Bolos da Ana')
        ->call('nextStep')
        ->assertSet('step', 2)
        ->set('owner_name', 'Ana')
        ->call('nextStep')
        ->assertSet('step', 3)
        ->set('whatsapp', '11988887777')
        ->call('nextStep')
        ->assertSet('step', 4)
        ->set('pix_key', '11988887777')
        ->call('nextStep')
        ->assertSet('step', 5)
        ->call('toggleCategory', 'salgados')
        ->call('nextStep')
        ->assertSet('step', 6)
        ->set('daily_order_limit', 8)
        ->call('nextStep')
        ->assertSet('step', 7)
        ->call('finish', true)
        ->assertRedirect(route('dashboard'));

    $setting = BakerySetting::current();

    expect($setting->bakery_name)->toBe('Bolos da Ana')
        ->and($setting->owner_name)->toBe('Ana')
        ->and($setting->daily_order_limit)->toBe(8)
        ->and($setting->is_demo_seeded)->toBeTrue()
        ->and($setting->onboarding_completed_at)->not->toBeNull();
});

test('user can skip onboarding', function () {
    $user = User::factory()->create();
    BakerySetting::factory()->pendingOnboarding()->create();

    $this->actingAs($user);

    Livewire::test('pages::onboarding')
        ->call('skip')
        ->assertRedirect(route('dashboard'));

    expect(BakerySetting::current()->onboarding_completed_at)->not->toBeNull();
});

test('public registration route is disabled for single user mode', function () {
    $this->get('/register')->assertNotFound();
});
