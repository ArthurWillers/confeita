<?php

namespace App\Console\Commands;

use App\Enums\OrderStatus;
use App\Models\Order;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class CheckDailyReminders extends Command
{
    protected $signature = 'confeita:daily-reminders';

    protected $description = 'Registra resumo diário de encomendas do dia e sinais pendentes';

    public function handle(): int
    {
        $todayCount = Order::query()
            ->whereDate('delivery_at', today())
            ->where('status', '!=', OrderStatus::Cancelled->value)
            ->count();

        $pendingDeposits = Order::query()
            ->where('status', '!=', OrderStatus::Cancelled->value)
            ->where('deposit_cents', '>', 0)
            ->whereNull('deposit_paid_at')
            ->count();

        Log::info('Confeita daily reminders', [
            'date' => today()->toDateString(),
            'orders_today' => $todayCount,
            'pending_deposits' => $pendingDeposits,
        ]);

        $this->info("Hoje: {$todayCount} encomenda(s). Sinais pendentes: {$pendingDeposits}.");

        return self::SUCCESS;
    }
}
