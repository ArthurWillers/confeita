<?php

use App\Models\BakerySetting;
use App\Services\DemoDataManager;
use App\Support\PixKeyValidator;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts::app')] #[Title('Configurações da confeitaria')] class extends Component
{
    public string $bakery_name = '';

    public string $owner_name = '';

    public string $whatsapp = '';

    public string $pix_recipient = '';

    public string $pix_key = '';

    public string $pix_city = '';

    public int $daily_order_limit = 5;

    public int $default_margin_percent = 100;

    /** @var array<int, int> */
    public array $working_days = [];

    public bool $isDemoSeeded = false;

    public function mount(): void
    {
        $this->loadSetting();
    }

    public function toggleDay(int $day): void
    {
        if (in_array($day, $this->working_days, true)) {
            $this->working_days = array_values(array_filter(
                $this->working_days,
                fn (int $item): bool => $item !== $day,
            ));

            return;
        }

        $this->working_days[] = $day;
        sort($this->working_days);
    }

    public function save(): void
    {
        $this->resetValidation();

        $fieldErrors = BakerySetting::validateConfigFields(
            $this->bakery_name,
            $this->owner_name,
            $this->whatsapp,
            $this->pix_recipient,
            $this->pix_key,
            $this->pix_city,
        );

        if ($fieldErrors !== []) {
            foreach ($fieldErrors as $field => $message) {
                $this->addError($field, $message);
            }

            return;
        }

        $validated = $this->validate([
            'bakery_name' => ['required', 'string', 'max:100'],
            'owner_name' => ['nullable', 'string', 'max:80'],
            'whatsapp' => ['nullable', 'string', 'max:30'],
            'pix_recipient' => ['nullable', 'string', 'max:100'],
            'pix_key' => ['nullable', 'string', 'max:140'],
            'pix_city' => ['nullable', 'string', 'max:40'],
            'daily_order_limit' => ['required', 'integer', 'min:1', 'max:100'],
            'default_margin_percent' => ['required', 'integer', 'min:0', 'max:1000'],
        ], [
            'bakery_name.required' => 'Escreva o nome da confeitaria.',
        ]);

        $parsedPix = PixKeyValidator::parse($validated['pix_key'] ?? '');
        $cleanOwner = trim($validated['owner_name'] ?? '');

        BakerySetting::current()->update([
            'bakery_name' => trim($validated['bakery_name']),
            'owner_name' => $cleanOwner !== '' ? Str::ucfirst($cleanOwner) : '',
            'whatsapp' => trim($validated['whatsapp'] ?? ''),
            'pix_recipient' => trim($validated['pix_recipient'] ?? ''),
            'pix_key' => $parsedPix['normalized'] ?? '',
            'pix_city' => trim($validated['pix_city'] ?? ''),
            'daily_order_limit' => $validated['daily_order_limit'],
            'default_margin_percent' => $validated['default_margin_percent'],
            'working_days' => $this->working_days !== [] ? array_values($this->working_days) : [1, 2, 3, 4, 5, 6],
        ]);

        $this->owner_name = $cleanOwner !== '' ? Str::ucfirst($cleanOwner) : '';
        $this->pix_key = $parsedPix['normalized'] ?? '';
        session()->flash('status', 'Configurações salvas!');
    }

    public function seedDemo(DemoDataManager $manager): void
    {
        $manager->seed();
        $this->loadSetting();
        session()->flash('status', 'Dados de exemplo carregados.');
    }

    public function clearDemo(DemoDataManager $manager): void
    {
        $manager->clear();
        $this->loadSetting();
        session()->flash('status', 'Dados de exemplo apagados.');
    }

    private function loadSetting(): void
    {
        $setting = BakerySetting::current();
        $this->bakery_name = $setting->bakery_name;
        $this->owner_name = $setting->owner_name;
        $this->whatsapp = $setting->whatsapp;
        $this->pix_recipient = $setting->pix_recipient;
        $this->pix_key = $setting->pix_key;
        $this->pix_city = $setting->pix_city;
        $this->daily_order_limit = max(1, $setting->daily_order_limit);
        $this->default_margin_percent = max(0, $setting->default_margin_percent);
        $this->working_days = $setting->working_days ?? [2, 3, 4, 5, 6];
        $this->isDemoSeeded = $setting->is_demo_seeded;
    }

    /**
     * @return array<int, string>
     */
    public function availableDays(): array
    {
        return [
            1 => 'Seg',
            2 => 'Ter',
            3 => 'Qua',
            4 => 'Qui',
            5 => 'Sex',
            6 => 'Sáb',
            0 => 'Dom',
        ];
    }

    public function with(): array
    {
        $recipientSource = trim($this->pix_recipient) !== '' ? $this->pix_recipient : $this->bakery_name;
        $liveFieldErrors = BakerySetting::validateConfigFields(
            $this->bakery_name,
            $this->owner_name,
            $this->whatsapp,
            $this->pix_recipient,
            $this->pix_key,
            $this->pix_city,
        );

        $isPixRecipientValid = PixKeyValidator::isRealName($recipientSource);
        $isPixCityValid = PixKeyValidator::isRealCity($this->pix_city);
        $parsedPix = PixKeyValidator::parse($this->pix_key);
        $pixPreviewIssues = [];
        if (trim($this->pix_key) !== '') {
            if (! $isPixRecipientValid) {
                $pixPreviewIssues[] = 'Nome do recebedor inválido';
            }
            if ($parsedPix === null) {
                $pixPreviewIssues[] = 'Chave Pix em formato inválido';
            }
            if (! $isPixCityValid) {
                $pixPreviewIssues[] = 'Cidade inválida (não use "Brasil")';
            }
        }

        return [
            'liveFieldErrors' => $liveFieldErrors,
            'parsedPix' => $parsedPix,
            'isPixPreviewValid' => trim($this->pix_key) !== '' && $pixPreviewIssues === [],
            'pixPreviewIssues' => $pixPreviewIssues,
            'pixRecipientPreview' => PixKeyValidator::previewMerchantName($recipientSource),
            'pixCityPreview' => PixKeyValidator::previewCity($this->pix_city),
        ];
    }
};
?>

