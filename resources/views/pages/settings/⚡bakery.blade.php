<?php

use App\Models\BakerySetting;
use App\Services\DemoDataManager;
use App\Support\AppVersion;
use App\Support\Phone;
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

    public string $working_hours = '09:00 às 18:00';

    public int $daily_order_limit = 5;

    public int $default_margin_percent = 100;

    /** @var array<int, int> */
    public array $working_days = [];

    public bool $isDemoSeeded = false;

    public bool $hasRealData = false;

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
            'working_hours' => ['nullable', 'string', 'max:40'],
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
            'working_hours' => trim($validated['working_hours'] ?? '') !== '' ? trim($validated['working_hours']) : '09:00 às 18:00',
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
        if ($manager->hasRealData()) {
            $this->loadSetting();
            session()->flash('status', 'Sua confeitaria já tem clientes ou encomendas reais. Os dados de exemplo ficam bloqueados para não misturar nos relatórios.');

            return;
        }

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
        $this->working_hours = filled($setting->working_hours) ? $setting->working_hours : '09:00 às 18:00';
        $this->daily_order_limit = max(1, $setting->daily_order_limit);
        $this->default_margin_percent = max(0, $setting->default_margin_percent);
        $this->working_days = $setting->working_days ?? [2, 3, 4, 5, 6];
        $this->isDemoSeeded = $setting->is_demo_seeded;
        $this->hasRealData = app(DemoDataManager::class)->hasRealData();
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

        $displayMenuName = PixKeyValidator::isRealName($this->bakery_name) && (trim($this->pix_key) === '' || trim($this->bakery_name) !== trim($this->pix_key))
            ? trim($this->bakery_name)
            : 'Confeita';

        return [
            'liveFieldErrors' => $liveFieldErrors,
            'parsedPix' => $parsedPix,
            'isPixPreviewValid' => trim($this->pix_key) !== '' && $pixPreviewIssues === [],
            'pixPreviewIssues' => $pixPreviewIssues,
            'pixRecipientPreview' => PixKeyValidator::previewMerchantName($recipientSource),
            'pixCityPreview' => PixKeyValidator::previewCity($this->pix_city),
            'displayMenuName' => $displayMenuName,
            'formattedWhatsapp' => Phone::format($this->whatsapp),
            'appVersionLabel' => AppVersion::label(),
        ];
    }
};
?>

