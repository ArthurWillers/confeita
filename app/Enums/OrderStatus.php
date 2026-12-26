<?php

namespace App\Enums;

enum OrderStatus: string
{
    case Pending = 'pending';
    case Confirmed = 'confirmed';
    case Ready = 'ready';
    case Delivered = 'delivered';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Pedido',
            self::Confirmed => 'Confirmado',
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
            self::Ready => 'bg-bakery-warning-soft text-bakery-warning',
            self::Delivered => 'bg-bakery-success-soft text-bakery-success',
            self::Cancelled => 'bg-bakery-danger-soft text-bakery-danger',
        };
    }

    public function nextStatus(): ?self
    {
        return match ($this) {
            self::Pending => self::Confirmed,
            self::Confirmed => self::Ready,
            self::Ready => self::Delivered,
            self::Delivered, self::Cancelled => null,
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return [
            self::Pending->value => 'Pedido',
            self::Confirmed->value => 'Confirmado',
            self::Ready->value => 'Pronto',
            self::Delivered->value => 'Entregue',
            self::Cancelled->value => 'Cancelado',
        ];
    }
}
