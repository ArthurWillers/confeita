<?php

use App\Enums\OrderStatus;
use App\Enums\ProductAvailability;
use App\Jobs\GenerateMenuPdf;
use App\Models\BakerySetting;
use App\Models\Customer;
use App\Models\Ingredient;
use App\Models\IngredientPurchase;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Services\RaffleService;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    $this->user = User::factory()->create();
    BakerySetting::factory()->create(['bakery_name' => 'Doces da Maria']);
    $this->actingAs($this->user);
});

test('generate menu pdf job creates a valid pdf file without raw pix key and menu page shows preview in Sao_Paulo timezone', function () {
    Storage::fake('public');

    BakerySetting::current()->update([
        'bakery_name' => 'Doces da Maria',
        'whatsapp' => '11988887777',
        'pix_key' => 'maria@pix.com',
    ]);

    Product::factory()->create([
        'name' => 'Bolo de cenoura',
        'category' => 'Bolos',
        'description' => 'Cobertura de chocolate belga',
        'availability' => ProductAvailability::Available,
        'is_active' => true,
        'price_cents' => 5500,
    ]);
    Product::factory()->create([
        'name' => 'Bolo só encomenda',
        'availability' => ProductAvailability::OrderOnly,
        'is_active' => true,
        'price_cents' => 14000,
    ]);

    (new GenerateMenuPdf)->handle();

    $setting = BakerySetting::current();

    expect($setting->menu_pdf_status)->toBe('ready')
        ->and($setting->menu_pdf_path)->toBe('cardapio.pdf')
        ->and(Storage::disk('public')->exists('cardapio.pdf'))->toBeTrue();

    $bytes = Storage::disk('public')->get('cardapio.pdf');
    expect($bytes)->toStartWith('%PDF');

    $html = view('pdf.menu', [
        'setting' => $setting,
        'products' => collect([[
            'product' => Product::query()->where('name', 'Bolo de cenoura')->firstOrFail(),
            'category' => 'Bolos',
            'price' => 'R$ 55,00',
            'photo_uri' => null,
        ]]),
        'generatedAt' => '26/12/2026 às 15:00',
    ])->render();

    expect($html)
        ->toContain('Doces da Maria')
        ->toContain('Bolos')
        ->toContain('(11) 98888-7777')
        ->not->toContain('maria@pix.com');

    Livewire::test('pages::menu.index')
        ->assertSeeText('Prévia visual do cardápio')
        ->assertSeeText('Bolos')
        ->assertSeeText('Bolo de cenoura')
        ->assertSeeText('(11) 98888-7777')
        ->assertSeeText('Brasília')
        ->assertSeeText('Compartilhar cardápio')
        ->assertSeeText('Abrir ou baixar PDF')
        ->assertSee('navigator.share', false)
        ->assertSee('download="cardapio-confeita.pdf"', false)
        ->assertDontSeeText('maria@pix.com');

    $this->get(route('menu.download'))
        ->assertOk();
});

test('menu blocks invalid settings, flags outdated pdf after product edit, and embeds product photo', function () {
    Storage::fake('public');

    // 1. Nome e WhatsApp inválidos bloqueiam geração
    BakerySetting::current()->update([
        'bakery_name' => '11999998888',
        'whatsapp' => '123',
    ]);

    Livewire::test('pages::menu.index')
        ->assertSeeText('Corrija antes de gerar o cardápio:')
        ->call('generate')
        ->assertHasErrors(['menu']);

    // 2. Corrigir e gerar com foto real PNG em base64
    BakerySetting::current()->update([
        'bakery_name' => 'Doces da Maria',
        'whatsapp' => '11988887777',
    ]);

    $tinyPng = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
    Storage::disk('public')->put('products/torta.png', $tinyPng);

    $product = Product::factory()->create([
        'name' => 'Torta de morango',
        'category' => 'Tortas',
        'photo_path' => 'products/torta.png',
        'availability' => ProductAvailability::Available,
        'is_active' => true,
        'price_cents' => 9000,
    ]);

    (new GenerateMenuPdf)->handle();

    $html = view('pdf.menu', [
        'setting' => BakerySetting::current(),
        'products' => collect([[
            'product' => $product,
            'category' => 'Tortas',
            'price' => 'R$ 90,00',
            'photo_uri' => 'data:image/png;base64,'.base64_encode($tinyPng),
        ]]),
        'generatedAt' => '26/12/2026 às 16:00',
    ])->render();

    expect($html)
        ->toContain('data:image/png;base64,')
        ->toContain('brand-mark-table');

    $pdfBytes = Storage::disk('public')->get('cardapio.pdf');
    expect($pdfBytes)->toStartWith('%PDF')
        ->and(strlen($pdfBytes))->toBeGreaterThan(1000);

    // 3. Alterar produto depois da geração marca o PDF como desatualizado
    BakerySetting::current()->update(['menu_pdf_generated_at' => now('America/Sao_Paulo')->subMinutes(5)]);
    $product->touch();

    Livewire::test('pages::menu.index')
        ->assertSeeText('O PDF salvo está desatualizado')
        ->assertSee('products/torta.png')
        ->assertSeeText('Tortas')
        ->assertSeeText('Torta de morango')
        ->assertSeeText('R$ 90,00');
});

