<?php

namespace App\Services;

use App\Enums\DeliveryType;
use App\Enums\OrderStatus;
use App\Enums\ProductAvailability;
use App\Enums\ProductUnit;
use App\Models\BakerySetting;
use App\Models\Customer;
use App\Models\Ingredient;
use App\Models\IngredientPurchase;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Raffle;
use App\Models\RafflePrize;
use App\Models\RaffleTicket;
use App\Models\RecipeIngredient;
use App\Models\StockMovement;
use App\Models\Supplier;
use Illuminate\Support\Facades\DB;

class DemoDataManager
{
    public function seed(): void
    {
        $setting = BakerySetting::current();

        if (Customer::query()->where('is_demo', true)->doesntExist()) {
            $customers = [
                ['name' => 'Ana Paula Souza', 'phone' => '11991234567', 'notes' => 'Prefere bolo pouco doce', 'birthday' => '1988-05-14'],
                ['name' => 'Carla Mendes', 'phone' => '11992345678', 'notes' => 'Sempre pede brigadeiro tradicional', 'birthday' => '1992-09-02'],
                ['name' => 'Juliana Costa', 'phone' => '11993456789', 'notes' => 'Sem lactose', 'birthday' => null],
                ['name' => 'Fernanda Lima', 'phone' => '11994567890', 'notes' => 'Retira sempre às 16h', 'birthday' => '1985-11-23'],
                ['name' => 'Beatriz Rocha', 'phone' => '11995678901', 'notes' => 'Cliente de aniversário todo mês', 'birthday' => null],
                ['name' => 'Roberto Alves', 'phone' => '11996789012', 'notes' => 'Encomenda para escritório', 'birthday' => '1980-03-10'],
            ];

            foreach ($customers as $data) {
                Customer::query()->create([...$data, 'is_demo' => true]);
            }
        }

        if (Product::query()->where('is_demo', true)->doesntExist()) {
            $products = [
                [
                    'name' => 'Bolo de chocolate com brigadeiro',
                    'description' => 'Massa úmida de chocolate 50% com recheio e cobertura de brigadeiro cremoso.',
                    'price_cents' => 8500,
                    'unit' => ProductUnit::Quilo,
                    'availability' => ProductAvailability::Available,
                    'min_lead_days' => 2,
                    'packaging_cost_cents' => 600,
                    'energy_cost_cents' => 450,
                    'yield_quantity' => 1,
                    'ingredients' => [
                        ['name' => 'Farinha, açúcar e ovos', 'quantity_label' => '1 massa', 'cost_cents' => 950],
                        ['name' => 'Cacau em pó 50%', 'quantity_label' => '100 g', 'cost_cents' => 650],
                        ['name' => 'Leite condensado', 'quantity_label' => '2 latas', 'cost_cents' => 1500],
                        ['name' => 'Creme de leite e manteiga', 'quantity_label' => '1 un', 'cost_cents' => 600],
                    ],
                ],
                [
                    'name' => 'Bolo de cenoura com calda',
                    'description' => 'Receita caseira com cobertura generosa de chocolate.',
                    'price_cents' => 5500,
                    'unit' => ProductUnit::Unidade,
                    'availability' => ProductAvailability::Available,
                    'min_lead_days' => 1,
                    'packaging_cost_cents' => 350,
                    'energy_cost_cents' => 350,
                    'yield_quantity' => 1,
                    'ingredients' => [
                        ['name' => 'Cenoura, ovos e óleo', 'quantity_label' => '1 receita', 'cost_cents' => 700],
                        ['name' => 'Farinha e açúcar', 'quantity_label' => '1 receita', 'cost_cents' => 500],
                        ['name' => 'Cobertura de chocolate', 'quantity_label' => '1 calda', 'cost_cents' => 800],
                    ],
                ],
                [
                    'name' => 'Brigadeiro gourmet tradicional',
                    'description' => 'Enrolado à mão com granulado nobre.',
                    'price_cents' => 14000,
                    'unit' => ProductUnit::Cento,
                    'availability' => ProductAvailability::Available,
                    'min_lead_days' => 2,
                    'packaging_cost_cents' => 900,
                    'energy_cost_cents' => 400,
                    'yield_quantity' => 1,
                    'ingredients' => [
                        ['name' => 'Leite condensado', 'quantity_label' => '4 latas', 'cost_cents' => 3000],
                        ['name' => 'Chocolate em pó 50%', 'quantity_label' => '160 g', 'cost_cents' => 1000],
                        ['name' => 'Granulado nobre', 'quantity_label' => '350 g', 'cost_cents' => 1400],
                    ],
                ],
                [
                    'name' => 'Torta de limão siciliano',
                    'description' => 'Base crocante, creme azedinho e merengue maçaricado.',
                    'price_cents' => 9500,
                    'unit' => ProductUnit::Unidade,
                    'availability' => ProductAvailability::Available,
                    'min_lead_days' => 2,
                    'packaging_cost_cents' => 550,
                    'energy_cost_cents' => 400,
                    'yield_quantity' => 1,
                    'ingredients' => [
                        ['name' => 'Biscoito e manteiga', 'quantity_label' => '1 base', 'cost_cents' => 900],
                        ['name' => 'Leite condensado e creme', 'quantity_label' => '2 latas', 'cost_cents' => 1900],
                        ['name' => 'Limões sicilianos', 'quantity_label' => '4 un', 'cost_cents' => 800],
                    ],
                ],
                [
                    'name' => 'Bolo decorado pasta americana',
                    'description' => 'Personalizado sob encomenda com tema e frase.',
                    'price_cents' => 14500,
                    'unit' => ProductUnit::Quilo,
                    'availability' => ProductAvailability::OrderOnly,
                    'min_lead_days' => 5,
                    'packaging_cost_cents' => 800,
                    'energy_cost_cents' => 550,
                    'yield_quantity' => 1,
                    'ingredients' => [
                        ['name' => 'Massa e recheio especial', 'quantity_label' => '1 kg', 'cost_cents' => 3800],
                        ['name' => 'Pasta americana e corantes', 'quantity_label' => '400 g', 'cost_cents' => 1600],
                    ],
                ],
                [
                    'name' => 'Caixa com 12 docinhos sortidos',
                    'description' => 'Brigadeiro, beijinho e ninho com nutella.',
                    'price_cents' => 3800,
                    'unit' => ProductUnit::Unidade,
                    'availability' => ProductAvailability::Available,
                    'min_lead_days' => 1,
                    'packaging_cost_cents' => 400,
                    'energy_cost_cents' => 150,
                    'yield_quantity' => 1,
                    'ingredients' => [
                        ['name' => 'Massa dos docinhos', 'quantity_label' => '12 un', 'cost_cents' => 1100],
                        ['name' => 'Confeitos e nutella', 'quantity_label' => '1 caixa', 'cost_cents' => 450],
                    ],
                ],
            ];

            foreach ($products as $data) {
                $ingredients = $data['ingredients'];
                unset($data['ingredients']);

                $product = Product::query()->create([...$data, 'is_demo' => true]);

                foreach ($ingredients as $ingredient) {
                    $product->ingredients()->create($ingredient);
                }
            }
        }

        if (Order::query()->where('is_demo', true)->doesntExist()) {
            $customers = Customer::query()->where('is_demo', true)->orderBy('id')->get();
            $products = Product::query()->where('is_demo', true)->orderBy('id')->get();

            if ($customers->count() >= 4 && $products->count() >= 4) {
                $sampleOrders = [
                    ['customer' => 0, 'product' => 0, 'qty' => 2, 'days' => 0, 'time' => '15:00', 'type' => DeliveryType::Pickup, 'status' => OrderStatus::Confirmed, 'paid' => true, 'note' => 'Escrever Parabéns Ana'],
                    ['customer' => 1, 'product' => 2, 'qty' => 1, 'days' => 0, 'time' => '17:30', 'type' => DeliveryType::Delivery, 'status' => OrderStatus::Ready, 'paid' => false, 'note' => 'Metade beijinho'],
                    ['customer' => 2, 'product' => 3, 'qty' => 1, 'days' => 1, 'time' => '14:00', 'type' => DeliveryType::Pickup, 'status' => OrderStatus::Pending, 'paid' => false, 'note' => null],
                    ['customer' => 3, 'product' => 1, 'qty' => 2, 'days' => -2, 'time' => '16:00', 'type' => DeliveryType::Pickup, 'status' => OrderStatus::Delivered, 'paid' => true, 'note' => null],
                    ['customer' => 0, 'product' => 5, 'qty' => 3, 'days' => -5, 'time' => '11:00', 'type' => DeliveryType::Delivery, 'status' => OrderStatus::Delivered, 'paid' => true, 'note' => null],
                ];

                foreach ($sampleOrders as $row) {
                    $customer = $customers[$row['customer']];
                    $product = $products[$row['product']];
                    $subtotal = $product->price_cents * $row['qty'];
                    $deposit = (int) round($subtotal / 2);

                    $order = Order::query()->create([
                        'customer_id' => $customer->id,
                        'delivery_at' => today()->addDays($row['days'])->setTimeFromTimeString($row['time']),
                        'delivery_type' => $row['type'],
                        'delivery_address' => $row['type'] === DeliveryType::Delivery ? 'Rua das Flores, 120 — Centro' : null,
                        'status' => $row['status'],
                        'total_cents' => $subtotal,
                        'deposit_cents' => $deposit,
                        'deposit_paid_at' => $row['paid'] ? now()->subDay() : null,
                        'is_demo' => true,
                    ]);

                    $order->items()->create([
                        'product_id' => $product->id,
                        'product_name' => $product->name,
                        'unit' => $product->unit->value,
                        'quantity' => $row['qty'],
                        'unit_price_cents' => $product->price_cents,
                        'subtotal_cents' => $subtotal,
                        'notes' => $row['note'],
                    ]);
                }
            }
        }

        if (Raffle::query()->where('is_demo', true)->doesntExist()) {
            $raffleService = app(RaffleService::class);
            $raffle = $raffleService->createRaffle(
                title: 'Pix premiado de R$ 200',
                ticketPriceCents: 1000,
                totalNumbers: 40,
                drawDate: today()->addDays(10)->toDateString(),
                isDemo: true,
            );
            $raffleService->reserveTickets($raffle, [3, 7, 15], 'Ana Paula Souza', '11991234567', markPaid: true);
            $raffleService->reserveTickets($raffle, [12, 22], 'Carla Mendes', '11992345678', markPaid: true);
            $raffleService->reserveTickets($raffle, [9, 18], 'Juliana Costa', '11993456789', markPaid: false);
        }

        $setting->update(['is_demo_seeded' => true]);
    }

    public function hasRealData(): bool
    {
        return Order::query()->where('is_demo', false)->exists()
            || Customer::query()->where('is_demo', false)->exists();
    }

    public function clear(): void
    {
        Raffle::query()->where('is_demo', true)->delete();
        Order::query()->where('is_demo', true)->delete();
        Product::query()->where('is_demo', true)->delete();
        Customer::query()->where('is_demo', true)->delete();

        BakerySetting::current()->update(['is_demo_seeded' => false]);
    }

    /**
     * Limpa todos os dados de negócio durante o onboarding inicial para garantir base vazia.
     */
    public function clearAllForFreshOnboarding(): void
    {
        DB::transaction(function (): void {
            RafflePrize::query()->delete();
            RaffleTicket::query()->delete();
            Raffle::query()->delete();
            OrderItem::query()->delete();
            Order::query()->delete();
            StockMovement::query()->delete();
            IngredientPurchase::query()->delete();
            RecipeIngredient::query()->delete();
            Product::query()->delete();
            Ingredient::query()->delete();
            Supplier::query()->delete();
            Customer::query()->delete();

            BakerySetting::current()->update(['is_demo_seeded' => false]);
        });
    }
}
