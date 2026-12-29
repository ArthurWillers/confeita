<?php

use App\Models\BakerySetting;
use App\Models\User;
use App\Support\AppVersion;

test('bakery settings displays current app version footer', function (): void {
    $user = User::factory()->create();
    BakerySetting::current()->update(['onboarding_completed_at' => now()]);

    $this->actingAs($user)
        ->get(route('bakery.settings'))
        ->assertOk()
        ->assertSeeText('Versão do Confeita: '.AppVersion::label());
});

test('versioned service worker uses app version in CACHE_NAME and disables http caching', function (): void {
    $response = $this->get(route('pwa.sw'));

    $response->assertOk()
        ->assertHeader('Content-Type', 'application/javascript; charset=utf-8')
        ->assertHeader('Service-Worker-Allowed', '/')
        ->assertSee("const CACHE_NAME = '".AppVersion::cacheKey()."';", false)
        ->assertSee('caches.delete(key)', false);

    expect((string) $response->headers->get('Cache-Control'))->toContain('no-cache');
});