test('reports page ranks customers by value and order count accurately', function () {
    $ana = Customer::factory()->create(['name' => 'Ana Alta']);
    $bia = Customer::factory()->create(['name' => 'Bia Frequente']);

    Order::factory()->create([
        'customer_id' => $ana->id,
        'total_cents' => 50000,
        'deposit_cents' => 10000,
        'deposit_paid_at' => null,
        'status' => OrderStatus::Delivered,
    ]);

    Order::factory()->count(3)->create([
        'customer_id' => $bia->id,
        'total_cents' => 5000,
        'deposit_cents' => 0,
        'status' => OrderStatus::Confirmed,
    ]);

    Livewire::test('pages::reports.index')
        ->assertSee('Ana Alta')
        ->assertSee('R$ 500,00')
        ->assertSee('R$ 100,00')
        ->set('rankBy', 'count')
        ->assertSeeInOrder(['Bia Frequente', 'Ana Alta']);
});

test('reports include raffle revenue, remaining balance, estimated profit from recipes, and period filter', function () {
    $customer = Customer::factory()->create(['name' => 'Pedro Cliente']);
    $product = Product::factory()->create([
        'name' => 'Bolo de pote',
        'price_cents' => 2000,
        'packaging_cost_cents' => 200,
        'energy_cost_cents' => 0,
        'yield_quantity' => 1,
    ]);
    $product->ingredients()->create([
        'name' => 'Massa e recheio',
        'quantity_label' => '1 un',
        'cost_cents' => 600, // unit cost = 800 (R$ 8,00)
    ]);

    $order = Order::factory()->create([
        'customer_id' => $customer->id,
        'delivery_at' => now(),
        'status' => OrderStatus::Confirmed,
        'total_cents' => 4000, // 2 x 20,00
        'deposit_cents' => 1500,
        'deposit_paid_at' => now(), // remaining = 25,00
    ]);
    $order->items()->create([
        'product_id' => $product->id,
        'product_name' => $product->name,
        'unit' => 'un',
        'quantity' => 2,
        'unit_price_cents' => 2000,
        'subtotal_cents' => 4000, // cost = 1600 -> profit = 2400 (R$ 24,00)
    ]);

    $raffleService = new RaffleService;
    $raffle = $raffleService->createRaffle(
        title: 'Rifa Relatório',
        ticketPriceCents: 1000,
        totalNumbers: 10,
        drawDate: today()->addWeek()->toDateString(),
        prizes: [['description' => 'Pix R$ 10', 'cost_cents' => 1000]],
    );
    $raffleService->reserveTickets($raffle, [1, 2, 3], 'Carlos', '11999990000', markPaid: true); // R$ 30,00 - R$ 10,00 prêmio = R$ 20,00

    $ingredient = Ingredient::factory()->create(['name' => 'Açúcar']);
    IngredientPurchase::query()->create([
        'ingredient_id' => $ingredient->id,
        'quantity' => 1000,
        'total_paid_cents' => 1800, // R$ 18,00 gasto real em compras
        'purchased_at' => today(),
    ]);

    // Gross sales = 40,00 + 30,00 = R$ 70,00
    // Cash received = 15,00 (deposit paid) + 30,00 (raffle paid) = R$ 45,00
    // Real profit (cash) = 45,00 - 18,00 (purchase) = R$ 27,00
    // Estimated profit = 24,00 + (30,00 - 10,00) = R$ 44,00
    // Remaining receivable = R$ 25,00
    Livewire::test('pages::reports.index')
        ->assertSeeText('Recebido (caixa)')
        ->assertSeeText('R$ 45,00')
        ->assertSeeText('Lucro real (caixa)')
        ->assertSeeText('R$ 27,00')
        ->assertSeeText('Vendas brutas')
        ->assertSeeText('R$ 70,00')
        ->assertSeeText('Lucro estimado (ficha técnica)')
        ->assertSeeText('Usa o custo atual da ficha técnica de cada produto vendido no período.')
        ->assertSeeText('R$ 16,00')
        ->assertSeeText('R$ 10,00')
        ->assertSeeText('R$ 44,00')
        ->assertSeeText('R$ 25,00')
        ->assertSeeText('Bolo de pote')
        ->assertSeeText('Pedro Cliente')
        ->set('period', 'last_month')
        ->assertSeeText('R$ 0,00')
        ->assertSeeText('Ainda não há encomendas neste período para montar o ranking.')
        ->assertDontSeeText('Bolo de pote')
        ->call('exportCsv')
        ->assertFileDownloaded();
});

