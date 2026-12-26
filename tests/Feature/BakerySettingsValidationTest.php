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
        ->set('pix_key', '+5511999998888')
        ->set('pix_city', 'Campinas')
        ->assertSeeText('DOCES DO JOAO')
        ->assertSeeText('CAMPINAS')
        ->assertSeeText('Telefone')
        ->call('save')
        ->assertHasNoErrors();

    $setting = BakerySetting::current();
    expect($setting->bakery_name)->toBe('Doces do João')
        ->and($setting->pix_key)->toBe('+5511999998888')
        ->and($setting->pix_city)->toBe('Campinas');
});
