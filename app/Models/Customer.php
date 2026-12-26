<?php

namespace App\Models;

use Database\Factories\CustomerFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $name
 * @property string $phone
 * @property string|null $notes
 * @property Carbon|null $birthday
 * @property bool $is_demo
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Collection<int, Order> $orders
 */
#[Fillable(['name', 'phone', 'notes', 'birthday', 'is_demo'])]
class Customer extends Model
{
    /** @use HasFactory<CustomerFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'birthday' => 'date',
            'is_demo' => 'boolean',
        ];
    }

    /**
     * @return HasMany<Order, $this>
     */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function normalizedPhone(): string
    {
        $digits = preg_replace('/\D+/', '', $this->phone) ?? '';

        if ($digits === '') {
            return '';
        }

        return str_starts_with($digits, '55') ? $digits : '55'.$digits;
    }

    public function whatsappUrl(): string
    {
        $phone = $this->normalizedPhone();

        return $phone !== '' ? 'https://wa.me/'.$phone : '';
    }
}
