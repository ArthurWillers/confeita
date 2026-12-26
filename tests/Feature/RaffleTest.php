<?php

use App\Enums\RaffleStatus;
use App\Enums\RaffleTicketStatus;
use App\Models\BakerySetting;
use App\Models\User;
use App\Services\RaffleService;
use Livewire\Livewire;

beforeEach(function () {
    $this->user = User::factory()->create();
    BakerySetting::factory()->create(['pix_key' => '11999998888']);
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
