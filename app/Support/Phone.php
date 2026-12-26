<?php

namespace App\Support;

use App\Helpers\BrazilianContactHelper;
use App\Helpers\DigitsHelper;

final class Phone
{
    public static function digits(?string $phone): string
    {
        return DigitsHelper::only($phone);
    }

    /**
     * Format Brazilian phone numbers cleanly (e.g. "(11) 99999-8888").
     */
    public static function format(?string $phone): string
    {
        return BrazilianContactHelper::formatPhone($phone);
    }
}
