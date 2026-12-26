<?php

use App\Enums\RaffleStatus;
use App\Enums\RaffleTicketStatus;
use App\Models\BakerySetting;
use App\Models\Product;
use App\Models\User;
use App\Services\RaffleService;
use App\Services\WhatsAppMessageBuilder;
use Livewire\Livewire;

beforeEach(function () {
    $this->user = User::factory()->create();
    BakerySetting::factory()->create(['pix_key' => '+5511999998888', 'pix_city' => 'São Paulo']);
    $this->actingAs($this->user);
});

test('can create raffle with 100 numbers and sell numbers without double selling', function () {
    $service = new RaffleService;
    $raffle = $service->createRaffle('Pix de R$ 200', 1000, 100, today()->addWeek()->toDateString());

    expect($raffle->tickets()->count())->toBe(100);

    $service->reserveTickets($raffle, [5, 12], 'Carla', '11988887777', markPaid: true);

    expect($raffle->tickets()->where('status', RaffleTicketStatus::Paid->value)->count())->toBe(2);

    expect(fn () => $service->reserveTickets($raffle, [5, 20], 'Outro', '11977776666'))
        ->toThrow(DomainException::class);

    // Number 20 must remain available because transaction rolled back
    expect($raffle->tickets()->where('number', 20)->first()->status)->toBe(RaffleTicketStatus::Available);
});

test('draw picks strictly among paid tickets and cannot be undone', function () {
    $service = new RaffleService;
    $raffle = $service->createRaffle('Bolo 2kg', 1000, 10, today()->addWeek()->toDateString());

    // Only reserved, no paid -> must refuse
    $service->reserveTickets($raffle, [1, 2], 'Pendente', '11911112222', markPaid: false);
    expect(fn () => $service->draw($raffle))->toThrow(DomainException::class);

    // Pay tickets 3 and 7 only
    $service->reserveTickets($raffle, [3, 7], 'Pagante', '11933334444', markPaid: true);

    $winner = $service->draw($raffle);
    $raffle->refresh();

    expect($raffle->status)->toBe(RaffleStatus::Drawn)
        ->and([3, 7])->toContain($winner->number)
        ->and($raffle->winner_number)->toBe($winner->number);

    // Cannot draw twice
    expect(fn () => $service->draw($raffle))->toThrow(DomainException::class);
});

test('can mark all reserved tickets of a single buyer as paid at once', function () {
    $service = new RaffleService;
    $raffle = $service->createRaffle('Pix R$ 100', 1000, 20, today()->addWeek()->toDateString());

    $service->reserveTickets($raffle, [2, 5, 8], 'Juliana', '11933332222', markPaid: false);
    $service->reserveTickets($raffle, [9], 'Outro', '11944441111', markPaid: false);

    $updated = $service->markAllBuyerTicketsPaid($raffle, '11933332222');

    expect($updated)->toBe(3)
        ->and($raffle->tickets()->where('status', RaffleTicketStatus::Paid->value)->count())->toBe(3)
        ->and($raffle->tickets()->where('number', 9)->first()->status)->toBe(RaffleTicketStatus::Reserved);
});

test('can view raffle screen and summary totals', function () {
    $service = new RaffleService;
    $raffle = $service->createRaffle('Cesta de doces', 1500, 20, today()->addWeek()->toDateString());
    $service->reserveTickets($raffle, [1, 2], 'Ana', '11911110000', markPaid: true);
    $service->reserveTickets($raffle, [3], 'Bia', '11922220000', markPaid: false);

    Livewire::test('pages::raffles.show', ['raffle' => $raffle])
        ->assertSee('Cesta de doces')
        ->assertSee('R$ 30,00')
        ->assertSee('R$ 15,00');
});

test('multi-prize raffle draws in order without repeating buyers by default', function () {
    $service = new RaffleService;
    $raffle = $service->createRaffle(
        title: 'Rifa de Páscoa',
        ticketPriceCents: 1000,
        totalNumbers: 10,
        drawDate: today()->addWeek()->toDateString(),
        prizes: ['Ovo trufado 1kg', 'Caixa de brigadeiros', 'Pix R$ 50'],
        allowRepeatWinners: false,
    );

    // Only 2 distinct buyers for 3 prizes -> must refuse
    $service->reserveTickets($raffle, [1, 2, 3], 'Carlos', '11911110001', markPaid: true);
    $service->reserveTickets($raffle, [4, 5], 'Bruno', '11911110002', markPaid: true);

    expect(fn () => $service->draw($raffle))->toThrow(DomainException::class);

    // Add 3rd distinct buyer -> succeeds with 3 distinct winners
    $service->reserveTickets($raffle, [6], 'Diego', '11911110003', markPaid: true);
    $service->draw($raffle);

    $prizes = $raffle->prizes()->get();
    expect($prizes)->toHaveCount(3)
        ->and($prizes->pluck('winner_name')->unique()->count())->toBe(3)
        ->and($prizes->pluck('position')->all())->toBe([1, 2, 3]);
});

