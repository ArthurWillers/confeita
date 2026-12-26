<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Str;

final class PixKeyValidator
{
    /**
     * Detect the Pix key type and return its normalized value, or null if invalid.
     *
     * @return array{type: string, label: string, normalized: string}|null
     */
    public static function parse(?string $rawKey): ?array
    {
        $key = trim((string) $rawKey);

        if ($key === '') {
            return null;
        }

        // 1. Chave aleatória (UUID / EVP)
        if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $key) === 1) {
            return [
                'type' => 'evp',
                'label' => 'Chave aleatória',
                'normalized' => strtolower($key),
            ];
        }

        // 2. E-mail
        if (str_contains($key, '@')) {
            if (strlen($key) <= 77 && filter_var($key, FILTER_VALIDATE_EMAIL) !== false) {
                return [
                    'type' => 'email',
                    'label' => 'E-mail',
                    'normalized' => strtolower($key),
                ];
            }

            return null;
        }

        // 3. Telefone com +55 e DDD (+5511999998888)
        if (str_starts_with($key, '+')) {
            $digits = preg_replace('/\D+/', '', $key) ?? '';
            if (preg_match('/^55([1-9][0-9])9?\d{8}$/', $digits) === 1) {
                return [
                    'type' => 'phone',
                    'label' => 'Telefone',
                    'normalized' => '+'.$digits,
                ];
            }

            return null;
        }

        // 4. CPF (11 dígitos) ou CNPJ (14 dígitos)
        $digits = preg_replace('/\D+/', '', $key) ?? '';

        if (strlen($digits) === 11 && self::isValidCpf($digits)) {
            return [
                'type' => 'cpf',
                'label' => 'CPF',
                'normalized' => $digits,
            ];
        }

        if (strlen($digits) === 14 && self::isValidCnpj($digits)) {
            return [
                'type' => 'cnpj',
                'label' => 'CNPJ',
                'normalized' => $digits,
            ];
        }

        return null;
    }

    public static function errorMessage(?string $rawKey): string
    {
        $key = trim((string) $rawKey);
        $digits = preg_replace('/\D+/', '', $key) ?? '';

        if (preg_match('/^\d{10,11}$/', $digits) === 1 && ! self::isValidCpf($digits)) {
            return 'Se for telefone, informe com +55 e DDD (ex: +5511999998888). Se for CPF, confira os dígitos.';
        }

        return 'Informe uma chave Pix válida: CPF, CNPJ, e-mail, telefone com +55 e DDD (ex: +5511999998888) ou chave aleatória.';
    }

    public static function isRealName(?string $value): bool
    {
        $trimmed = trim((string) $value);

        return preg_match('/\p{L}{2,}/u', $trimmed) === 1;
    }

    public static function isRealCity(?string $value): bool
    {
        $trimmed = trim((string) $value);

        if (preg_match('/\p{L}{2,}/u', $trimmed) !== 1) {
            return false;
        }

        $normalized = strtolower(Str::ascii($trimmed));

        return ! in_array($normalized, ['brasil', 'brazil', 'br', 'cidade', 'nao informada'], true);
    }

    public static function previewMerchantName(?string $value): string
    {
        $ascii = Str::ascii(trim((string) $value));
        $clean = strtoupper(preg_replace('/[^A-Za-z0-9 ]/', '', $ascii) ?? '');
        $clean = trim(preg_replace('/\s+/', ' ', $clean) ?? '');

        return $clean !== '' ? substr($clean, 0, 25) : 'CONFEITA';
    }

    public static function previewCity(?string $value): string
    {
        $ascii = Str::ascii(trim((string) $value));
        $clean = strtoupper(preg_replace('/[^A-Za-z0-9 ]/', '', $ascii) ?? '');
        $clean = trim(preg_replace('/\s+/', ' ', $clean) ?? '');

        return $clean !== '' ? substr($clean, 0, 15) : '';
    }

    private static function isValidCpf(string $cpf): bool
    {
        if (strlen($cpf) !== 11 || preg_match('/^(\d)\1{10}$/', $cpf) === 1) {
            return false;
        }

        for ($t = 9; $t < 11; $t++) {
            $sum = 0;
            for ($c = 0; $c < $t; $c++) {
                $sum += (int) $cpf[$c] * (($t + 1) - $c);
            }
            $digit = ((10 * $sum) % 11) % 10;
            if ((int) $cpf[$t] !== $digit) {
                return false;
            }
        }

        return true;
    }

    private static function isValidCnpj(string $cnpj): bool
    {
        if (strlen($cnpj) !== 14 || preg_match('/^(\d)\1{13}$/', $cnpj) === 1) {
            return false;
        }

        $weights1 = [5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2];
        $weights2 = [6, 5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2];

        $sum1 = 0;
        for ($i = 0; $i < 12; $i++) {
            $sum1 += (int) $cnpj[$i] * $weights1[$i];
        }
        $rem1 = $sum1 % 11;
        $d1 = $rem1 < 2 ? 0 : 11 - $rem1;

        if ((int) $cnpj[12] !== $d1) {
            return false;
        }

        $sum2 = 0;
        for ($i = 0; $i < 13; $i++) {
            $sum2 += (int) $cnpj[$i] * $weights2[$i];
        }
        $rem2 = $sum2 % 11;
        $d2 = $rem2 < 2 ? 0 : 11 - $rem2;

        return (int) $cnpj[13] === $d2;
    }
}
