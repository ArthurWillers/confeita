<?php

namespace App\Models;

use App\Support\Phone;
use App\Support\PixKeyValidator;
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
 * @property string $pix_recipient
 * @property string $pix_key
 * @property string $pix_city
 * @property array<int, string>|null $categories
 * @property array<int, int>|null $working_days
 * @property string $working_hours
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
    'pix_recipient',
    'pix_key',
    'pix_city',
    'categories',
    'working_days',
    'working_hours',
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
            'pix_recipient' => '',
            'pix_key' => '',
            'pix_city' => '',
            'categories' => ['bolos', 'doces'],
            'working_days' => [1, 2, 3, 4, 5, 6],
            'working_hours' => '09:00 às 18:00',
            'daily_order_limit' => 5,
            'default_margin_percent' => 100,
            'is_demo_seeded' => false,
            'menu_pdf_status' => 'idle',
        ]);
    }

    public function displayBakeryName(): string
    {
        $name = trim($this->bakery_name);

        if ($name === '' || ! PixKeyValidator::isRealName($name)) {
            return 'Confeita';
        }

        if ($this->pix_key !== '' && $name === trim($this->pix_key)) {
            return 'Confeita';
        }

        return $name;
    }

    public function pixMerchantName(): string
    {
        $recipient = trim($this->pix_recipient);
        if ($recipient !== '' && PixKeyValidator::isRealName($recipient)) {
            return $recipient;
        }

        return $this->displayBakeryName();
    }

    public function hasValidPixConfiguration(): bool
    {
        return PixKeyValidator::parse($this->pix_key) !== null
            && PixKeyValidator::isRealCity($this->pix_city)
            && PixKeyValidator::isRealName($this->pixMerchantName());
    }

    /**
     * Single source of truth for bakery/Pix field validation across Settings, Onboarding, and Dashboard banner.
     *
     * @return array<string, string>
     */
    public static function validateConfigFields(
        string $bakeryName,
        string $ownerName,
        string $whatsapp,
        string $pixRecipient,
        string $pixKey,
        string $pixCity,
    ): array {
        $errors = [];
        $cleanBakery = trim($bakeryName);
        $cleanOwner = trim($ownerName);
        $cleanPhoneDigits = Phone::digits($whatsapp);
        $cleanRecipient = trim($pixRecipient);
        $cleanPix = trim($pixKey);
        $cleanCity = trim($pixCity);

        if ($cleanBakery === '') {
            $errors['bakery_name'] = 'Escreva o nome da confeitaria.';
        } elseif (! PixKeyValidator::isRealName($cleanBakery)) {
            $errors['bakery_name'] = 'Escreva um nome real para a confeitaria (não use apenas números ou telefone).';
        } elseif ($cleanPix !== '' && $cleanBakery === $cleanPix) {
            $errors['bakery_name'] = 'O nome da confeitaria não pode ser a sua chave Pix.';
        } elseif ($cleanPhoneDigits !== '' && Phone::digits($cleanBakery) === $cleanPhoneDigits) {
            $errors['bakery_name'] = 'O nome da confeitaria não pode ser o seu telefone.';
        }

        if ($cleanOwner !== '' && ! PixKeyValidator::isRealName($cleanOwner)) {
            $errors['owner_name'] = 'Escreva um nome real para o responsável.';
        }

        if ($cleanRecipient !== '' && ! PixKeyValidator::isRealName($cleanRecipient)) {
            $errors['pix_recipient'] = 'Escreva um nome real para o recebedor do Pix.';
        }

        if ($cleanPix !== '' && PixKeyValidator::parse($cleanPix) === null) {
            $errors['pix_key'] = PixKeyValidator::errorMessage($cleanPix);
        }

        if ($cleanPix !== '' && ! PixKeyValidator::isRealCity($cleanCity)) {
            $errors['pix_city'] = 'Informe a cidade real (ex: São Paulo, Curitiba). Não use "Brasil".';
        } elseif ($cleanCity !== '' && ! PixKeyValidator::isRealCity($cleanCity)) {
            $errors['pix_city'] = 'Informe o nome da sua cidade.';
        }

        return $errors;
    }

    /**
     * @return array<int, string>
     */
    public function configurationIssues(): array
    {
        $fieldErrors = self::validateConfigFields(
            $this->bakery_name,
            $this->owner_name,
            $this->whatsapp,
            $this->pix_recipient,
            $this->pix_key,
            $this->pix_city,
        );

        $issues = array_values($fieldErrors);

        if (trim($this->pix_key) === '') {
            $issues[] = 'Chave Pix não configurada.';
        }

        return $issues;
    }

    /**
     * @return array<int, string>
     */
    public function menuIssues(): array
    {
        $issues = [];

        if (! PixKeyValidator::isRealName($this->bakery_name) || ($this->pix_key !== '' && trim($this->bakery_name) === trim($this->pix_key))) {
            $issues[] = 'Informe um nome real para a confeitaria (não pode ser número ou chave Pix).';
        }

        $phoneDigits = Phone::digits($this->whatsapp);
        if (strlen($phoneDigits) < 10) {
            $issues[] = 'Informe um WhatsApp válido com DDD (pelo menos 10 dígitos).';
        }

        return $issues;
    }

    public function isMenuPdfOutdated(): bool
    {
        if ($this->menu_pdf_generated_at === null) {
            return false;
        }

        $lastProductUpdate = Product::query()->max('updated_at');
        if ($lastProductUpdate !== null && Carbon::parse($lastProductUpdate)->gt($this->menu_pdf_generated_at)) {
            return true;
        }

        return false;
    }
}
