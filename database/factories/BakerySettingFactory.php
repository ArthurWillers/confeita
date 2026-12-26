<?php

namespace Database\Factories;

use App\Models\BakerySetting;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BakerySetting>
 */
class BakerySettingFactory extends Factory
{
    public function definition(): array
    {
        return [
            'bakery_name' => 'Doces da Maria',
            'owner_name' => 'Maria Silva',
            'whatsapp' => '11999998888',
            'pix_recipient' => 'Maria Silva',
            'pix_key' => '+5511999998888',
            'pix_city' => 'São Paulo',
            'categories' => ['bolos', 'doces'],
            'working_days' => [2, 3, 4, 5, 6],
            'daily_order_limit' => 5,
            'default_margin_percent' => 100,
            'onboarding_completed_at' => now(),
            'is_demo_seeded' => false,
            'menu_pdf_status' => 'idle',
        ];
    }

    public function pendingOnboarding(): static
    {
        return $this->state(fn (): array => [
            'onboarding_completed_at' => null,
        ]);
    }
}
