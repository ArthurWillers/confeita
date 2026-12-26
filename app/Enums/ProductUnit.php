<?php

namespace App\Enums;

enum ProductUnit: string
{
    case Unidade = 'un';
    case Quilo = 'kg';
    case Cento = 'cento';

    public function label(): string
    {
        return match ($this) {
            self::Unidade => 'unidade',
            self::Quilo => 'kg',
            self::Cento => 'cento',
        };
    }

    public function shortLabel(): string
    {
        return match ($this) {
            self::Unidade => 'un',
            self::Quilo => 'kg',
            self::Cento => 'cento',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return [
            self::Unidade->value => 'Unidade (un)',
            self::Quilo->value => 'Quilo (kg)',
            self::Cento->value => 'Cento (100 un)',
        ];
    }
}
