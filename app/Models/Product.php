<?php

namespace App\Models;

use App\Enums\ProductAvailability;
use App\Enums\ProductUnit;
use Database\Factories\ProductFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * @property int $id
 * @property string $name
 * @property string|null $category
 * @property string|null $description
 * @property string|null $photo_path
 * @property int $price_cents
 * @property ProductUnit $unit
 * @property ProductAvailability $availability
 * @property int $min_lead_days
 * @property int $packaging_cost_cents
 * @property int $energy_cost_cents
 * @property int $yield_quantity
 * @property bool $is_active
 * @property bool $is_demo
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Collection<int, RecipeIngredient> $ingredients
 */
#[Fillable([
    'name',
    'category',
    'description',
    'photo_path',
    'price_cents',
    'unit',
    'availability',
    'min_lead_days',
    'packaging_cost_cents',
    'energy_cost_cents',
    'yield_quantity',
    'is_active',
    'is_demo',
])]
class Product extends Model
{
    /** @use HasFactory<ProductFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'price_cents' => 'integer',
            'unit' => ProductUnit::class,
            'availability' => ProductAvailability::class,
            'min_lead_days' => 'integer',
            'packaging_cost_cents' => 'integer',
            'energy_cost_cents' => 'integer',
            'yield_quantity' => 'integer',
            'is_active' => 'boolean',
            'is_demo' => 'boolean',
        ];
    }

    /**
     * @return HasMany<RecipeIngredient, $this>
     */
    public function ingredients(): HasMany
    {
        return $this->hasMany(RecipeIngredient::class);
    }

    public function photoUrl(): ?string
    {
        if ($this->photo_path === null || $this->photo_path === '') {
            return null;
        }

        return Storage::disk('public')->url($this->photo_path);
    }

    /**
     * @return array<string, string>
     */
    public static function categoryOptions(): array
    {
        return [
            '' => 'Sem categoria',
            'Bolos' => 'Bolos',
            'Doces' => 'Doces e brigadeiros',
            'Tortas' => 'Tortas',
            'Salgados' => 'Salgados',
            'Sobremesas' => 'Sobremesas',
            'Kits festa' => 'Kits festa',
            'Outros' => 'Outros',
        ];
    }
}
