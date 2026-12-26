<?php

declare(strict_types=1);

namespace App\Helpers;

use Carbon\Carbon;
use DateTimeInterface;
use Illuminate\Support\Str;

final class DateHelper
{
    public static function format(string|DateTimeInterface|null $date): string
    {
        if (blank($date)) {
            return '-';
        }

        return self::parse($date)->isoFormat('D [de] MMMM [de] YYYY');
    }

    public static function formatShort(string|DateTimeInterface|null $date): string
    {
        if (blank($date)) {
            return '-';
        }

        return self::parse($date)->isoFormat('DD/MM/YYYY');
    }

    public static function formatWeekday(string|DateTimeInterface|null $date): string
    {
        if (blank($date)) {
            return '-';
        }

        return Str::ucfirst(self::parse($date)->isoFormat('dddd'));
    }

    public static function formatRelative(string|DateTimeInterface|null $date): string
    {
        if (blank($date)) {
            return '-';
        }

        return self::parse($date)->diffForHumans();
    }

    public static function formatDateTime(string|DateTimeInterface|null $date): string
    {
        if (blank($date)) {
            return '-';
        }

        return self::parse($date)->format('d/m/Y \à\s H:i');
    }

    public static function formatMonthYear(string|DateTimeInterface|null $date): string
    {
        if (blank($date)) {
            return '-';
        }

        return self::parse($date)->isoFormat('MM/YYYY');
    }

    public static function formatMonthYearFull(string|DateTimeInterface|null $date): string
    {
        if (blank($date)) {
            return '-';
        }

        return Str::ucfirst(self::parse($date)->isoFormat('MMMM [de] YYYY'));
    }

    private static function parse(string|DateTimeInterface $date): Carbon
    {
        $carbon = Carbon::parse($date)->timezone((string) config('app.timezone'));
        $carbon->locale('pt_BR');

        return $carbon;
    }
}
