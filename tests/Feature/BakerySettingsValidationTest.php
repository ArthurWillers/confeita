<?php

use App\Models\BakerySetting;
use App\Models\User;
use App\Support\PixKeyValidator;
use Livewire\Livewire;

test('pix key validator accepts cpf, cnpj, email, +55 phone and random uuid', function () {
    expect(PixKeyValidator::parse('+5511999998888'))->toMatchArray(['type' => 'phone', 'normalized' => '+5511999998888'])
        ->and(PixKeyValidator::parse('contato@confeita.local'))->toMatchArray(['type' => 'email', 'normalized' => 'contato@confeita.local'])
        ->and(PixKeyValidator::parse('52998224725'))->toMatchArray(['type' => 'cpf', 'normalized' => '52998224725'])
        ->and(PixKeyValidator::parse('11.222.333/0001-81'))->toMatchArray(['type' => 'cnpj', 'normalized' => '11222333000181'])
        ->and(PixKeyValidator::parse('123e4567-e89b-12d3-a456-426614174000'))->toMatchArray(['type' => 'evp']);

    expect(PixKeyValidator::parse('11999998888'))->toBeNull()
        ->and(PixKeyValidator::parse('11111111111'))->toBeNull()
        ->and(PixKeyValidator::parse('nao-e-chave'))->toBeNull();
});

test('bakery settings reject invalid pix key, generic city and numeric-only name', function () {
    $user = User::factory()->create();
    BakerySetting::factory()->create();

    $this->actingAs($user);

    Livewire::test('pages::settings.bakery')
        ->set('bakery_name', '11999998888')
        ->set('pix_key', '11999998888')
        ->set('pix_city', 'BRASIL')
        ->call('save')
        ->assertHasErrors(['bakery_name', 'pix_key', 'pix_city']);
});

test('bakery settings save valid pix and show preview', function () {
    $user = User::factory()->create();
    BakerySetting::factory()->create();

    $this->actingAs($user);

    Livewire::test('pages::settings.bakery')
        ->set('bakery_name', 'Doces do João')
        ->set('owner_name', 'João')
        ->set('working_hours', '08:00 às 19:00')
        ->set('pix_recipient', 'João da Silva')
        ->set('pix_key', '+5511999998888')
        ->set('pix_city', 'Campinas')
        ->assertSeeText('JOAO DA SILVA')
        ->assertSeeText('CAMPINAS')
        ->assertSeeText('Telefone')
        ->assertSeeText('Prévia ao vivo do cardápio')
        ->assertSeeText('08:00 às 19:00')
        ->call('save')
        ->assertHasNoErrors();

    $setting = BakerySetting::current();
    expect($setting->bakery_name)->toBe('Doces do João')
        ->and($setting->pix_recipient)->toBe('João da Silva')
        ->and($setting->working_hours)->toBe('08:00 às 19:00')
        ->and($setting->pix_key)->toBe('+5511999998888')
        ->and($setting->pix_city)->toBe('Campinas')
        ->and($setting->hasValidPixConfiguration())->toBeTrue();
});

test('numeric bakery name or invalid pix never leaks pix key as title and warns on dashboard', function () {
    $user = User::factory()->create();
    $setting = BakerySetting::factory()->create([
        'bakery_name' => '95325913034',
        'pix_key' => '95325913034',
        'pix_city' => 'Brasil',
    ]);

    expect($setting->displayBakeryName())->toBe('Confeita')
        ->and($setting->hasValidPixConfiguration())->toBeFalse()
        ->and($setting->configurationIssues())->not->toBeEmpty();

    $this->actingAs($user);

    $this->get(route('dashboard'))
        ->assertOk()
        ->assertSeeText('Complete os dados da confeitaria')
        ->assertDontSeeText('95325913034');
});

test('settings show explicit per-field errors, disable save button when invalid, and match dashboard banner', function () {
    $user = User::factory()->create();
    BakerySetting::factory()->create([
        'bakery_name' => '11999998888',
        'pix_key' => '11999998888',
        'pix_city' => 'Brasil',
    ]);

    $this->actingAs($user);

    $bannerIssues = BakerySetting::current()->configurationIssues();

    Livewire::test('pages::settings.bakery')
        ->assertSeeText($bannerIssues[0])
        ->assertSeeText('Se for telefone, informe com +55 e DDD')
        ->assertSeeText('Não use "Brasil"')
        ->assertSeeText('Pix incompleto ou inválido')
        ->assertDontSeeText('Pronto para gerar QR Code')
        ->assertSeeHtml('disabled')
        ->set('bakery_name', 'Doces da Vila')
        ->set('pix_recipient', 'Ana Clara')
        ->set('pix_key', '+5511999998888')
        ->set('pix_city', 'Campinas')
        ->assertSeeText('Pronto para gerar QR Code');

    // Onboarding também rejeita telefone como nome
    BakerySetting::current()->update(['onboarding_completed_at' => null]);
    Livewire::test('pages::onboarding')
        ->set('bakery_name', '11999998888')
        ->call('nextStep')
        ->assertHasErrors(['bakery_name']);
});
