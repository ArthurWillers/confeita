<?php

use App\Models\BakerySetting;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\Raffle;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;

test('DatabaseSeeder creates zero users and zero demo data outside local and testing environments', function (): void {
    $previousEnv = app()->environment();
    app()->detectEnvironment(fn (): string => 'production');

    try {
        (new DatabaseSeeder)->run();
    } finally {
        app()->detectEnvironment(fn (): string => $previousEnv);
    }

    expect(User::query()->count())->toBe(0)
        ->and(BakerySetting::query()->count())->toBe(0)
        ->and(Customer::query()->count())->toBe(0)
        ->and(Product::query()->count())->toBe(0)
        ->and(Order::query()->count())->toBe(0)
        ->and(Raffle::query()->count())->toBe(0);
});

test('DatabaseSeeder in testing creates local dev user without auto-seeding demo records', function (): void {
    (new DatabaseSeeder)->run();

    expect(User::query()->count())->toBe(1)
        ->and(Customer::query()->where('is_demo', true)->count())->toBe(0)
        ->and(Product::query()->where('is_demo', true)->count())->toBe(0)
        ->and(Order::query()->where('is_demo', true)->count())->toBe(0)
        ->and(Raffle::query()->where('is_demo', true)->count())->toBe(0);
});
