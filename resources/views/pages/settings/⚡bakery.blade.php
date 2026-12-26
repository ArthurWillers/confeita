<?php

use App\Models\BakerySetting;
use App\Services\DemoDataManager;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts::app')] #[Title('Configurações da confeitaria')] class extends Component
{
    public string $bakery_name = '';

    public string $owner_name = '';

    public string $whatsapp = '';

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
        $validated = $this->validate([
            'bakery_name' => ['required', 'string', 'max:100'],
            'owner_name' => ['nullable', 'string', 'max:80'],
            'whatsapp' => ['nullable', 'string', 'max:30'],
            'pix_key' => ['nullable', 'string', 'max:140'],
            'pix_city' => ['nullable', 'string', 'max:40'],
            'daily_order_limit' => ['required', 'integer', 'min:1', 'max:100'],
            'default_margin_percent' => ['required', 'integer', 'min:0', 'max:1000'],
        ], [
            'bakery_name.required' => 'Escreva o nome da confeitaria.',
        ]);

        BakerySetting::current()->update([
            'bakery_name' => trim($validated['bakery_name']),
            'owner_name' => trim($validated['owner_name'] ?? ''),
            'whatsapp' => trim($validated['whatsapp'] ?? ''),
            'pix_key' => trim($validated['pix_key'] ?? ''),
            'pix_city' => trim($validated['pix_city'] ?? '') ?: 'Brasil',
            'daily_order_limit' => $validated['daily_order_limit'],
            'default_margin_percent' => $validated['default_margin_percent'],
            'working_days' => $this->working_days !== [] ? array_values($this->working_days) : [1, 2, 3, 4, 5, 6],
        ]);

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
};
?>

<div class="flex flex-col gap-5">
    <form wire:submit="save" class="flex flex-col gap-4 rounded-2xl border border-bakery-border bg-bakery-surface p-5">
        <h1 class="text-xl font-bold text-bakery-ink">Dados da confeitaria</h1>

        <flux:input wire:model="bakery_name" label="Nome da confeitaria" required />
        <flux:input wire:model="owner_name" label="Seu nome" />
        <flux:input wire:model="whatsapp" label="WhatsApp (com DDD)" type="tel" inputmode="tel" />
        <flux:input wire:model="pix_key" label="Chave Pix" />
        <flux:input wire:model="pix_city" label="Cidade (sai no QR Code Pix)" />

        <div class="grid grid-cols-2 gap-3">
            <flux:input wire:model="daily_order_limit" label="Limite por dia" type="number" min="1" max="100" inputmode="numeric" />
            <flux:input wire:model="default_margin_percent" label="Margem sugerida (%)" type="number" min="0" max="1000" inputmode="numeric" />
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

        <flux:button type="submit" variant="primary" class="w-full !bg-bakery-accent !text-white hover:!bg-bakery-accent-dark text-base font-semibold">
            Salvar configurações
        </flux:button>
    </form>

    <section class="flex flex-col gap-3 rounded-2xl border border-bakery-border bg-bakery-surface p-5">
        <h2 class="text-lg font-bold text-bakery-ink">Dados de exemplo e configuração inicial</h2>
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
