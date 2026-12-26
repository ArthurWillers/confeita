<?php

namespace App\Support;

final class Money
{
    /**
     * Format integer cents as Brazilian Real string (e.g. "R$ 12,50").
     */
    public static function format(int $cents): string
    {
        $prefix = $cents < 0 ? '-R$ ' : 'R$ ';

        return $prefix.number_format(abs($cents) / 100, 2, ',', '.');
    }

    /**
     * Format integer cents as plain decimal input value (e.g. "12,50").
     */
    public static function toInput(int $cents): string
    {
        return number_format($cents / 100, 2, ',', '.');
    }

    /**
     * Parse a pt-BR or numeric money value into integer cents.
     */
    public static function parseToCents(string|int|float|null $value): int
    {
        if ($value === null || $value === '') {
            return 0;
        }

        if (is_int($value)) {
            return $value;
        }

        if (is_float($value)) {
            return (int) round($value * 100);
        }

        $clean = trim(str_replace(['R$', 'r$', ' '], '', $value));
        $clean = preg_replace('/[^0-9,.\-]/', '', $clean) ?? '';

        if ($clean === '' || $clean === '-') {
            return 0;
        }

        $lastComma = strrpos($clean, ',');
        $lastDot = strrpos($clean, '.');

        if ($lastComma !== false && $lastDot !== false) {
            if ($lastComma > $lastDot) {
                $clean = str_replace('.', '', $clean);
                $clean = str_replace(',', '.', $clean);
            } else {
                $clean = str_replace(',', '', $clean);
            }
        } elseif ($lastComma !== false) {
            $clean = str_replace(',', '.', $clean);
        }

        return (int) round(((float) $clean) * 100);
    }
}
