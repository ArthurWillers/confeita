<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('confeita:daily-reminders')->dailyAt('07:00');
Schedule::command('confeita:backup --zip --keep=14')->dailyAt('03:00');
