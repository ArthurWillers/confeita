<?php

use App\Models\BakerySetting;
use App\Models\Customer;
use App\Models\Product;
use App\Models\User;
use App\Services\CsvCatalogService;
use Livewire\Livewire;

beforeEach(function () {
    $this->user = User::factory()->create();
    BakerySetting::factory()->create();
    $this->actingAs($this->user);
});

test('csv preview detects errors and duplicates without silently overwriting existing records', function () {
    Customer::factory()->create(['name' => 'Maria Existente', 'phone' => '11999990001']);

    $csv = implode("\n", [
        'nome;whatsapp;observacoes;aniversario',
        'João Novo;11988887777;Prefere retirada;',
        'Maria Repetida;11999990001;Outro texto;',
        ';11977776666;;',
    ]);

    Livewire::test('pages::data.index')
        ->set('type', 'customers')
        ->set('pastedCsv', $csv)
        ->call('analyzeCsv')
        ->assertSeeText('1 novo(s) · 1 duplicado(s) · 1 erro(s)')
        ->assertSeeText('João Novo')
        ->assertSeeText('Duplicado')
        ->assertSeeText('Erro')
        ->call('confirmImport')
        ->assertHasNoErrors();

    expect(Customer::query()->where('name', 'João Novo')->exists())->toBeTrue()
        ->and(Customer::query()->where('phone', '11999990001')->first()?->name)->toBe('Maria Existente');
});

test('csv imports ingredients, products and recipes and exports templates and backups', function () {
    $service = new CsvCatalogService;

    // 1. Insumos
    $ingPreview = $service->preview('ingredients', "nome;unidade;quantidade_embalagem;preco_embalagem\nFarinha;g;1000;10,00");
    expect($ingPreview['valid_count'])->toBe(1);
    $service->commit('ingredients', $ingPreview['rows']);

    // 2. Produtos
    $prodPreview = $service->preview('products', "nome;categoria;descricao;preco;unidade;disponibilidade;prazo_dias;embalagem;energia;rendimento\nBolo de fubá;Bolos;Fofinho;45,00;un;disponivel;1;2,00;1,00;1");
    expect($prodPreview['valid_count'])->toBe(1);
    $service->commit('products', $prodPreview['rows']);

    // 3. Receitas vinculando ao insumo cadastrado
    $recPreview = $service->preview('recipes', "produto;insumo;quantidade_usada;custo_avulso\nBolo de fubá;Farinha;250;");
    expect($recPreview['valid_count'])->toBe(1);
    $service->commit('recipes', $recPreview['rows']);

    $product = Product::query()->where('name', 'Bolo de fubá')->with('ingredients')->firstOrFail();
    expect($product->ingredients)->toHaveCount(1)
        ->and($product->ingredients->first()->cost_cents)->toBe(250);

    // Export & templates
    expect($service->templateCsv('customers'))->toContain('nome;whatsapp')
        ->and($service->exportCsv('ingredients'))->toContain('Farinha')
        ->and($service->exportCsv('products'))->toContain('Bolo de fubá')
        ->and($service->exportCsv('recipes'))->toContain('Farinha;250;');

    Livewire::test('pages::data.index')
        ->call('downloadTemplate')
        ->assertFileDownloaded()
        ->call('exportCurrent')
        ->assertFileDownloaded();
});