<div class="flex flex-col gap-5">
    <form wire:submit="save" class="flex flex-col gap-4 rounded-2xl border border-bakery-border bg-bakery-surface p-5">
        <h1 class="text-xl font-bold text-bakery-ink">Dados da confeitaria</h1>

        <div class="flex flex-col gap-1">
            <flux:input wire:model.live.debounce.250ms="bakery_name" label="Nome da confeitaria (aparece no topo e no cardápio)" placeholder="Ex: Doces da Casa" required />
            @if (isset($liveFieldErrors['bakery_name']))
                <p role="alert" class="text-xs font-semibold text-bakery-danger">{{ $liveFieldErrors['bakery_name'] }}</p>
            @endif
        </div>
        <div class="flex flex-col gap-1">
            <flux:input wire:model.live.debounce.250ms="owner_name" label="Seu nome (aparece na saudação e nas mensagens)" placeholder="Ex: João" />
            @if (isset($liveFieldErrors['owner_name']))
                <p role="alert" class="text-xs font-semibold text-bakery-danger">{{ $liveFieldErrors['owner_name'] }}</p>
            @endif
        </div>
        <flux:input wire:model.live.debounce.250ms="whatsapp" label="WhatsApp (com DDD)" type="tel" inputmode="tel" placeholder="(11) 99999-8888" />

        <div class="mt-2 border-t border-bakery-border pt-4">
            <h2 class="text-base font-bold text-bakery-ink">Dados para cobrar no Pix</h2>
            <p class="mt-0.5 text-xs text-bakery-muted">A chave Pix aparece só nas telas de cobrança e nunca no topo do app nem no cardápio.</p>
        </div>

        <div class="flex flex-col gap-1">
            <flux:input
                wire:model.live.debounce.250ms="pix_recipient"
                label="Nome do recebedor no Pix"
                placeholder="Ex: João da Silva (se vazio, usa o nome da confeitaria)"
            />
            @if (isset($liveFieldErrors['pix_recipient']))
                <p role="alert" class="text-xs font-semibold text-bakery-danger">{{ $liveFieldErrors['pix_recipient'] }}</p>
            @endif
        </div>
        <div class="flex flex-col gap-1">
            <flux:input
                wire:model.live.debounce.250ms="pix_key"
                label="Chave Pix"
                placeholder="CPF, CNPJ, e-mail, +5511999998888 ou chave aleatória"
            />
            @if (isset($liveFieldErrors['pix_key']))
                <p role="alert" class="text-xs font-semibold text-bakery-danger">{{ $liveFieldErrors['pix_key'] }}</p>
            @endif
        </div>
        <div class="flex flex-col gap-1">
            <flux:input
                wire:model.live.debounce.250ms="pix_city"
                label="Cidade (sai no QR Code Pix)"
                placeholder="Ex: São Paulo"
            />
            @if (isset($liveFieldErrors['pix_city']))
                <p role="alert" class="text-xs font-semibold text-bakery-danger">{{ $liveFieldErrors['pix_city'] }}</p>
            @endif
        </div>

        @if (trim($pix_key) !== '')
            @if (! $isPixPreviewValid)
                <div role="alert" class="rounded-xl border border-bakery-danger/40 bg-bakery-danger-soft/50 p-4">
                    <p class="text-xs font-bold text-bakery-danger">
                        Pix incompleto ou inválido. Corrija antes de cobrar:
                    </p>
                    <ul class="mt-1.5 list-disc pl-5 text-xs font-medium text-bakery-danger">
                        @foreach ($pixPreviewIssues as $issue)
                            <li>{{ $issue }}</li>
                        @endforeach
                    </ul>
                </div>
            @else
                <div class="rounded-xl border border-bakery-success/30 bg-bakery-success-soft/50 p-4">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <p class="text-xs font-semibold uppercase tracking-wide text-bakery-muted">
                            Como aparece para quem paga o Pix
                        </p>
                        <span class="rounded-full bg-bakery-success-soft px-2.5 py-0.5 text-[11px] font-bold text-bakery-success">
                            Pronto para gerar QR Code
                        </span>
                    </div>
                    <dl class="mt-2.5 grid grid-cols-1 gap-1.5 text-sm sm:grid-cols-2">
                        <div>
                            <dt class="text-xs text-bakery-muted">Recebedor</dt>
                            <dd class="font-bold text-bakery-ink">{{ $pixRecipientPreview }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs text-bakery-muted">Cidade</dt>
                            <dd class="font-bold text-bakery-ink">{{ $pixCityPreview }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs text-bakery-muted">Chave ({{ $parsedPix['label'] }})</dt>
                            <dd class="font-semibold break-all text-bakery-success">{{ $parsedPix['normalized'] }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs text-bakery-muted">Exemplo de valor</dt>
                            <dd class="font-bold tabular-nums text-bakery-ink">R$ 50,00</dd>
                        </div>
                    </dl>
                </div>
            @endif
        @endif

        <div class="grid grid-cols-2 gap-3">
            <flux:input wire:model="daily_order_limit" label="Limite por dia" type="number" min="1" max="100" inputmode="numeric" />
            <flux:input wire:model="default_margin_percent" label="Acréscimo padrão sobre o custo (%)" type="number" min="0" max="1000" inputmode="numeric" />
        </div>

        <flux:field>
            <flux:label>Dias que aceita encomenda</flux:label>
            <div class="grid grid-cols-4 gap-2 sm:grid-cols-7">
                @foreach ($this->availableDays() as $dayNum => $dayLabel)
                    @php($selected = in_array($dayNum, $working_days, true))
                    <button
                        type="button"
                        wire:key="cfg-day-{{ $dayNum }}"
                        wire:click="toggleDay({{ $dayNum }})"
                        class="flex min-h-[48px] items-center justify-center rounded-xl border text-sm font-bold {{ $selected ? 'border-bakery-accent bg-bakery-accent text-white' : 'border-bakery-border bg-bakery-bg text-bakery-ink' }}"
                    >
                        {{ $dayLabel }}
                    </button>
                @endforeach
            </div>
        </flux:field>

        <flux:button
            type="submit"
            variant="primary"
            :disabled="$liveFieldErrors !== []"
            class="w-full !bg-bakery-accent !text-white hover:!bg-bakery-accent-dark text-base font-semibold disabled:opacity-50"
        >
            Salvar configurações
        </flux:button>
    </form>

    <section class="flex flex-col gap-3 rounded-2xl border border-bakery-border bg-bakery-surface p-5">
        <h2 class="text-lg font-bold text-bakery-ink">Dados de exemplo e início</h2>
        <p class="text-sm text-bakery-muted">
            Os dados de exemplo ajudam a testar as telas. Apagar remove apenas os registros de teste.
        </p>

        <div class="flex flex-col gap-2.5">
            <flux:button type="button" wire:click="seedDemo" class="w-full font-semibold">
                Carregar dados de exemplo
            </flux:button>

            @if ($isDemoSeeded)
                <flux:button
                    type="button"
                    wire:click="clearDemo"
                    wire:confirm="Apagar todos os dados de exemplo?"
                    class="w-full !text-bakery-danger font-semibold"
                >
                    Apagar dados de exemplo
                </flux:button>
            @endif

            <a
                href="{{ route('onboarding') }}"
                wire:navigate
                class="flex min-h-[48px] w-full items-center justify-center rounded-xl border border-bakery-border bg-bakery-bg text-base font-semibold text-bakery-ink hover:bg-bakery-surface-muted"
            >
                Refazer passo a passo inicial
            </a>
        </div>
    </section>
</div>