test('real profit uses cash received only, not unpaid future gross sales', function () {
    Order::factory()->create([
        'delivery_at' => now('America/Sao_Paulo')->addDay(),
        'status' => OrderStatus::Confirmed,
        'total_cents' => 10000, // R$ 100,00 bruto
        'deposit_cents' => 3000, // R$ 30,00 sinal pago
        'deposit_paid_at' => now('America/Sao_Paulo'),
        'balance_paid_at' => null, // R$ 70,00 a receber
    ]);

    $ingredient = Ingredient::factory()->create(['name' => 'Chocolate']);
    IngredientPurchase::query()->create([
        'ingredient_id' => $ingredient->id,
        'quantity' => 500,
        'total_paid_cents' => 1000, // R$ 10,00 pago
        'purchased_at' => now('America/Sao_Paulo')->toDateString(),
    ]);

    Livewire::test('pages::reports.index')
        ->assertSeeText('Recebido (caixa)')
        ->assertSeeText('R$ 30,00')
        ->assertSeeText('Lucro real (caixa)')
        ->assertSeeText('R$ 20,00')
        ->assertDontSeeText('R$ 90,00')
        ->assertSeeText('Vendas brutas')
        ->assertSeeText('R$ 100,00')
        ->assertSeeText('A receber')
        ->assertSeeText('R$ 70,00');
});

test('period filter applies consistently to today orders, purchases, raffles and receivables', function () {
    $now = now('America/Sao_Paulo');

    Order::factory()->create([
        'delivery_at' => $now->copy()->setTime(14, 0),
        'status' => OrderStatus::Confirmed,
        'total_cents' => 8000,
        'deposit_cents' => 2000,
        'deposit_paid_at' => $now, // remaining = R$ 60,00
    ]);

    $raffleService = new RaffleService;
    $raffle = $raffleService->createRaffle('Rifa Hoje', 1000, 10, $now->copy()->addWeek()->toDateString());
    $raffleService->reserveTickets($raffle, [1], 'Lucas', '11999991111', markPaid: true); // R$ 10,00

    $ingredient = Ingredient::factory()->create(['name' => 'Manteiga']);
    IngredientPurchase::query()->create([
        'ingredient_id' => $ingredient->id,
        'quantity' => 500,
        'total_paid_cents' => 1500, // R$ 15,00
        'purchased_at' => $now->toDateString(),
    ]);

    // Em "30 dias", tudo de hoje entra junto:
    // Recebido = 20 + 10 = R$ 30,00 | Compras = R$ 15,00 | Lucro real = R$ 15,00 | A receber = R$ 60,00
    Livewire::test('pages::reports.index')
        ->set('period', 'last_30_days')
        ->assertSeeText('Entram todas as encomendas ativas (exceto canceladas) pela data de entrega; caixa e compras pela data do pagamento.')
        ->assertSeeText('R$ 30,00')
        ->assertSeeText('R$ 15,00')
        ->assertSeeText('R$ 60,00')
        ->set('period', 'last_month')
        ->assertSeeText('R$ 0,00')
        ->assertDontSeeText('R$ 60,00');
});

test('pending orders enter consistently across dashboard, gross sales, receivables and rankings, and out-of-period cash is explained', function () {
    $now = now('America/Sao_Paulo');
    $customer = Customer::factory()->create(['name' => 'Cliente Pedido Novo']);

    // Encomenda em status Pedido (aguardando sinal) para hoje
    $pendingOrder = Order::factory()->create([
        'customer_id' => $customer->id,
        'delivery_at' => $now->copy()->setTime(16, 0),
        'status' => OrderStatus::Pending,
        'total_cents' => 6500,
        'deposit_cents' => 2500,
        'deposit_paid_at' => null,
    ]);
    $pendingOrder->items()->create([
        'product_name' => 'Torta Limão',
        'unit' => 'un',
        'quantity' => 1,
        'unit_price_cents' => 6500,
        'subtotal_cents' => 6500,
    ]);

    // Sinal pago hoje para encomenda com entrega daqui a 45 dias (fora dos últimos 30 dias / este mês)
    Order::factory()->create([
        'customer_id' => $customer->id,
        'delivery_at' => $now->copy()->addDays(45),
        'status' => OrderStatus::Confirmed,
        'total_cents' => 20000,
        'deposit_cents' => 9000,
        'deposit_paid_at' => $now,
    ]);

    Livewire::test('pages::reports.index')
        ->set('period', 'last_30_days')
        ->assertSeeText('R$ 65,00') // Vendas brutas inclui Pedido
        ->assertSeeText('Torta Limão') // Produtos mais vendidos inclui Pedido
        ->assertSeeText('Cliente Pedido Novo') // Quem mais compra e Sinais a receber incluem Pedido
        ->assertSeeText('R$ 90,00') // Recebido no caixa
        ->assertSeeText('Inclui R$ 90,00 pagos agora de encomendas com entrega fora deste período.');
});

test('bakery settings can be updated', function () {
    Livewire::test('pages::settings.bakery')
        ->set('bakery_name', 'Ateliê Doce Lar')
        ->set('daily_order_limit', 9)
        ->set('default_margin_percent', 120)
        ->set('pix_key', 'atelie@pix.com')
        ->call('save')
        ->assertHasNoErrors();

    $setting = BakerySetting::current();

    expect($setting->bakery_name)->toBe('Ateliê Doce Lar')
        ->and($setting->daily_order_limit)->toBe(9)
        ->and($setting->default_margin_percent)->toBe(120)
        ->and($setting->pix_key)->toBe('atelie@pix.com');
});
