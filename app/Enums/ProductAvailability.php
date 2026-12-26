<?php

namespace App\Enums;

enum ProductAvailability: string
{
    case Available = 'available';
    case OrderOnly = 'order_only';

    public function label(): string
    {
        return match ($this) {
            self::Available => 'Disponível',
            self::OrderOnly => 'Só encomenda',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return [
            self::Available->value => 'Disponível (sai no cardápio)',
            self::OrderOnly->value => 'Só por encomenda',
        ];
    }
}
