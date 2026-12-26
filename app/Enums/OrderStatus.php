<?php

namespace App\Enums;

enum OrderStatus: string
{
    case Pending = 'pending';
    case Confirmed = 'confirmed';
    case Preparing = 'preparing';
    case Ready = 'ready';
    case Delivered = 'delivered';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Pedido',
            self::Confirmed => 'Confirmado',
            self::Preparing => 'Em preparo',
            self::Ready => 'Pronto',
            self::Delivered => 'Entregue',
            self::Cancelled => 'Cancelado',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Pending => 'bg-bakery-surface-muted text-bakery-muted',
            self::Confirmed => 'bg-bakery-accent-soft text-bakery-accent',
            self::Preparing => 'bg-bakery-warning-soft text-bakery-warning',
            self::Ready => 'bg-bakery-success-soft text-bakery-success',
            self::Delivered => 'bg-bakery-success-soft text-bakery-success',
            self::Cancelled => 'bg-bakery-danger-soft text-bakery-danger',
        };
    }

    public function nextStatus(): ?self
    {
        return match ($this) {
            self::Pending => self::Confirmed,
            self::Confirmed => self::Preparing,
            self::Preparing => self::Ready,
            self::Ready => self::Delivered,
            self::Delivered, self::Cancelled => null,
        };
    }

    public function stepIndex(): int
    {
        return match ($this) {
            self::Pending => 0,
            self::Confirmed => 1,
            self::Preparing => 2,
            self::Ready => 3,
            self::Delivered => 4,
            self::Cancelled => -1,
        };
    }

    /**
     * @return array<int, self>
     */
    public static function pipeline(): array
    {
        return [
            self::Pending,
            self::Confirmed,
            self::Preparing,
            self::Ready,
            self::Delivered,
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return [
            self::Pending->value => 'Pedido (aguardando sinal)',
            self::Confirmed->value => 'Confirmado',
            self::Preparing->value => 'Em preparo',
            self::Ready->value => 'Pronto',
            self::Delivered->value => 'Entregue',
            self::Cancelled->value => 'Cancelado',
        ];
    }
}
