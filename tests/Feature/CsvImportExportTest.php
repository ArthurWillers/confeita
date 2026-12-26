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
        ->assertFileDownloaded('modelo-clientes-confeita.csv')
        ->set('type', 'ingredients')
        ->call('exportCurrent')
        ->assertFileDownloaded('exportacao-insumos-'.now('America/Sao_Paulo')->format('Y-m-d').'.csv');
});

test('csv detects duplicates inside the same file, across reimports, and matches recipes ignoring accents and case', function () {
    $service = new CsvCatalogService;

    // 1. Dois clientes idênticos no mesmo arquivo: só 1 entra
    $dupCustomers = implode("\n", [
        'nome;whatsapp;observacoes;aniversario',
        'Carlos Silva;11988881111;;',
        'Carlos Silva;11988881111;;',
    ]);
    $preview = $service->preview('customers', $dupCustomers);
    expect($preview['valid_count'])->toBe(1)
        ->and($preview['duplicate_count'])->toBe(1)
        ->and($preview['rows'][1]['in_file_duplicate'])->toBeTrue();

    $service->commit('customers', $preview['rows'], updateDuplicates: true);
    expect(Customer::query()->where('phone', '11988881111')->count())->toBe(1);

    // 2. Reimportar insumo e produto existentes detecta como duplicado (mesmo sem acento/caixa diferente)
    $ingCsv = "nome;unidade;quantidade_embalagem;preco_embalagem\nAçúcar refinado;g;1000;6,00";
    $ingFirst = $service->preview('ingredients', $ingCsv);
    $service->commit('ingredients', $ingFirst['rows']);
    $ingSecond = $service->preview('ingredients', "nome;unidade;quantidade_embalagem;preco_embalagem\nacucar refinado;g;1000;6,50");
    expect($ingSecond['valid_count'])->toBe(0)
        ->and($ingSecond['duplicate_count'])->toBe(1);

    $prodCsv = "nome;categoria;descricao;preco;unidade;disponibilidade;prazo_dias;embalagem;energia;rendimento\nBolo de fubá;Bolos;;45,00;un;disponivel;1;0;0;1";
    $prodFirst = $service->preview('products', $prodCsv);
    $service->commit('products', $prodFirst['rows']);
    $prodSecond = $service->preview('products', "nome;categoria;descricao;preco;unidade;disponibilidade;prazo_dias;embalagem;energia;rendimento\nBOLO DE FUBA;Bolos;;45,00;un;disponivel;1;0;0;1");
    expect($prodSecond['valid_count'])->toBe(0)
        ->and($prodSecond['duplicate_count'])->toBe(1);

    // 3. Receita encontra produto e insumo ignorando acentos e caixa
    $recCsv = "produto;insumo;quantidade_usada;custo_avulso\nbolo de fuba;acucar refinado;250;";
    $recPreview = $service->preview('recipes', $recCsv);
    expect($recPreview['valid_count'])->toBe(1)
        ->and($recPreview['error_count'])->toBe(0);
    $service->commit('recipes', $recPreview['rows']);

    // Reimportar a mesma receita detecta como duplicado e não duplica
    $recSecond = $service->preview('recipes', $recCsv);
    expect($recSecond['valid_count'])->toBe(0)
        ->and($recSecond['duplicate_count'])->toBe(1);
    $service->commit('recipes', $recSecond['rows']);

    expect(Product::query()->where('name', 'Bolo de fubá')->firstOrFail()->ingredients()->count())->toBe(1);
});

test('csv page shows immediate success feedback, clears errors on tab change, and uses pt-BR file input', function () {
    $csv = "nome;whatsapp;observacoes;aniversario\nPaula Mendes;11977770001;;";

    Livewire::test('pages::data.index')
        ->assertSeeText('Escolher arquivo .csv')
        ->assertSeeText('Nenhum arquivo selecionado')
        ->call('analyzeCsv')
        ->assertHasErrors(['pastedCsv'])
        ->set('type', 'ingredients')
        ->assertHasNoErrors()
        ->set('type', 'customers')
        ->set('pastedCsv', $csv)
        ->call('analyzeCsv')
        ->call('confirmImport')
        ->assertSeeText('Importação concluída: 1 cadastrado(s).');
});
