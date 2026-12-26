<?php

namespace App\Models;

use App\Enums\DeliveryType;
use App\Enums\OrderStatus;
use App\Services\StockService;
use Database\Factories\OrderFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $customer_id
 * @property Carbon $delivery_at
 * @property DeliveryType $delivery_type
 * @property string|null $delivery_address
 * @property OrderStatus $status
 * @property int $total_cents
 * @property int $deposit_cents
 * @property Carbon|null $deposit_paid_at
 * @property Carbon|null $balance_paid_at
 * @property string|null $notes
 * @property array<int, array{from: string, to: string, at: string}>|null $status_history
 * @property bool $is_demo
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Customer $customer
 * @property-read Collection<int, OrderItem> $items
 */
#[Fillable([
    'customer_id',
    'delivery_at',
    'delivery_type',
    'delivery_address',
    'status',
    'total_cents',
    'deposit_cents',
    'deposit_paid_at',
    'balance_paid_at',
    'notes',
    'status_history',
    'is_demo',
])]
class Order extends Model
{
    /** @use HasFactory<OrderFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'delivery_at' => 'datetime',
            'delivery_type' => DeliveryType::class,
            'status' => OrderStatus::class,
            'total_cents' => 'integer',
            'deposit_cents' => 'integer',
            'deposit_paid_at' => 'datetime',
            'balance_paid_at' => 'datetime',
            'status_history' => 'array',
            'is_demo' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * @return HasMany<OrderItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function remainingCents(): int
    {
        if ($this->status === OrderStatus::Cancelled || $this->balance_paid_at !== null) {
            return 0;
        }

        if ($this->deposit_paid_at !== null) {
            return max(0, $this->total_cents - $this->deposit_cents);
        }

        return $this->total_cents;
    }

    public function isDepositPaid(): bool
    {
        return $this->deposit_paid_at !== null;
    }

    public function isBalancePaid(): bool
    {
        return $this->balance_paid_at !== null;
    }

    public function transitionTo(OrderStatus $newStatus): void
    {
        if ($this->status === $newStatus) {
            return;
        }

        $history = is_array($this->status_history) ? $this->status_history : [];
        $history[] = [
            'from' => $this->status->value,
            'to' => $newStatus->value,
            'at' => now('America/Sao_Paulo')->toIso8601String(),
        ];

        $this->update([
            'status' => $newStatus,
            'status_history' => $history,
        ]);

        if (in_array($newStatus, [OrderStatus::Preparing, OrderStatus::Ready, OrderStatus::Delivered], true)) {
            app(StockService::class)->deductForOrder($this);
        }
    }
}
