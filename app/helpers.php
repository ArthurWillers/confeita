<?php

declare(strict_types=1);

use App\Helpers\BrazilianContactHelper;
use App\Helpers\DateHelper;
use App\Helpers\DigitsHelper;
use App\Support\Money;

if (! function_exists('formatDate')) {
    function formatDate(string|DateTimeInterface|null $date): string
    {
        return DateHelper::format($date);
    }
}

if (! function_exists('formatShort')) {
    function formatShort(string|DateTimeInterface|null $date): string
    {
        return DateHelper::formatShort($date);
    }
}

if (! function_exists('formatDateTime')) {
    function formatDateTime(string|DateTimeInterface|null $date): string
    {
        return DateHelper::formatDateTime($date);
    }
}

if (! function_exists('formatRelative')) {
    function formatRelative(string|DateTimeInterface|null $date): string
    {
        return DateHelper::formatRelative($date);
    }
}

if (! function_exists('formatMonthYear')) {
    function formatMonthYear(string|DateTimeInterface|null $date): string
    {
        return DateHelper::formatMonthYear($date);
    }
}

if (! function_exists('formatMonthYearFull')) {
    function formatMonthYearFull(string|DateTimeInterface|null $date): string
    {
        return DateHelper::formatMonthYearFull($date);
    }
}

if (! function_exists('formatMoney')) {
    function formatMoney(int $cents): string
    {
        return Money::format($cents);
    }
}

if (! function_exists('formatPhone')) {
    function formatPhone(?string $value): string
    {
        return BrazilianContactHelper::formatPhone($value);
    }
}

if (! function_exists('unmask')) {
    function unmask(?string $value): string
    {
        return DigitsHelper::only($value);
    }
}
