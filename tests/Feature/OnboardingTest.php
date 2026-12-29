<?php

use App\Models\BakerySetting;
use App\Models\Customer;
use App\Models\Ingredient;
use App\Models\Order;
use App\Models\Product;
use App\Models\Raffle;
use App\Models\User;
use App\Services\DemoDataManager;
use Livewire\Livewire;

test('user with pending onboarding is redirected to onboarding', function () {
    $user = User::factory()->create();
    BakerySetting::factory()->pendingOnboarding()->create();

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertRedirect(route('onboarding'));
});

test('user can complete the one-question-per-screen guided onboarding', function () {
    $user = User::factory()->create();
    BakerySetting::factory()->pendingOnboarding()->create();

    $this->actingAs($user);

    Livewire::test('pages::onboarding')
        ->set('bakery_name', 'Bolos da Ana')
        ->call('nextStep')
        ->set('owner_name', 'Ana')
        ->call('nextStep')
        ->set('whatsapp', '11988887777')
        ->call('nextStep')
        ->set('pix_key', '+5511988887777')
        ->call('nextStep')
        ->set('pix_recipient', 'Ana Silva')
        ->call('nextStep')
        ->set('pix_city', 'São Paulo')
        ->call('nextStep')
        ->call('toggleCategory', 'salgados')
        ->call('nextStep')
        ->call('nextStep')
        ->set('daily_order_limit', 8)
        ->call('nextStep')
        ->call('finish', true)
        ->assertRedirect(route('dashboard'));

    $setting = BakerySetting::current();

    expect($setting->bakery_name)->toBe('Bolos da Ana')
        ->and($setting->owner_name)->toBe('Ana')
        ->and($setting->pix_recipient)->toBe('Ana Silva')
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

test('first access without any user redirects directly to onboarding, preserves values on back, and skips pix detail steps when empty', function () {
    $this->get(route('home'))
        ->assertRedirect(route('onboarding'));

    $this->get(route('login'))
        ->assertRedirect(route('onboarding'));

    $component = Livewire::test('pages::onboarding')
        ->assertSet('needsAccount', true)
        ->assertSeeText('Como você quer ser chamado?')
        ->set('owner_name', 'João')
        ->call('nextStep')
        ->assertSeeText('Qual é o seu e-mail de acesso?')
        ->set('email', 'joao@confeita.local')
        ->call('previousStep')
        ->assertSet('owner_name', 'João')
        ->call('nextStep')
        ->assertSet('email', 'joao@confeita.local')
        ->call('nextStep')
        ->set('password', 'senha12345')
        ->set('password_confirmation', 'senha12345')
        ->call('nextStep')
        ->assertSeeText('Qual é o nome da sua confeitaria?')
        ->set('bakery_name', 'Doces do João')
        ->call('nextStep')
        ->call('nextStep')
        ->assertSeeText('Qual é a sua chave Pix?')
        ->call('nextStep')
        ->assertSeeText('O que você vende?') // Pulou recebedor e cidade
        ->call('nextStep')
        ->call('nextStep')
        ->call('nextStep')
        ->call('finish', false)
        ->assertRedirect(route('dashboard'));

    expect(User::query()->where('email', 'joao@confeita.local')->exists())->toBeTrue()
        ->and(BakerySetting::current()->bakery_name)->toBe('Doces do João')
        ->and(BakerySetting::current()->onboarding_completed_at)->not->toBeNull();
});

test('bakery name set during onboarding persists across dashboard, sidebar, menu, settings and pdf', function () {
    Livewire::test('pages::onboarding')
        ->assertSet('needsAccount', true)
        ->set('owner_name', 'Clara')
        ->call('nextStep')
        ->set('email', 'clara@confeita.local')
        ->call('nextStep')
        ->set('password', 'senha12345')
        ->set('password_confirmation', 'senha12345')
        ->call('nextStep')
        ->set('bakery_name', 'Doces da Clara')
        ->call('nextStep')
        ->call('nextStep')
        ->call('nextStep')
        ->call('nextStep')
        ->call('nextStep')
        ->call('nextStep')
        ->call('finish', false)
        ->assertRedirect(route('dashboard'));

    $setting = BakerySetting::current();
    expect($setting->bakery_name)->toBe('Doces da Clara');

    $this->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Doces da Clara')
        ->assertDontSee('Minha Confeitaria');

    $this->get(route('menu.index'))
        ->assertOk()
        ->assertSee('Doces da Clara')
        ->assertDontSee('Minha Confeitaria');

    $this->get(route('bakery.settings'))
        ->assertOk()
        ->assertSee('Doces da Clara')
        ->assertDontSee('Minha Confeitaria');

    $pdfHtml = view('pdf.menu', [
        'setting' => $setting,
        'products' => collect(),
        'groupedProducts' => collect(),
        'generatedAt' => '26/12/2026 às 19:00',
    ])->render();

    expect($pdfHtml)->toContain('Doces da Clara')
        ->and($pdfHtml)->not->toContain('Minha Confeitaria');
});

test('starting onboarding empty clears any previous demo data and shows zero sales', function () {
    app(DemoDataManager::class)->seed();

    expect(Order::query()->count())->toBeGreaterThan(0)
        ->and(Raffle::query()->count())->toBeGreaterThan(0);

    Livewire::test('pages::onboarding')
        ->assertSet('needsAccount', true)
        ->set('owner_name', 'Lucas')
        ->call('nextStep')
        ->set('email', 'lucas@confeita.local')
        ->call('nextStep')
        ->set('password', 'senha12345')
        ->set('password_confirmation', 'senha12345')
        ->call('nextStep')
        ->set('bakery_name', 'Bolos do Lucas')
        ->call('nextStep')
        ->call('nextStep')
        ->call('nextStep')
        ->call('nextStep')
        ->call('nextStep')
        ->call('nextStep')
        ->call('finish', false)
        ->assertRedirect(route('dashboard'));

    expect(Order::query()->count())->toBe(0)
        ->and(Raffle::query()->count())->toBe(0);

    $this->get(route('dashboard'))
        ->assertOk()
        ->assertSee('R$ 0,00');

    $this->get(route('reports.index'))
        ->assertOk()
        ->assertSee('R$ 0,00');
});

test('guest cannot access onboarding once an account already exists', function () {
    User::factory()->create();

    $this->get(route('onboarding'))
        ->assertRedirect(route('login'));
});

test('public registration route is disabled for single user mode', function () {
    $this->get('/register')->assertNotFound();
});

test('pwa manifest, service worker and icons are valid and installable', function () {
    $manifestPath = public_path('manifest.webmanifest');
    expect(file_exists($manifestPath))->toBeTrue()
        ->and(file_exists(public_path('sw.js')))->toBeTrue()
        ->and(file_exists(public_path('icons/icon-192.png')))->toBeTrue()
        ->and(file_exists(public_path('icons/icon-512.png')))->toBeTrue()
        ->and(file_exists(public_path('apple-touch-icon.png')))->toBeTrue();

    $manifest = json_decode((string) file_get_contents($manifestPath), true);
    expect($manifest['name'])->toBe('Confeita')
        ->and($manifest['display'])->toBe('standalone')
        ->and($manifest['lang'])->toBe('pt-BR')
        ->and($manifest['start_url'])->toBe('/inicio')
        ->and($manifest['theme_color'])->toBe('#9F2D45');
});

test('starting initial onboarding empty also clears preexisting non-demo records', function () {
    $user = User::factory()->create();
    BakerySetting::factory()->pendingOnboarding()->create();

    $customer = Customer::factory()->create(['is_demo' => false]);
    Product::factory()->create(['is_demo' => false]);
    Ingredient::factory()->create(['is_demo' => false]);
    Order::factory()->create(['customer_id' => $customer->id, 'is_demo' => false]);
    Raffle::factory()->create(['is_demo' => false]);

    $this->actingAs($user);

    Livewire::test('pages::onboarding')
        ->set('bakery_name', 'Bolos Limpos')
        ->call('finish', false)
        ->assertRedirect(route('dashboard'));

    expect(Customer::query()->count())->toBe(0)
        ->and(Product::query()->count())->toBe(0)
        ->and(Ingredient::query()->count())->toBe(0)
        ->and(Order::query()->count())->toBe(0)
        ->and(Raffle::query()->count())->toBe(0);
});

test('skipping initial onboarding also clears preexisting demo and non-demo records', function () {
    $user = User::factory()->create();
    BakerySetting::factory()->pendingOnboarding()->create();

    $customer = Customer::factory()->create(['is_demo' => false]);
    Order::factory()->create(['customer_id' => $customer->id, 'is_demo' => false]);
    app(DemoDataManager::class)->seed();

    $this->actingAs($user);

    Livewire::test('pages::onboarding')
        ->call('skip')
        ->assertRedirect(route('dashboard'));

    expect(Customer::query()->count())->toBe(0)
        ->and(Order::query()->count())->toBe(0)
        ->and(Product::query()->count())->toBe(0)
        ->and(Raffle::query()->count())->toBe(0)
        ->and(BakerySetting::current()->onboarding_completed_at)->not->toBeNull();
});

test('onboarding never wipes real data once onboarding was already completed', function () {
    $user = User::factory()->create();
    BakerySetting::current()->update(['onboarding_completed_at' => now()]);

    $customer = Customer::factory()->create(['name' => 'Cliente Real', 'is_demo' => false]);
    Order::factory()->create(['customer_id' => $customer->id, 'is_demo' => false]);

    $this->actingAs($user);

    Livewire::test('pages::onboarding')
        ->assertRedirect(route('dashboard'));

    expect(Customer::query()->where('name', 'Cliente Real')->exists())->toBeTrue()
        ->and(Order::query()->count())->toBe(1);
});
