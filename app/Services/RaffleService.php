<?php

namespace App\Services;

use App\Enums\RaffleStatus;
use App\Enums\RaffleTicketStatus;
use App\Models\Raffle;
use App\Models\RaffleTicket;
use DomainException;
use Illuminate\Support\Facades\DB;

class RaffleService
{
    public function createRaffle(
        string $title,
        int $ticketPriceCents,
        int $totalNumbers,
        string $drawDate,
        bool $isDemo = false,
    ): Raffle {
        return DB::transaction(function () use ($title, $ticketPriceCents, $totalNumbers, $drawDate, $isDemo): Raffle {
            $raffle = Raffle::query()->create([
                'title' => trim($title),
                'ticket_price_cents' => max(100, $ticketPriceCents),
                'total_numbers' => max(2, min(1000, $totalNumbers)),
                'draw_date' => $drawDate,
                'status' => RaffleStatus::Open,
                'is_demo' => $isDemo,
            ]);

            $now = now();
            $rows = [];

            for ($number = 1; $number <= $raffle->total_numbers; $number++) {
                $rows[] = [
                    'raffle_id' => $raffle->id,
                    'number' => $number,
                    'status' => RaffleTicketStatus::Available->value,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            foreach (array_chunk($rows, 200) as $chunk) {
                RaffleTicket::query()->insert($chunk);
            }

            return $raffle;
        });
    }

    /**
     * @param  array<int, int>  $numbers
     */
    public function reserveTickets(
        Raffle $raffle,
        array $numbers,
        string $buyerName,
        string $buyerPhone,
        ?int $customerId = null,
        bool $markPaid = false,
    ): void {
        $uniqueNumbers = array_values(array_unique(array_map('intval', $numbers)));

        if ($uniqueNumbers === []) {
            throw new DomainException('Escolha pelo menos um número.');
        }

        DB::transaction(function () use ($raffle, $uniqueNumbers, $buyerName, $buyerPhone, $customerId, $markPaid): void {
            $freshRaffle = Raffle::query()->lockForUpdate()->findOrFail($raffle->id);

            if ($freshRaffle->isDrawn()) {
                throw new DomainException('Esta rifa já foi sorteada.');
            }

            $tickets = RaffleTicket::query()
                ->where('raffle_id', $freshRaffle->id)
                ->whereIn('number', $uniqueNumbers)
                ->lockForUpdate()
                ->get();

            if ($tickets->count() !== count($uniqueNumbers)) {
                throw new DomainException('Algum número escolhido não existe nesta rifa.');
            }

            $taken = $tickets->filter(fn (RaffleTicket $t): bool => $t->status !== RaffleTicketStatus::Available);

            if ($taken->isNotEmpty()) {
                $list = $taken->map(fn (RaffleTicket $t): string => $t->formattedNumber())->implode(', ');
                throw new DomainException("Os números {$list} já foram reservados ou pagos.");
            }

            $now = now();

            RaffleTicket::query()
                ->whereIn('id', $tickets->pluck('id'))
                ->update([
                    'status' => $markPaid ? RaffleTicketStatus::Paid->value : RaffleTicketStatus::Reserved->value,
                    'customer_id' => $customerId,
                    'buyer_name' => trim($buyerName),
                    'buyer_phone' => trim($buyerPhone),
                    'reserved_at' => $now,
                    'paid_at' => $markPaid ? $now : null,
                    'updated_at' => $now,
                ]);
        });
    }

    public function markPaid(RaffleTicket $ticket): void
    {
        DB::transaction(function () use ($ticket): void {
            $freshTicket = RaffleTicket::query()->lockForUpdate()->findOrFail($ticket->id);
            $raffle = Raffle::query()->lockForUpdate()->findOrFail($freshTicket->raffle_id);

            if ($raffle->isDrawn()) {
                throw new DomainException('Esta rifa já foi sorteada.');
            }

            if ($freshTicket->status === RaffleTicketStatus::Available) {
                throw new DomainException('Este número ainda não foi reservado.');
            }

            $freshTicket->update([
                'status' => RaffleTicketStatus::Paid,
                'paid_at' => now(),
            ]);
        });
    }

    public function markAllBuyerTicketsPaid(Raffle $raffle, string $buyerPhone): int
    {
        return DB::transaction(function () use ($raffle, $buyerPhone): int {
            $freshRaffle = Raffle::query()->lockForUpdate()->findOrFail($raffle->id);

            if ($freshRaffle->isDrawn()) {
                throw new DomainException('Esta rifa já foi sorteada.');
            }

            return RaffleTicket::query()
                ->where('raffle_id', $freshRaffle->id)
                ->where('status', RaffleTicketStatus::Reserved->value)
                ->where('buyer_phone', $buyerPhone)
                ->update([
                    'status' => RaffleTicketStatus::Paid->value,
                    'paid_at' => now(),
                    'updated_at' => now(),
                ]);
        });
    }

    public function releaseTicket(RaffleTicket $ticket): void
    {
        DB::transaction(function () use ($ticket): void {
            $freshTicket = RaffleTicket::query()->lockForUpdate()->findOrFail($ticket->id);
            $raffle = Raffle::query()->lockForUpdate()->findOrFail($freshTicket->raffle_id);

            if ($raffle->isDrawn()) {
                throw new DomainException('Não é possível liberar números depois do sorteio.');
            }

            $freshTicket->update([
                'status' => RaffleTicketStatus::Available,
                'customer_id' => null,
                'buyer_name' => null,
                'buyer_phone' => null,
                'reserved_at' => null,
                'paid_at' => null,
            ]);
        });
    }

    public function draw(Raffle $raffle): RaffleTicket
    {
        return DB::transaction(function () use ($raffle): RaffleTicket {
            $freshRaffle = Raffle::query()->lockForUpdate()->findOrFail($raffle->id);

            if ($freshRaffle->isDrawn()) {
                throw new DomainException('Esta rifa já foi sorteada.');
            }

            $paidTickets = RaffleTicket::query()
                ->where('raffle_id', $freshRaffle->id)
                ->where('status', RaffleTicketStatus::Paid->value)
                ->orderBy('number')
                ->lockForUpdate()
                ->get();

            if ($paidTickets->isEmpty()) {
                throw new DomainException('Nenhum número está pago ainda. Marque pelo menos um número como pago antes de sortear.');
            }

            $winnerIndex = random_int(0, $paidTickets->count() - 1);
            /** @var RaffleTicket $winner */
            $winner = $paidTickets[$winnerIndex];

            $freshRaffle->update([
                'status' => RaffleStatus::Drawn,
                'winner_number' => $winner->number,
                'winner_name' => $winner->buyer_name,
                'winner_phone' => $winner->buyer_phone,
                'drawn_at' => now(),
            ]);

            return $winner;
        });
    }
}