test('multi-prize raffle can allow repeat winners when enabled', function () {
    $service = new RaffleService;
    $raffle = $service->createRaffle(
        title: 'Rifa dupla',
        ticketPriceCents: 1000,
        totalNumbers: 10,
        drawDate: today()->addWeek()->toDateString(),
        prizes: ['1º prêmio', '2º prêmio'],
        allowRepeatWinners: true,
    );

    $service->reserveTickets($raffle, [1, 2], 'Carlos', '11911110001', markPaid: true);
    $service->draw($raffle);

    $prizes = $raffle->prizes()->get();
    expect($prizes)->toHaveCount(2)
        ->and($prizes->pluck('winner_number')->unique()->count())->toBe(2)
        ->and($prizes->pluck('winner_name')->unique()->all())->toBe(['Carlos']);
});

test('draw modal explicitly states ignored free numbers and lets user decide on reserved unpaid numbers', function () {
    $service = new RaffleService;
    $raffle = $service->createRaffle('Rifa parcial', 1000, 10, today()->toDateString());
    $service->reserveTickets($raffle, [1, 2, 3], 'Carlos', '11911110001', markPaid: true);
    $service->reserveTickets($raffle, [4], 'Bruno', '11911110002', markPaid: false);

    // 6 free, 3 paid, 1 reserved
    Livewire::test('pages::raffles.show', ['raffle' => $raffle])
        ->set('showDrawModal', true)
        ->assertSeeText('6 números livres serão ignorados; sorteio entre os 3 números pagos.')
        ->assertSeeText('1 número reservado ainda não foi pago (por padrão ficam fora).')
        ->set('includeReservedInDraw', true)
        ->assertSeeText('6 números livres serão ignorados; sorteio entre os 4 números pagos e reservados.')
        ->call('confirmDraw');

    $raffle->refresh();
    expect($raffle->status)->toBe(RaffleStatus::Drawn)
        ->and([1, 2, 3, 4])->toContain($raffle->winner_number);
});

test('formats raffle status and results text for WhatsApp sharing', function () {
    $service = new RaffleService;
    $raffle = $service->createRaffle(
        title: 'Rifa de Natal',
        ticketPriceCents: 1500,
        totalNumbers: 5,
        drawDate: '2026-12-24',
        prizes: ['Panetone trufado', 'Pix R$ 100'],
    );
    $service->reserveTickets($raffle, [2], 'Carlos', '11911110001', markPaid: true);
    $service->reserveTickets($raffle, [4], 'Bruno', '11911110002', markPaid: true);

    $builder = new WhatsAppMessageBuilder;
    $statusText = $builder->raffleStatusPost($raffle, $raffle->tickets()->get(), $raffle->prizes()->get(), '+5511999998888');

    expect($statusText)
        ->toContain('*Rifa de Natal*')
        ->toContain('1º Panetone trufado')
        ->toContain('2º Pix R$ 100')
        ->toContain('R$ 15,00 por número')
        ->toContain('01  ~02~  03  ~04~  05')
        ->toContain('Chave Pix: +5511999998888');

    $service->draw($raffle);
    $raffle->refresh();

    $resultText = $builder->raffleResultsPost($raffle, $raffle->prizes()->get());

    expect($resultText)
        ->toContain('*Resultado da rifa: Rifa de Natal*')
        ->toContain('1º prêmio (Panetone trufado)')
        ->toContain('2º prêmio (Pix R$ 100)');
});

test('reserving with name only opens billing modal immediately and warns when drawing before scheduled date', function () {
    $service = new RaffleService;
    $raffle = $service->createRaffle('Pix R$ 150', 1000, 10, today()->addDays(5)->toDateString());

    Livewire::test('pages::raffles.show', ['raffle' => $raffle])
        ->call('tapNumber', 3)
        ->call('openReserveModal', false)
        ->set('buyer_name', 'Marcos')
        ->set('buyer_phone', '')
        ->call('confirmReservation')
        ->assertHasNoErrors()
        ->assertSet('showTicketModal', true)
        ->assertSeeText('Pix pendente: R$ 10,00')
        ->assertSeeText('Copiar mensagem de cobrança')
        ->set('showDrawModal', true)
        ->assertSeeText('Você está sorteando antes da data combinada.');
});