<div class="flex flex-col gap-5">
    <div>
        <h1 class="text-2xl font-bold tracking-tight text-bakery-ink">Configurações da confeitaria</h1>
        <p class="mt-0.5 text-sm text-bakery-muted">Preencha os 3 blocos abaixo. As prévias do Pix e do cardápio atualizam na hora.</p>
    </div>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-12 lg:items-start">
        <form wire:submit="save" class="flex flex-col gap-5 lg:col-span-7">
            <section class="flex flex-col gap-4 rounded-2xl border border-bakery-border bg-bakery-surface p-5">
                <h2 class="text-base font-bold text-bakery-ink">1. Identidade</h2>

                <div class="flex flex-col gap-1">
                    <flux:input wire:model.live.debounce.250ms="bakery_name" label="Nome da confeitaria (topo do app e cardápio)" placeholder="Ex: Doces da Casa" required />
                    @if (isset($liveFieldErrors['bakery_name']))
                        <p role="alert" class="text-xs font-semibold text-bakery-danger">{{ $liveFieldErrors['bakery_name'] }}</p>
                    @endif
                </div>

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div class="flex flex-col gap-1">
                        <flux:input wire:model.live.debounce.250ms="owner_name" label="Seu nome" placeholder="Ex: João" />
                        @if (isset($liveFieldErrors['owner_name']))
                            <p role="alert" class="text-xs font-semibold text-bakery-danger">{{ $liveFieldErrors['owner_name'] }}</p>
                        @endif
                    </div>
                    <flux:input wire:model.live.debounce.250ms="whatsapp" label="WhatsApp (com DDD)" type="tel" inputmode="tel" placeholder="(11) 99999-8888" />
                </div>
            </section>

            <section class="flex flex-col gap-4 rounded-2xl border border-bakery-border bg-bakery-surface p-5">
                <div>
                    <h2 class="text-base font-bold text-bakery-ink">2. Cobrança Pix</h2>
                    <p class="mt-0.5 text-xs text-bakery-muted">A chave Pix aparece só na cobrança e nunca no topo do app nem no cardápio.</p>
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

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div class="flex flex-col gap-1">
                        <flux:input
                            wire:model.live.debounce.250ms="pix_key"
                            label="Chave Pix"
                            placeholder="CPF, CNPJ, e-mail, +5511999998888 ou aleatória"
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
                </div>
            </section>

            <section class="flex flex-col gap-4 rounded-2xl border border-bakery-border bg-bakery-surface p-5">
                <h2 class="text-base font-bold text-bakery-ink">3. Agenda e precificação</h2>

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

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                    <flux:input wire:model.live.debounce.250ms="working_hours" label="Horário de atendimento" placeholder="09:00 às 18:00" />
                    <flux:input wire:model="daily_order_limit" label="Limite por dia" type="number" min="1" max="100" inputmode="numeric" />
                    <flux:input wire:model="default_margin_percent" label="Acréscimo padrão (%)" type="number" min="0" max="1000" inputmode="numeric" />
                </div>
            </section>

            <flux:button
                type="submit"
                variant="primary"
                :disabled="$liveFieldErrors !== []"
                class="w-full !bg-bakery-accent !text-white hover:!bg-bakery-accent-dark text-base font-semibold disabled:opacity-50"
            >
                Salvar configurações
            </flux:button>
        </form>

        <div class="flex flex-col gap-5 lg:col-span-5 lg:sticky lg:top-6">
            <section class="flex flex-col gap-3 rounded-2xl border border-bakery-border bg-bakery-surface p-5">
                <h2 class="text-sm font-bold text-bakery-ink">Prévia ao vivo do Pix</h2>

                @if (trim($pix_key) === '')
                    <p class="rounded-xl bg-bakery-bg p-3.5 text-xs text-bakery-muted">
                        Preencha sua chave Pix para ver como aparece para quem paga.
                    </p>
                @elseif (! $isPixPreviewValid)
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
                            <span class="text-xs font-semibold text-bakery-success">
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
            </section>

            <section class="flex flex-col gap-3 rounded-2xl border border-bakery-border bg-bakery-surface p-5">
                <h2 class="text-sm font-bold text-bakery-ink">Prévia ao vivo do cardápio</h2>

                <div class="rounded-xl border border-bakery-border bg-bakery-bg p-3.5">
                    <div class="rounded-xl bg-bakery-accent px-4 py-4 text-center text-white">
                        <div class="mx-auto mb-2 flex size-9 items-center justify-center rounded-lg bg-white/20 text-base font-bold">
                            {{ mb_strtoupper(mb_substr($displayMenuName, 0, 1)) }}
                        </div>
                        <p class="text-lg font-bold leading-tight">{{ $displayMenuName }}</p>
                        <p class="mt-0.5 text-[10px] font-semibold tracking-wider text-white/85 uppercase">Cardápio para encomendas</p>
                    </div>

                    <div class="mt-3 rounded-xl border border-bakery-border bg-bakery-surface px-3 py-2.5 text-center">
                        <p class="text-xs font-bold text-bakery-ink">{{ $displayMenuName }}</p>
                        @if ($formattedWhatsapp !== '')
                            <p class="mt-0.5 text-xs font-bold text-bakery-accent">WhatsApp: {{ $formattedWhatsapp }}</p>
                        @else
                            <p class="mt-0.5 text-xs text-bakery-danger">Informe o WhatsApp para aparecer no rodapé</p>
                        @endif
                        @if (trim($working_hours) !== '')
                            <p class="mt-0.5 text-[11px] text-bakery-muted">Atendimento: {{ $working_hours }}</p>
                        @endif
                    </div>
                </div>
            </section>

            <section class="flex flex-col gap-3 rounded-2xl border border-bakery-border bg-bakery-surface p-5">
                <h2 class="text-base font-bold text-bakery-ink">Dados de exemplo e início</h2>
                @if ($hasRealData)
                    <p class="text-sm text-bakery-muted">
                        Os dados de exemplo ficam ocultos porque sua confeitaria já tem clientes ou encomendas reais.
                    </p>
                @else
                    <p class="text-sm text-bakery-muted">
                        Use dados de exemplo só se quiser testar telas. Apagar remove apenas os registros de teste.
                    </p>
                @endif

                <div class="flex flex-col gap-2.5">
                    @if (! $hasRealData)
                        <flux:button type="button" wire:click="seedDemo" class="w-full font-semibold">
                            Carregar dados de exemplo
                        </flux:button>
                    @endif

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
                        class="flex min-h-[48px] w-full items-center justify-center rounded-xl border border-bakery-border bg-bakery-bg text-sm font-semibold text-bakery-ink hover:bg-bakery-surface-muted"
                    >
                        Refazer passo a passo inicial
                    </a>
                </div>
            </section>

            <p class="px-1 text-center text-xs font-medium text-bakery-muted tabular-nums">
                Versão do Confeita: {{ $appVersionLabel }}
            </p>
        </div>
    </div>
</div>
