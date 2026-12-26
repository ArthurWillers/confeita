<?php

namespace App\Enums;

enum RaffleTicketStatus: string
{
    case Available = 'available';
    case Reserved = 'reserved';
    case Paid = 'paid';

    public function label(): string
    {
        return match ($this) {
            self::Available => 'Livre',
            self::Reserved => 'Reservado',
            self::Paid => 'Pago',
        };
    }
}
