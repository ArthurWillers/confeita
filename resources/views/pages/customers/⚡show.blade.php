<?php

use App\Models\Customer;
use App\Support\Phone;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts::app')] #[Title('Cliente')] class extends Component
{
    public Customer $customer;

    public bool $editing = false;

    public string $name = '';

    public string $phone = '';

    public string $notes = '';

    public string $birthday = '';

    public function mount(Customer $customer): void
    {
        $this->customer = $customer;
        $this->name = $customer->name;
        $this->phone = $customer->phone;
        $this->notes = $customer->notes ?? '';
        $this->birthday = $customer->birthday?->format('Y-m-d') ?? '';
    }

    public function updateCustomer(): void
    {
        $validated = $this->validate([
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'max:30'],
            'notes' => ['nullable', 'string', 'max:500'],
            'birthday' => ['nullable', 'date'],
        ], [
            'name.required' => 'Escreva o nome do cliente.',
            'phone.required' => 'Escreva o WhatsApp ou telefone.',
        ]);

        $this->customer->update([
            'name' => trim($validated['name']),
            'phone' => trim($validated['phone']),
            'notes' => trim($validated['notes'] ?? '') ?: null,
            'birthday' => ($validated['birthday'] ?? '') !== '' ? $validated['birthday'] : null,
        ]);

        $this->customer->refresh();
        $this->editing = false;
        session()->flash('status', 'Dados do cliente atualizados.');
    }

    public function deleteCustomer(): void
    {
        $this->customer->delete();
        session()->flash('status', 'Cliente removido.');

        $this->redirectRoute('customers.index', navigate: true);
    }
};
?>

<div class="flex flex-col gap-5">
    <a href="{{ route('customers.index') }}" wire:navigate class="inline-flex min-h-[44px] w-fit items-center gap-1.5 text-sm font-semibold text-bakery-muted hover:text-bakery-ink">
        <flux:icon.chevron-left variant="solid" class="size-4" />
        Todos os clientes
    </a>

    <section class="rounded-2xl border border-bakery-border bg-bakery-surface p-5">
        @if (! $editing)
            <div class="flex flex-col gap-4">
                <div>
                    <h1 class="text-2xl font-bold leading-tight text-bakery-ink">{{ $customer->name }}</h1>
                    <p class="mt-1 text-base text-bakery-muted tabular-nums">{{ Phone::format($customer->phone) }}</p>
                    @if ($customer->birthday)
                        <p class="mt-1 text-sm text-bakery-muted">
                            Aniversário: {{ $customer->birthday->format('d/m') }}
                        </p>
                    @endif
                </div>

                @if (filled($customer->notes))
                    <div class="rounded-xl bg-bakery-bg p-3.5 text-sm text-bakery-ink">
                        {{ $customer->notes }}
                    </div>
                @endif

                <div class="flex flex-wrap gap-3">
                    @if ($customer->whatsappUrl() !== '')
                        <a
                            href="{{ $customer->whatsappUrl() }}"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="inline-flex min-h-[48px] flex-1 items-center justify-center gap-2 rounded-xl bg-bakery-success px-4 text-base font-semibold text-white transition hover:opacity-90"
                        >
                            <flux:icon.chat-bubble-left-ellipsis variant="solid" class="size-5" />
                            Abrir WhatsApp
                        </a>
                    @endif

                    <flux:button type="button" wire:click="$set('editing', true)" class="font-semibold">
                        Editar
                    </flux:button>
                </div>
            </div>
        @else
            <form wire:submit="updateCustomer" class="flex flex-col gap-4">
                <h2 class="text-xl font-bold text-bakery-ink">Editar cliente</h2>
                <flux:input wire:model="name" label="Nome" required />
                <flux:input wire:model="phone" label="WhatsApp / Telefone" type="tel" required />
                <x-date-br wire:model="birthday" label="Aniversário (opcional)" />
                <flux:textarea wire:model="notes" label="Observação (opcional)" rows="2" />

                <div class="flex gap-3">
                    <flux:button type="button" wire:click="$set('editing', false)" class="flex-1">Cancelar</flux:button>
                    <flux:button type="submit" variant="primary" class="flex-1 !bg-bakery-accent !text-white hover:!bg-bakery-accent-dark font-semibold">Salvar</flux:button>
                </div>

                <div class="border-t border-bakery-border pt-3">
                    <flux:button
                        type="button"
                        wire:click="deleteCustomer"
                        wire:confirm="Tem certeza que deseja apagar este cliente?"
                        class="w-full !text-bakery-danger font-semibold"
                    >
                        Apagar cliente
                    </flux:button>
                </div>
            </form>
        @endif
    </section>

    <section class="flex flex-col gap-3">
        <div class="flex items-center justify-between">
            <h2 class="text-base font-bold text-bakery-ink">Histórico de compras</h2>
            <a href="{{ route('orders.create', ['customer' => $customer->id]) }}" wire:navigate class="text-sm font-semibold text-bakery-accent hover:underline">
                + Nova encomenda
            </a>
        </div>

        @php($orders = $customer->orders()->with('items')->latest('delivery_at')->get())

        @if ($orders->isEmpty())
            <div class="rounded-2xl border border-bakery-border bg-bakery-surface p-5 text-sm text-bakery-muted">
                Nenhuma encomenda registrada para este cliente ainda.
            </div>
        @else
            <div class="divide-y divide-bakery-border overflow-hidden rounded-2xl border border-bakery-border bg-bakery-surface">
                @foreach ($orders as $order)
                    <div
                        wire:key="cust-order-{{ $order->id }}"
                        class="flex min-h-[60px] items-center justify-between gap-2.5 px-3.5 py-3 sm:px-4"
                    >
                        <a
                            href="{{ route('orders.show', $order) }}"
                            wire:navigate
                            class="min-w-0 flex-1 transition hover:opacity-80"
                        >
                            <p class="text-sm font-bold text-bakery-ink tabular-nums">
                                {{ $order->delivery_at->format('d/m/Y H:i') }} · {{ \App\Support\Money::format($order->total_cents) }}
                            </p>
                            <p class="truncate text-xs text-bakery-muted">
                                {{ $order->items->map(fn ($item) => $item->formattedQuantity().' '.$item->unit.' '.$item->product_name)->implode(', ') }}
                            </p>
                            <p class="mt-0.5 text-[11px] font-semibold text-bakery-muted">{{ $order->status->label() }}</p>
                        </a>
                        <a
                            href="{{ route('orders.create', ['repeat' => $order->id]) }}"
                            wire:navigate
                            class="inline-flex min-h-[40px] shrink-0 items-center gap-1 rounded-xl border border-bakery-border bg-bakery-bg px-3 text-xs font-semibold text-bakery-ink transition hover:bg-bakery-surface-muted active:scale-[0.98]"
                        >
                            <flux:icon.arrow-path variant="solid" class="size-3.5 text-bakery-accent" />
                            Repetir
                        </a>
                    </div>
                @endforeach
            </div>
        @endif
    </section>
</div>
