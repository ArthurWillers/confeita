<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Models\BakerySetting;
use App\Models\Order;
use Carbon\CarbonInterface;

class OrderCapacityChecker
{
    /**
     * @return array{count: int, limit: int, remaining: int, is_full: bool}
     */
    public function check(CarbonInterface $date, ?int $ignoreOrderId = null): array
    {
        $limit = max(1, BakerySetting::current()->daily_order_limit);

        $count = Order::query()
            ->whereDate('delivery_at', $date->toDateString())
            ->where('status', '!=', OrderStatus::Cancelled->value)
            ->when($ignoreOrderId !== null, fn ($q) => $q->whereKeyNot($ignoreOrderId))
            ->count();

        $remaining = max(0, $limit - $count);

        return [
            'count' => $count,
            'limit' => $limit,
            'remaining' => $remaining,
            'is_full' => $count >= $limit,
        ];
    }
}
