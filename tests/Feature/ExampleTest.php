<?php

use App\Models\BakerySetting;
use App\Models\User;

test('guests visiting home are redirected to login', function () {
    $this->get(route('home'))->assertRedirect(route('login'));
});

test('authenticated users visiting home are redirected to dashboard', function () {
    $user = User::factory()->create();
    BakerySetting::factory()->create();

    $this->actingAs($user)->get(route('home'))->assertRedirect(route('dashboard'));
});