test('raffle prize linked to product pulls recipe cost, shows profit vs collected, and can be edited later', function () {
    $product = Product::factory()->create([
        'name' => 'Torta de morango',
        'price_cents' => 9500,
        'unit' => 'kg',
        'packaging_cost_cents' => 500,
        'energy_cost_cents' => 0,
        'yield_quantity' => 1,
    ]);
    $product->ingredients()->create([
        'name' => 'Ingredientes torta',
        'quantity_label' => '1 kg',
        'cost_cents' => 3500, // unit cost = 4000 (R$ 40,00 / kg)
    ]);

    $service = new RaffleService;
    $raffle = $service->createRaffle(
        title: 'Rifa da Torta',
        ticketPriceCents: 1000,
        totalNumbers: 10,
        drawDate: today()->addWeek()->toDateString(),
        prizes: [
            ['product_id' => $product->id, 'quantity' => 1],
        ],
    );

    $prize = $raffle->prizes()->firstOrFail();
    expect($prize->description)->toBe('Torta de morango')
        ->and($prize->cost_cents)->toBe(4000)
        ->and($prize->sale_value_cents)->toBe(9500);

    $service->reserveTickets($raffle, [1, 2, 3, 4, 5, 6], 'Maria', '11988887777', markPaid: true); // R$ 60,00 arrecadado

    // Arrecadado R$ 60,00 - Gasto prêmios R$ 40,00 = Sobra R$ 20,00 (e "Arrecadado" só aparece 1 vez)
    $component = Livewire::test('pages::raffles.show', ['raffle' => $raffle])
        ->assertSeeText('Gasto prêmios')
        ->assertSeeText('R$ 40,00')
        ->assertSeeText('R$ 20,00')
        ->call('startEditPrize', $prize->id)
        ->set('editPrizeQuantity', '1,25') // 1,25 kg -> custo R$ 50,00 -> sobra R$ 10,00
        ->assertSet('editPrizeCost', '50,00')
        ->call('savePrizeEdit')
        ->assertSeeText('R$ 50,00')
        ->assertSeeText('R$ 10,00');

    expect(substr_count($component->html(), 'Arrecadado'))->toBe(1);

    expect($prize->fresh()->cost_cents)->toBe(5000);
});

test('raffle share modal shows editable whatsapp text preview before copying or sending', function () {
    $service = new RaffleService;
    $raffle = $service->createRaffle('Rifa da Prévia', 1500, 10, today()->addDays(3)->toDateString());
    $service->reserveTickets($raffle, [2], 'Carla', '11988887777', markPaid: true);

    Livewire::test('pages::raffles.show', ['raffle' => $raffle])
        ->call('openShareModal')
        ->assertSet('showShareModal', true)
        ->assertSeeText('Texto da rifa para WhatsApp')
        ->assertSee('Rifa da Prévia')
        ->set('shareDraft', 'Texto editado para o grupo!')
        ->assertSee('Texto editado para o grupo!')
        ->assertSee('https://wa.me/?text=');
});

test('raffle separates paid, reserved and free counts and gives winner distinct color from selected', function () {
    $service = new RaffleService;
    $raffle = $service->createRaffle('Rifa Cores', 1000, 10, today()->addDays(2)->toDateString());
    $service->reserveTickets($raffle, [1, 2], 'Ana', '11999990001', markPaid: true);
    $service->reserveTickets($raffle, [3], 'Bruno', '11999990002', markPaid: false);

    Livewire::test('pages::raffles.show', ['raffle' => $raffle])
        ->assertDontSeeText('Vendidos')
        ->assertSeeText('2/10')
        ->assertSeeText('Reservados')
        ->assertSeeText('Livres');

    $service->draw($raffle);

    Livewire::test('pages::raffles.show', ['raffle' => $raffle->fresh()])
        ->assertSeeText('Ganhador')
        ->assertSeeHtml('bg-amber-500');
});

test('raffle index uses proper singular agreement for 1 pago, 1 reservado, 1 livre', function () {
    $service = new RaffleService;
    $raffle = $service->createRaffle('Rifa Singular', 1000, 3, today()->addDays(2)->toDateString());
    $service->reserveTickets($raffle, [1], 'Ana', '11999990001', markPaid: true);
    $service->reserveTickets($raffle, [2], 'Bruno', '11999990002', markPaid: false);

    Livewire::test('pages::raffles.index')
        ->assertSeeText('1 pago')
        ->assertSeeText('1 reservado')
        ->assertSeeText('1 livre');
});

test('draw modal warns and blocks before confirming when there are too few buyers for prizes', function () {
    $service = new RaffleService;
    $raffle = $service->createRaffle(
        title: 'Rifa 2 Prêmios',
        ticketPriceCents: 1000,
        totalNumbers: 10,
        drawDate: today()->toDateString(),
        prizes: ['Bolo 1', 'Bolo 2'],
        allowRepeatWinners: false,
    );
    $service->reserveTickets($raffle, [1, 2], 'Ana', '11999990001', markPaid: true);
    $service->reserveTickets($raffle, [3], 'Bruno', '11999990002', markPaid: false);

    Livewire::test('pages::raffles.show', ['raffle' => $raffle])
        ->set('showDrawModal', true)
        ->assertSeeText('Faltam compradores: são 2 prêmios sem repetir ganhador, mas apenas 1 comprador elegível.')
        ->set('includeReservedInDraw', true)
        ->assertDontSeeText('Faltam compradores:')
        ->call('confirmDraw');

    expect($raffle->fresh()->status)->toBe(RaffleStatus::Drawn);
});
