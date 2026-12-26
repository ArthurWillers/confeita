<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\RaffleTicketStatus;
use App\Models\Customer;
use App\Models\Ingredient;
use App\Models\IngredientPurchase;
use App\Models\Order;
use App\Models\Product;
use App\Models\Raffle;
use App\Models\RaffleTicket;
use App\Models\Supplier;
use Illuminate\Console\Command;

class CleanTestDataCommand extends Command
{
    protected $signature = 'confeita:clean-test-data';

    protected $description = 'Remove registros marcados como TESTE/QA ou demo e duplicados exatos, preservando registros ambíguos';

    public function handle(): int
    {
        $removed = [
            'orders' => 0,
            'customers' => 0,
            'products' => 0,
            'purchases' => 0,
            'suppliers' => 0,
            'ingredients' => 0,
            'raffles' => 0,
            'raffle_tickets_reset' => 0,
        ];

        $isMarked = static function (?string $value): bool {
            if ($value === null || trim($value) === '') {
                return false;
            }

            return preg_match('/\b(teste|qa)\b/i', $value) === 1;
        };

        $testCustomerIds = Customer::query()
            ->get(['id', 'name', 'is_demo'])
            ->filter(fn (Customer $c): bool => $c->is_demo || $isMarked($c->name))
            ->pluck('id')
            ->all();

        $removed['orders'] += Order::query()
            ->where(function ($q) use ($testCustomerIds): void {
                $q->where('is_demo', true);
                if ($testCustomerIds !== []) {
                    $q->orWhereIn('customer_id', $testCustomerIds);
                }
            })
            ->delete();

        $removed['customers'] += Customer::query()
            ->whereIn('id', $testCustomerIds)
            ->delete();

        // Duplicados exatos de cliente (mesmo nome e telefone em minúsculas)
        $seenCustomers = [];
        foreach (Customer::query()->orderBy('id')->get() as $customer) {
            $key = mb_strtolower(trim($customer->name)).'|'.preg_replace('/\D+/', '', (string) $customer->phone);
            if (isset($seenCustomers[$key])) {
                $customer->delete();
                $removed['customers']++;
            } else {
                $seenCustomers[$key] = $customer->id;
            }
        }

        $testProductIds = Product::query()
            ->get(['id', 'name', 'is_demo'])
            ->filter(fn (Product $p): bool => $p->is_demo || $isMarked($p->name))
            ->pluck('id')
            ->all();

        $removed['products'] += Product::query()->whereIn('id', $testProductIds)->delete();

        $testSupplierIds = Supplier::query()
            ->get(['id', 'name'])
            ->filter(fn (Supplier $s): bool => $isMarked($s->name))
            ->pluck('id')
            ->all();

        $testIngredientIds = Ingredient::query()
            ->get(['id', 'name', 'is_demo'])
            ->filter(fn (Ingredient $i): bool => $i->is_demo || $isMarked($i->name))
            ->pluck('id')
            ->all();

        $removed['purchases'] += IngredientPurchase::query()
            ->where(function ($q) use ($testSupplierIds, $testIngredientIds): void {
                if ($testSupplierIds !== []) {
                    $q->orWhereIn('supplier_id', $testSupplierIds);
                }
                if ($testIngredientIds !== []) {
                    $q->orWhereIn('ingredient_id', $testIngredientIds);
                }
            })
            ->delete();

        $removed['suppliers'] += Supplier::query()->whereIn('id', $testSupplierIds)->delete();
        $removed['ingredients'] += Ingredient::query()->whereIn('id', $testIngredientIds)->delete();

        $testRaffleIds = Raffle::query()
            ->get(['id', 'title', 'is_demo'])
            ->filter(fn (Raffle $r): bool => $r->is_demo || $isMarked($r->title))
            ->pluck('id')
            ->all();

        $removed['raffles'] += Raffle::query()->whereIn('id', $testRaffleIds)->delete();

        $testTicketIds = RaffleTicket::query()
            ->where('status', '!=', RaffleTicketStatus::Available->value)
            ->get(['id', 'buyer_name'])
            ->filter(fn (RaffleTicket $ticket): bool => $isMarked($ticket->buyer_name))
            ->pluck('id')
            ->all();

        if ($testTicketIds !== []) {
            $removed['raffle_tickets_reset'] = RaffleTicket::query()
                ->whereIn('id', $testTicketIds)
                ->update([
                    'status' => RaffleTicketStatus::Available->value,
                    'customer_id' => null,
                    'buyer_name' => null,
                    'buyer_phone' => null,
                    'reserved_at' => null,
                    'paid_at' => null,
                ]);
        }

        $this->info('Limpeza concluída:');
        foreach ($removed as $label => $count) {
            $this->line("- {$label}: {$count} removido(s)");
        }

        $remainingRaffles = Raffle::query()->pluck('title')->all();
        if ($remainingRaffles !== []) {
            $this->warn('Rifas mantidas (sem marcação TESTE/QA, revisar manualmente): '.implode(', ', $remainingRaffles));
        }

        return self::SUCCESS;
    }
}
