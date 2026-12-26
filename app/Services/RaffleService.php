<?php

namespace App\Services;

use App\Enums\RaffleStatus;
use App\Enums\RaffleTicketStatus;
use App\Models\Product;
use App\Models\Raffle;
use App\Models\RafflePrize;
use App\Models\RaffleTicket;
use DomainException;
use Illuminate\Support\Facades\DB;

class RaffleService
{
    /**
     * @param  array<int, string|array{description?: string, product_id?: ?int, prize_type?: string, quantity?: float|int, cost_cents?: int, sale_value_cents?: int}>  $prizes
     */
    public function createRaffle(
        string $title,
        int $ticketPriceCents,
        int $totalNumbers,
        string $drawDate,
        bool $isDemo = false,
        array $prizes = [],
        bool $allowRepeatWinners = false,
    ): Raffle {
        return DB::transaction(function () use ($title, $ticketPriceCents, $totalNumbers, $drawDate, $isDemo, $prizes, $allowRepeatWinners): Raffle {
            $raffle = Raffle::query()->create([
                'title' => trim($title),
                'ticket_price_cents' => max(100, $ticketPriceCents),
                'total_numbers' => max(2, min(1000, $totalNumbers)),
                'draw_date' => $drawDate,
                'status' => RaffleStatus::Open,
                'allow_repeat_winners' => $allowRepeatWinners,
                'is_demo' => $isDemo,
            ]);

            $calculator = app(RecipeCostCalculator::class);
            $normalizedPrizes = [];

            foreach ($prizes as $item) {
                if (is_string($item)) {
                    $desc = trim($item);
                    if ($desc === '') {
                        continue;
                    }
                    $normalizedPrizes[] = [
                        'product_id' => null,
                        'prize_type' => 'custom',
                        'description' => $desc,
                        'quantity' => 1.0,
                        'cost_cents' => 0,
                        'sale_value_cents' => 0,
                    ];

                    continue;
                }

                $productId = isset($item['product_id']) && (int) $item['product_id'] > 0 ? (int) $item['product_id'] : null;
                $quantity = max(0.01, (float) ($item['quantity'] ?? 1));
                $desc = trim((string) ($item['description'] ?? ''));
                $costCents = max(0, (int) ($item['cost_cents'] ?? 0));
                $saleValueCents = max(0, (int) ($item['sale_value_cents'] ?? 0));
                $prizeType = (string) ($item['prize_type'] ?? ($productId !== null ? 'product' : 'custom'));

                if ($productId !== null) {
                    $product = Product::query()->with('ingredients.ingredient')->find($productId);
                    if ($product !== null) {
                        if ($desc === '') {
                            $desc = $product->name;
                        }
                        if ($costCents === 0) {
                            $unitCost = $calculator->calculate($product)['unit_cost_cents'];
                            $costCents = (int) round($unitCost * $quantity);
                        }
                        if ($saleValueCents === 0) {
                            $saleValueCents = (int) round($product->price_cents * $quantity);
                        }
                    }
                }

                if ($desc === '') {
                    continue;
                }

                $normalizedPrizes[] = [
                    'product_id' => $productId,
                    'prize_type' => $prizeType,
                    'description' => $desc,
                    'quantity' => $quantity,
                    'cost_cents' => $costCents,
                    'sale_value_cents' => $saleValueCents,
                ];
            }

            if ($normalizedPrizes === []) {
                $normalizedPrizes[] = [
                    'product_id' => null,
                    'prize_type' => 'custom',
                    'description' => trim($title),
                    'quantity' => 1.0,
                    'cost_cents' => 0,
                    'sale_value_cents' => 0,
                ];
            }

            foreach ($normalizedPrizes as $idx => $prizeData) {
                RafflePrize::query()->create([
                    'raffle_id' => $raffle->id,
                    'position' => $idx + 1,
                    ...$prizeData,
                ]);
            }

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
        string $buyerPhone = '',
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

    public function markAllBuyerTicketsPaid(Raffle $raffle, ?string $buyerPhone, ?string $buyerName = null): int
    {
        return DB::transaction(function () use ($raffle, $buyerPhone, $buyerName): int {
            $freshRaffle = Raffle::query()->lockForUpdate()->findOrFail($raffle->id);

            if ($freshRaffle->isDrawn()) {
                throw new DomainException('Esta rifa já foi sorteada.');
            }

            $query = RaffleTicket::query()
                ->where('raffle_id', $freshRaffle->id)
                ->where('status', RaffleTicketStatus::Reserved->value);

            if (filled($buyerPhone)) {
                $query->where('buyer_phone', $buyerPhone);
            } elseif (filled($buyerName)) {
                $query->where('buyer_name', $buyerName)->where(function ($q): void {
                    $q->whereNull('buyer_phone')->orWhere('buyer_phone', '');
                });
            } else {
                return 0;
            }

            return $query->update([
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

    public function drawValidationError(Raffle $raffle, bool $includeReserved = false): ?string
    {
        if ($raffle->isDrawn()) {
            return 'Esta rifa já foi sorteada.';
        }

        $eligibleStatuses = $includeReserved
            ? [RaffleTicketStatus::Paid->value, RaffleTicketStatus::Reserved->value]
            : [RaffleTicketStatus::Paid->value];

        $eligibleTickets = $raffle->tickets()
            ->whereIn('status', $eligibleStatuses)
            ->get(['id', 'buyer_name', 'buyer_phone']);

        if ($eligibleTickets->isEmpty()) {
            return $includeReserved
                ? 'Nenhum número está pago ou reservado ainda.'
                : 'Nenhum número está pago ainda. Marque pelo menos um número como pago antes de sortear.';
        }

        $prizeCount = max(1, $raffle->prizes()->count());

        if ($raffle->allow_repeat_winners) {
            $eligibleCount = $eligibleTickets->count();
            if ($eligibleCount < $prizeCount) {
                return "Faltam números pagos: são {$prizeCount} prêmios, mas apenas {$eligibleCount} ".($eligibleCount === 1 ? 'número elegível.' : 'números elegíveis.');
            }

            return null;
        }

        $uniqueBuyers = $eligibleTickets
            ->map(fn (RaffleTicket $t): string => $this->buyerIdentity($t))
            ->unique()
            ->count();

        if ($uniqueBuyers < $prizeCount) {
            return "Faltam compradores: são {$prizeCount} prêmios sem repetir ganhador, mas apenas {$uniqueBuyers} ".($uniqueBuyers === 1 ? 'comprador elegível.' : 'compradores elegíveis.');
        }

        return null;
    }

    public function draw(Raffle $raffle, bool $includeReserved = false): RaffleTicket
    {
        return DB::transaction(function () use ($raffle, $includeReserved): RaffleTicket {
            $freshRaffle = Raffle::query()->lockForUpdate()->findOrFail($raffle->id);

            if ($freshRaffle->isDrawn()) {
                throw new DomainException('Esta rifa já foi sorteada.');
            }

            $eligibleStatuses = $includeReserved
                ? [RaffleTicketStatus::Paid->value, RaffleTicketStatus::Reserved->value]
                : [RaffleTicketStatus::Paid->value];

            $eligibleTickets = RaffleTicket::query()
                ->where('raffle_id', $freshRaffle->id)
                ->whereIn('status', $eligibleStatuses)
                ->orderBy('number')
                ->lockForUpdate()
                ->get();

            if ($eligibleTickets->isEmpty()) {
                throw new DomainException('Nenhum número está pago ainda. Marque pelo menos um número como pago antes de sortear.');
            }

            $prizes = $freshRaffle->prizes()->lockForUpdate()->get();
            if ($prizes->isEmpty()) {
                $prizes = collect([
                    RafflePrize::query()->create([
                        'raffle_id' => $freshRaffle->id,
                        'position' => 1,
                        'description' => $freshRaffle->title,
                    ]),
                ]);
            }

            $now = now();
            $pool = $eligibleTickets->values();
            $firstWinner = null;

            foreach ($prizes as $prize) {
                if ($pool->isEmpty()) {
                    throw new DomainException(
                        $freshRaffle->allow_repeat_winners
                            ? 'Não há números elegíveis suficientes para sortear todos os prêmios.'
                            : 'Não há compradores diferentes suficientes para sortear todos os prêmios sem repetir ganhador.',
                    );
                }

                $winnerIndex = random_int(0, $pool->count() - 1);
                /** @var RaffleTicket $winner */
                $winner = $pool[$winnerIndex];

                $prize->update([
                    'winner_number' => $winner->number,
                    'winner_name' => $winner->buyer_name,
                    'winner_phone' => $winner->buyer_phone,
                    'drawn_at' => $now,
                ]);

                if ($firstWinner === null) {
                    $firstWinner = $winner;
                }

                if ($freshRaffle->allow_repeat_winners) {
                    $pool = $pool->reject(fn (RaffleTicket $t): bool => $t->id === $winner->id)->values();
                } else {
                    $winnerIdentity = $this->buyerIdentity($winner);
                    $pool = $pool->reject(fn (RaffleTicket $t): bool => $this->buyerIdentity($t) === $winnerIdentity)->values();
                }
            }

            /** @var RaffleTicket $firstWinner */
            $freshRaffle->update([
                'status' => RaffleStatus::Drawn,
                'winner_number' => $firstWinner->number,
                'winner_name' => $firstWinner->buyer_name,
                'winner_phone' => $firstWinner->buyer_phone,
                'drawn_at' => $now,
            ]);

            return $firstWinner;
        });
    }

    private function buyerIdentity(RaffleTicket $ticket): string
    {
        $phone = preg_replace('/\D+/', '', (string) $ticket->buyer_phone) ?? '';
        if ($phone !== '') {
            return 'phone:'.$phone;
        }

        return 'name:'.mb_strtolower(trim((string) $ticket->buyer_name));
    }
}
