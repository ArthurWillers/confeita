<?php

namespace App\Enums;

enum RaffleStatus: string
{
    case Open = 'open';
    case Drawn = 'drawn';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'Aberta',
            self::Drawn => 'Sorteada',
        };
    }
}
