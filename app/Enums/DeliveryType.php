<?php

namespace App\Enums;

enum DeliveryType: string
{
    case Pickup = 'pickup';
    case Delivery = 'delivery';

    public function label(): string
    {
        return match ($this) {
            self::Pickup => 'Retirada',
            self::Delivery => 'Entrega',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return [
            self::Pickup->value => 'Cliente retira',
            self::Delivery->value => 'Entrega no endereço',
        ];
    }
}
