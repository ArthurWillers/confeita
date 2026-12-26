<?php

use App\Models\BakerySetting;
use App\Models\User;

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
