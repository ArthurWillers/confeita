<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\BakerySetting;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            $this->command?->warn('DatabaseSeeder ignorado fora dos ambientes local/testing por segurança.');

            return;
        }

        if (User::query()->doesntExist()) {
            User::factory()->create([
                'name' => 'Confeiteiro',
                'email' => 'contato@confeita.local',
                'password' => 'confeita123',
            ]);
        }

        $setting = BakerySetting::current();

        if ($setting->onboarding_completed_at === null) {
            $setting->update([
                'bakery_name' => 'Doces da Casa',
                'owner_name' => 'João',
                'whatsapp' => '11999998888',
                'pix_key' => '11999998888',
                'pix_city' => 'Sao Paulo',
                'categories' => ['bolos', 'doces', 'tortas'],
                'working_days' => [2, 3, 4, 5, 6],
                'daily_order_limit' => 5,
                'default_margin_percent' => 100,
                'onboarding_completed_at' => now(),
            ]);
        }
    }
}
