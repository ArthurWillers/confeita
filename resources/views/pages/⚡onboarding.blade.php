<?php

use App\Models\BakerySetting;
use App\Models\User;
use App\Services\DemoDataManager;
use App\Support\PixKeyValidator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts::app', ['showNav' => false])] #[Title('Configuração inicial')] class extends Component
{
    public bool $needsAccount = false;

    public int $step = 1;

    public string $email = '';

    public string $password = '';

    public string $password_confirmation = '';

    public string $bakery_name = '';

    public string $owner_name = '';

    public string $whatsapp = '';

    public string $pix_recipient = '';

    public string $pix_key = '';

    public string $pix_city = '';

    /** @var array<int, string> */
    public array $categories = ['bolos', 'doces'];

    /** @var array<int, int> */
    public array $working_days = [2, 3, 4, 5, 6];

    public int $daily_order_limit = 5;

    public function mount(): void
    {
        $hasUsers = User::query()->exists();

        if ($hasUsers && ! Auth::check()) {
            $this->redirectRoute('login', navigate: true);

            return;
        }

        $setting = BakerySetting::current();

        if (Auth::check() && $setting->onboarding_completed_at !== null) {
            $this->redirectRoute('dashboard', navigate: true);

            return;
        }

        $this->needsAccount = ! $hasUsers;
        $this->bakery_name = $setting->bakery_name === 'Minha Confeitaria' ? '' : $setting->bakery_name;
        $this->owner_name = $setting->owner_name;
        $this->whatsapp = $setting->whatsapp;
        $this->pix_recipient = $setting->pix_recipient;
        $this->pix_key = $setting->pix_key;
        $this->pix_city = $setting->pix_city === 'Brasil' ? '' : $setting->pix_city;
        $this->categories = $setting->categories ?? ['bolos', 'doces'];
        $this->working_days = $setting->working_days ?? [2, 3, 4, 5, 6];
        $this->daily_order_limit = max(1, $setting->daily_order_limit);
    }

    /**
     * @return array<int, string>
     */
    public function stepKeys(): array
    {
        $steps = [];

        if ($this->needsAccount) {
            $steps[] = 'owner_name';
            $steps[] = 'email';
            $steps[] = 'password';
            $steps[] = 'bakery_name';
        } else {
            $steps[] = 'bakery_name';
            $steps[] = 'owner_name';
        }

        $steps[] = 'whatsapp';
        $steps[] = 'pix_key';

        if (trim($this->pix_key) !== '') {
            $steps[] = 'pix_recipient';
            $steps[] = 'pix_city';
        }

        $steps[] = 'categories';
        $steps[] = 'working_days';
        $steps[] = 'daily_order_limit';
        $steps[] = 'finish';

        return $steps;
    }

    public function currentStepKey(): string
    {
        $keys = $this->stepKeys();
        $index = max(0, min(count($keys) - 1, $this->step - 1));

        return $keys[$index];
    }

    public function toggleCategory(string $category): void
    {
        if (in_array($category, $this->categories, true)) {
            $this->categories = array_values(array_filter(
                $this->categories,
                fn (string $item): bool => $item !== $category,
            ));

            return;
        }

        $this->categories[] = $category;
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

    public function nextStep(): void
    {
        $key = $this->currentStepKey();

        if ($key === 'owner_name') {
            $this->validate([
                'owner_name' => [
                    'required',
                    'string',
                    'max:80',
                    function (string $attribute, mixed $value, Closure $fail): void {
                        if (! PixKeyValidator::isRealName((string) $value)) {
                            $fail('Escreva um nome real (não use apenas números ou telefone).');
                        }
                    },
                ],
            ], [
                'owner_name.required' => 'Escreva o seu nome.',
            ]);
        } elseif ($key === 'email') {
            $this->validate([
                'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            ], [
                'email.required' => 'Informe seu e-mail de acesso.',
            ]);
        } elseif ($key === 'password') {
            $this->validate([
                'password' => ['required', 'string', Password::default(), 'confirmed'],
            ], [
                'password.required' => 'Crie uma senha para entrar no app.',
            ]);
        } elseif ($key === 'bakery_name') {
            $this->validate([
                'bakery_name' => [
                    'required',
                    'string',
                    'max:100',
                    function (string $attribute, mixed $value, Closure $fail): void {
                        if (! PixKeyValidator::isRealName((string) $value)) {
                            $fail('Escreva um nome real para a confeitaria.');
                        }
                    },
                ],
            ], [
                'bakery_name.required' => 'Escreva o nome da sua confeitaria.',
            ]);
        } elseif ($key === 'pix_key') {
            $this->validate([
                'pix_key' => [
                    'nullable',
                    'string',
                    'max:140',
                    function (string $attribute, mixed $value, Closure $fail): void {
                        $trimmed = trim((string) $value);
                        if ($trimmed !== '' && PixKeyValidator::parse($trimmed) === null) {
                            $fail(PixKeyValidator::errorMessage($trimmed));
                        }
                    },
                ],
            ]);
        } elseif ($key === 'pix_recipient') {
            $this->validate([
                'pix_recipient' => [
                    'nullable',
                    'string',
                    'max:100',
                    function (string $attribute, mixed $value, Closure $fail): void {
                        $trimmed = trim((string) $value);
                        if ($trimmed !== '' && ! PixKeyValidator::isRealName($trimmed)) {
                            $fail('Escreva um nome real para o recebedor do Pix.');
                        }
                    },
                ],
            ]);
        } elseif ($key === 'pix_city') {
            $this->validate([
                'pix_city' => [
                    'required',
                    'string',
                    'max:40',
                    function (string $attribute, mixed $value, Closure $fail): void {
                        if (! PixKeyValidator::isRealCity((string) $value)) {
                            $fail('Informe a sua cidade real para o QR Code Pix.');
                        }
                    },
                ],
            ], [
                'pix_city.required' => 'Informe a sua cidade real para o QR Code Pix.',
            ]);
        } elseif ($key === 'daily_order_limit') {
            $this->validate([
                'daily_order_limit' => ['required', 'integer', 'min:1', 'max:100'],
            ]);
        }

        $total = count($this->stepKeys());
        if ($this->step < $total) {
            $this->step++;
        }
    }

    public function previousStep(): void
    {
        if ($this->step > 1) {
            $this->step--;
        }
    }

    public function finish(bool $withDemoData = false): void
    {
        $this->ensureAccountCreated();

        $parsedPix = PixKeyValidator::parse($this->pix_key);
        $setting = BakerySetting::current();
        $wasInitialOnboarding = $setting->onboarding_completed_at === null;
        $cleanBakery = trim($this->bakery_name);
        $cleanOwner = trim($this->owner_name);
        $setting->update([
            'bakery_name' => ($cleanBakery !== '' && PixKeyValidator::isRealName($cleanBakery)) ? $cleanBakery : $setting->bakery_name,
            'owner_name' => ($cleanOwner !== '' && PixKeyValidator::isRealName($cleanOwner)) ? Str::ucfirst($cleanOwner) : $setting->owner_name,
            'whatsapp' => trim($this->whatsapp),
            'pix_recipient' => trim($this->pix_recipient),
            'pix_key' => $parsedPix['normalized'] ?? '',
            'pix_city' => trim($this->pix_city) !== '' ? trim($this->pix_city) : $setting->pix_city,
            'categories' => $this->categories !== [] ? array_values($this->categories) : ['bolos'],
            'working_days' => $this->working_days !== [] ? array_values($this->working_days) : [1, 2, 3, 4, 5, 6],
            'daily_order_limit' => max(1, min(100, $this->daily_order_limit)),
            'onboarding_completed_at' => now(),
        ]);

        $demoManager = app(DemoDataManager::class);

        if ($withDemoData) {
            $demoManager->seed();
        } elseif ($wasInitialOnboarding) {
            $demoManager->clearAllForFreshOnboarding();
        } else {
            $demoManager->clear();
        }

        session()->flash('status', 'Tudo pronto! Sua confeitaria já está configurada.');

        $this->redirectRoute('dashboard', navigate: true);
    }

    public function skip(): void
    {
        if ($this->needsAccount && $this->step <= 3) {
            return;
        }

        $this->ensureAccountCreated();

        $setting = BakerySetting::current();
        $wasInitialOnboarding = $setting->onboarding_completed_at === null;
        $cleanBakery = trim($this->bakery_name);
        $cleanOwner = trim($this->owner_name);
        $setting->update([
            'bakery_name' => ($cleanBakery !== '' && PixKeyValidator::isRealName($cleanBakery)) ? $cleanBakery : $setting->bakery_name,
            'owner_name' => ($cleanOwner !== '' && PixKeyValidator::isRealName($cleanOwner)) ? Str::ucfirst($cleanOwner) : $setting->owner_name,
            'onboarding_completed_at' => now(),
        ]);

        if ($wasInitialOnboarding) {
            app(DemoDataManager::class)->clearAllForFreshOnboarding();
        }

        $this->redirectRoute('dashboard', navigate: true);
    }

    private function ensureAccountCreated(): void
    {
        if (! $this->needsAccount || Auth::check()) {
            return;
        }

        $this->validate([
            'owner_name' => ['required', 'string', 'max:80'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', Password::default(), 'confirmed'],
        ]);

        $user = User::query()->create([
            'name' => Str::ucfirst(trim($this->owner_name)),
            'email' => mb_strtolower(trim($this->email)),
            'password' => $this->password,
            'email_verified_at' => now(),
        ]);

        Auth::login($user, remember: true);
        session()->regenerate();
        $this->needsAccount = false;
    }

    /**
     * @return array<string, string>
     */
    public function availableCategories(): array
    {
        return [
            'bolos' => 'Bolos',
            'doces' => 'Doces e brigadeiros',
            'salgados' => 'Salgados',
            'tortas' => 'Tortas',
            'sobremesas' => 'Sobremesas',
        ];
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
        $keys = $this->stepKeys();
        $totalSteps = count($keys);
        $currentKey = $this->currentStepKey();
        $safeStep = max(1, min($totalSteps, $this->step));

        return [
            'currentKey' => $currentKey,
            'totalSteps' => $totalSteps,
            'safeStep' => $safeStep,
            'progressPercent' => (int) round(($safeStep / $totalSteps) * 100),
            'canSkip' => ! $this->needsAccount || $safeStep > 3,
        ];
    }
};
?>

<div class="mx-auto flex max-w-lg flex-col gap-6 pt-2">
    <div class="flex items-center justify-between gap-4">
        <div class="flex-1">
            <div class="flex items-center justify-between text-xs font-semibold text-bakery-muted tabular-nums">
                <span>Passo {{ $safeStep }} de {{ $totalSteps }}</span>
                <span>{{ $progressPercent }}%</span>
            </div>
            <div class="mt-2 h-2 overflow-hidden rounded-full bg-bakery-surface-muted">
                <div
                    class="h-full rounded-full bg-bakery-accent transition-all duration-300"
                    style="width: {{ $progressPercent }}%"
                ></div>
            </div>
        </div>

        @if ($canSkip)
            <button
                type="button"
                wire:click="skip"
                class="min-h-[48px] shrink-0 rounded-xl px-3 text-sm font-semibold text-bakery-muted hover:text-bakery-ink"
            >
                Pular
            </button>
        @endif
    </div>

    <div class="rounded-2xl border border-bakery-border bg-bakery-surface p-6">
        @if ($currentKey === 'owner_name')
            <div wire:key="onb-step-owner-name" class="flex flex-col gap-4">
                <h1 class="text-2xl font-bold leading-tight text-bakery-ink">Como você quer ser chamado?</h1>
                <p class="text-base text-bakery-muted">Seu nome aparece no Início e nas mensagens para os clientes.</p>
                <flux:input
                    wire:key="onb-input-owner-name"
                    wire:model="owner_name"
                    placeholder="Ex: João"
                    required
                    autofocus
                    autocomplete="name"
                    class="text-lg"
                />
                <flux:error name="owner_name" />
            </div>
        @elseif ($currentKey === 'email')
            <div wire:key="onb-step-email" class="flex flex-col gap-4">
                <h1 class="text-2xl font-bold leading-tight text-bakery-ink">Qual é o seu e-mail de acesso?</h1>
                <p class="text-base text-bakery-muted">Você vai usar esse e-mail para entrar no Confeita.</p>
                <flux:input
                    wire:key="onb-input-email"
                    wire:model="email"
                    type="email"
                    placeholder="contato@confeita.local"
                    required
                    autofocus
                    autocomplete="email"
                    class="text-lg"
                />
                <flux:error name="email" />
            </div>
        @elseif ($currentKey === 'password')
            <div wire:key="onb-step-password" class="flex flex-col gap-4">
                <h1 class="text-2xl font-bold leading-tight text-bakery-ink">Crie sua senha de acesso</h1>
                <p class="text-base text-bakery-muted">Escolha uma senha fácil de lembrar e confirme abaixo.</p>
                <flux:input
                    wire:key="onb-input-password"
                    wire:model="password"
                    label="Senha"
                    type="password"
                    placeholder="Crie uma senha"
                    required
                    autofocus
                    viewable
                    autocomplete="new-password"
                />
                <flux:input
                    wire:key="onb-input-password-confirm"
                    wire:model="password_confirmation"
                    label="Confirmar senha"
                    type="password"
                    placeholder="Digite a senha novamente"
                    required
                    viewable
                    autocomplete="new-password"
                />
            </div>
        @elseif ($currentKey === 'bakery_name')
            <div wire:key="onb-step-bakery-name" class="flex flex-col gap-4">
                <h1 class="text-2xl font-bold leading-tight text-bakery-ink">Qual é o nome da sua confeitaria?</h1>
                <p class="text-base text-bakery-muted">Esse nome aparece no topo do app e no cardápio em PDF.</p>
                <flux:input
                    wire:key="onb-input-bakery-name"
                    wire:model="bakery_name"
                    placeholder="Ex: Doces da Casa"
                    autofocus
                    class="text-lg"
                />
                <flux:error name="bakery_name" />
            </div>
        @elseif ($currentKey === 'whatsapp')
            <div wire:key="onb-step-whatsapp" class="flex flex-col gap-4">
                <h1 class="text-2xl font-bold leading-tight text-bakery-ink">Qual é o seu WhatsApp?</h1>
                <p class="text-base text-bakery-muted">Com DDD. Vai aparecer no cardápio para o cliente pedir.</p>
                <flux:input
                    wire:key="onb-input-whatsapp"
                    wire:model="whatsapp"
                    type="tel"
                    inputmode="tel"
                    placeholder="(11) 99999-8888"
                    autofocus
                    class="text-lg"
                />
            </div>
        @elseif ($currentKey === 'pix_key')
            <div wire:key="onb-step-pix-key" class="flex flex-col gap-4">
                <h1 class="text-2xl font-bold leading-tight text-bakery-ink">Qual é a sua chave Pix?</h1>
                <p class="text-base text-bakery-muted">CPF, CNPJ, e-mail, telefone com +55 e DDD (ex: +5511999998888) ou aleatória. Pode deixar em branco por enquanto.</p>
                <flux:input
                    wire:key="onb-input-pix-key"
                    wire:model="pix_key"
                    placeholder="Ex: +5511999998888 ou seu@email.com"
                    autofocus
                    class="text-lg"
                />
                <flux:error name="pix_key" />
            </div>
        @elseif ($currentKey === 'pix_recipient')
            <div wire:key="onb-step-pix-recipient" class="flex flex-col gap-4">
                <h1 class="text-2xl font-bold leading-tight text-bakery-ink">Quem aparece como recebedor no Pix?</h1>
                <p class="text-base text-bakery-muted">Se deixar em branco, usamos o nome da sua confeitaria.</p>
                <flux:input
                    wire:key="onb-input-pix-recipient"
                    wire:model="pix_recipient"
                    placeholder="Ex: João da Silva"
                    autofocus
                    class="text-lg"
                />
                <flux:error name="pix_recipient" />
            </div>
        @elseif ($currentKey === 'pix_city')
            <?php
                $parsedPix = \App\Support\PixKeyValidator::parse($pix_key);
                $onbRecipientSource = trim($pix_recipient) !== '' ? $pix_recipient : $bakery_name;
                $onbIssues = [];
                if (! \App\Support\PixKeyValidator::isRealName($onbRecipientSource)) {
                    $onbIssues[] = 'Nome do recebedor inválido';
                }
                if ($parsedPix === null) {
                    $onbIssues[] = 'Chave Pix em formato inválido';
                }
                if (! \App\Support\PixKeyValidator::isRealCity($pix_city)) {
                    $onbIssues[] = 'Cidade inválida (não use "Brasil")';
                }
            ?>
            <div wire:key="onb-step-pix-city" class="flex flex-col gap-4">
                <h1 class="text-2xl font-bold leading-tight text-bakery-ink">Qual é a sua cidade no Pix?</h1>
                <p class="text-base text-bakery-muted">Informe a cidade real para aparecer no QR Code de cobrança.</p>
                <flux:input
                    wire:key="onb-input-pix-city"
                    wire:model.live.debounce.250ms="pix_city"
                    placeholder="Ex: São Paulo"
                    autofocus
                    class="text-lg"
                />
                <flux:error name="pix_city" />

                @if (trim($pix_city) !== '')
                    @if ($onbIssues !== [])
                        <div role="alert" class="rounded-xl border border-bakery-danger/40 bg-bakery-danger-soft/50 p-3.5 text-xs text-bakery-danger">
                            <p class="font-bold">Pix incompleto ou inválido:</p>
                            <ul class="mt-1 list-disc pl-4">
                                @foreach ($onbIssues as $issue)
                                    <li>{{ $issue }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @else
                        <div class="rounded-xl border border-bakery-success/30 bg-bakery-success-soft/50 p-3.5 text-sm">
                            <p class="text-xs font-semibold uppercase tracking-wide text-bakery-muted">Prévia para quem paga</p>
                            <p class="mt-1 font-bold text-bakery-ink">
                                {{ \App\Support\PixKeyValidator::previewMerchantName($onbRecipientSource) }}
                                · {{ \App\Support\PixKeyValidator::previewCity($pix_city) }}
                            </p>
                            <p class="mt-0.5 text-xs font-semibold text-bakery-success">
                                {{ $parsedPix['label'] }}: {{ $parsedPix['normalized'] }}
                            </p>
                        </div>
                    @endif
                @endif
            </div>
        @elseif ($currentKey === 'categories')
            <div wire:key="onb-step-categories" class="flex flex-col gap-4">
                <h1 class="text-2xl font-bold leading-tight text-bakery-ink">O que você vende?</h1>
                <p class="text-base text-bakery-muted">Toque nas opções que fazem parte do seu trabalho.</p>
                <div class="grid grid-cols-1 gap-3">
                    @foreach ($this->availableCategories() as $key => $label)
                        @php($selected = in_array($key, $categories, true))
                        <button
                            type="button"
                            wire:key="cat-{{ $key }}"
                            wire:click="toggleCategory('{{ $key }}')"
                            aria-pressed="{{ $selected ? 'true' : 'false' }}"
                            class="flex min-h-[56px] w-full items-center justify-between rounded-xl border px-4 text-left text-base font-semibold transition {{ $selected ? 'border-bakery-accent bg-bakery-accent-soft text-bakery-accent' : 'border-bakery-border bg-bakery-bg text-bakery-ink hover:bg-bakery-surface-muted' }}"
                        >
                            <span>{{ $label }}</span>
                            <flux:icon.check-circle variant="solid" class="size-6 shrink-0 {{ $selected ? 'text-bakery-accent' : 'text-bakery-border' }}" />
                        </button>
                    @endforeach
                </div>
            </div>
        @elseif ($currentKey === 'working_days')
            <div wire:key="onb-step-working-days" class="flex flex-col gap-4">
                <h1 class="text-2xl font-bold leading-tight text-bakery-ink">Quais dias você aceita encomendas?</h1>
                <p class="text-base text-bakery-muted">Os outros dias aparecem como folga no seu calendário.</p>
                <div class="grid grid-cols-4 gap-2.5 sm:grid-cols-7">
                    @foreach ($this->availableDays() as $dayNum => $dayLabel)
                        @php($daySelected = in_array($dayNum, $working_days, true))
                        <button
                            type="button"
                            wire:key="day-{{ $dayNum }}"
                            wire:click="toggleDay({{ $dayNum }})"
                            aria-pressed="{{ $daySelected ? 'true' : 'false' }}"
                            class="flex min-h-[52px] items-center justify-center rounded-xl border text-sm font-bold transition {{ $daySelected ? 'border-bakery-accent bg-bakery-accent text-white' : 'border-bakery-border bg-bakery-bg text-bakery-ink' }}"
                        >
                            {{ $dayLabel }}
                        </button>
                    @endforeach
                </div>
            </div>
        @elseif ($currentKey === 'daily_order_limit')
            <div wire:key="onb-step-daily-limit" class="flex flex-col gap-4">
                <h1 class="text-2xl font-bold leading-tight text-bakery-ink">Quantas encomendas por dia no máximo?</h1>
                <p class="text-base text-bakery-muted">O app avisa quando o dia estiver cheio.</p>
                <div class="flex items-center gap-3">
                    <flux:button
                        type="button"
                        wire:click="$set('daily_order_limit', {{ max(1, $daily_order_limit - 1) }})"
                        class="!w-14 !px-0 text-xl font-bold"
                        aria-label="Diminuir limite"
                    >
                        −
                    </flux:button>
                    <div class="flex min-h-[48px] flex-1 items-center justify-center rounded-xl border border-bakery-border bg-bakery-bg text-xl font-bold tabular-nums text-bakery-ink">
                        {{ $daily_order_limit }}
                    </div>
                    <flux:button
                        type="button"
                        wire:click="$set('daily_order_limit', {{ min(100, $daily_order_limit + 1) }})"
                        class="!w-14 !px-0 text-xl font-bold"
                        aria-label="Aumentar limite"
                    >
                        +
                    </flux:button>
                </div>
                <flux:error name="daily_order_limit" />
            </div>
        @else
            <div wire:key="onb-step-finish" class="flex flex-col gap-5">
                <div>
                    <h1 class="text-2xl font-bold leading-tight text-bakery-ink">Como você quer começar?</h1>
                    <p class="mt-1 text-base text-bakery-muted">
                        Dá para apagar os dados de exemplo depois nas configurações.
                    </p>
                </div>

                <div class="flex flex-col gap-3">
                    <flux:button
                        type="button"
                        wire:click="finish(true)"
                        variant="primary"
                        class="w-full !bg-bakery-accent !text-white hover:!bg-bakery-accent-dark text-base font-semibold"
                    >
                        Começar com dados de exemplo
                    </flux:button>

                    <flux:button
                        type="button"
                        wire:click="finish(false)"
                        class="w-full text-base font-semibold"
                    >
                        Começar com a confeitaria vazia
                    </flux:button>
                </div>
            </div>
        @endif
    </div>

    @if ($currentKey !== 'finish')
        <div class="flex items-center gap-3">
            @if ($safeStep > 1)
                <flux:button type="button" wire:click="previousStep" class="flex-1 text-base font-semibold">
                    Voltar
                </flux:button>
            @endif
            <flux:button
                type="button"
                wire:click="nextStep"
                variant="primary"
                class="flex-1 !bg-bakery-accent !text-white hover:!bg-bakery-accent-dark text-base font-semibold"
            >
                Continuar
            </flux:button>
        </div>
    @else
        <flux:button type="button" wire:click="previousStep" class="w-full text-base font-semibold">
            Voltar
        </flux:button>
    @endif
</div>
