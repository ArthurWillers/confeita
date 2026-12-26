<?php

namespace App\Models;

use Database\Factories\BakerySettingFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $bakery_name
 * @property string $owner_name
 * @property string $whatsapp
 * @property string $pix_key
 * @property string $pix_city
 * @property array<int, string>|null $categories
 * @property array<int, int>|null $working_days
 * @property int $daily_order_limit
 * @property int $default_margin_percent
 * @property Carbon|null $onboarding_completed_at
 * @property bool $is_demo_seeded
 * @property string|null $menu_pdf_path
 * @property Carbon|null $menu_pdf_generated_at
 * @property string $menu_pdf_status
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'bakery_name',
    'owner_name',
    'whatsapp',
    'pix_key',
    'pix_city',
    'categories',
    'working_days',
    'daily_order_limit',
    'default_margin_percent',
    'onboarding_completed_at',
    'is_demo_seeded',
    'menu_pdf_path',
    'menu_pdf_generated_at',
    'menu_pdf_status',
])]
class BakerySetting extends Model
{
    /** @use HasFactory<BakerySettingFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'categories' => 'array',
            'working_days' => 'array',
            'daily_order_limit' => 'integer',
            'default_margin_percent' => 'integer',
            'onboarding_completed_at' => 'datetime',
            'is_demo_seeded' => 'boolean',
            'menu_pdf_generated_at' => 'datetime',
        ];
    }

    public static function current(): self
    {
        $setting = self::query()->first();

        if ($setting !== null) {
            return $setting;
        }

        return self::query()->create([
            'bakery_name' => 'Minha Confeitaria',
            'owner_name' => '',
            'whatsapp' => '',
            'pix_key' => '',
            'pix_city' => 'Brasil',
            'categories' => ['bolos', 'doces'],
            'working_days' => [1, 2, 3, 4, 5, 6],
            'daily_order_limit' => 5,
            'default_margin_percent' => 100,
            'is_demo_seeded' => false,
            'menu_pdf_status' => 'idle',
        ]);
    }
}
