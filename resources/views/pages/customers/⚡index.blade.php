<?php

use App\Models\Customer;
use App\Support\Phone;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts::app')] #[Title('Clientes')] class extends Component
{
    public string $search = '';

    public bool $showCreateModal = false;

    public string $name = '';

    public string $phone = '';

    public string $notes = '';

    public string $birthday = '';

    public function saveCustomer(): void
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

        $customer = Customer::query()->create([
            'name' => trim($validated['name']),
            'phone' => trim($validated['phone']),
            'notes' => trim($validated['notes'] ?? '') ?: null,
            'birthday' => ($validated['birthday'] ?? '') !== '' ? $validated['birthday'] : null,
        ]);

        $this->reset(['name', 'phone', 'notes', 'birthday', 'showCreateModal']);
        session()->flash('status', 'Cliente cadastrado!');

        $this->redirectRoute('customers.show', ['customer' => $customer->id], navigate: true);
    }

    /**
     * @return Collection<int, Customer>
     */
    public function customers(): Collection
    {
        $term = trim($this->search);

        return Customer::query()
            ->when($term !== '', function ($query) use ($term): void {
                $query->where('name', 'like', "%{$term}%")
                    ->orWhere('phone', 'like', "%{$term}%");
            })
            ->orderBy('name')
            ->get();
    }
};
?>

<div class="flex flex-col gap-4">
    @php($customers = $this->customers())

    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold tracking-tight text-bakery-ink">Clientes</h1>
            <p class="mt-0.5 text-sm text-bakery-muted tabular-nums">
                {{ $customers->count() }} {{ $customers->count() === 1 ? 'cliente cadastrado' : 'clientes cadastrados' }}
            </p>
        </div>

        <div class="flex items-center gap-2">
            <a
                href="{{ route('data.index', ['tipo' => 'customers']) }}"
                wire:navigate
                class="inline-flex min-h-[44px] shrink-0 items-center justify-center gap-1.5 rounded-xl border border-bakery-border bg-bakery-surface px-3.5 text-sm font-semibold text-bakery-ink hover:bg-bakery-surface-muted"
            >
                <flux:icon.arrow-up-tray variant="solid" class="size-4 text-bakery-muted" />
                CSV
            </a>
            <flux:button
                type="button"
                variant="primary"
                icon="plus"
                icon:variant="solid"
                wire:click="$set('showCreateModal', true)"
                class="shrink-0 !bg-bakery-accent !text-white hover:!bg-bakery-accent-dark font-semibold"
            >
                Novo cliente
            </flux:button>
        </div>
    </div>

    <flux:input
        wire:model.live.debounce.250ms="search"
        type="search"
        icon="magnifying-glass"
        icon:variant="solid"
        placeholder="Buscar por nome ou telefone"
        aria-label="Buscar cliente"
    />

    @if ($customers->isEmpty())
        <div class="rounded-2xl border border-bakery-border bg-bakery-surface p-8 text-center">
            <div class="mx-auto mb-3 flex size-12 items-center justify-center rounded-xl bg-bakery-surface-muted text-bakery-muted">
                <flux:icon.users variant="solid" class="size-6" />
            </div>
            <p class="text-base font-bold text-bakery-ink">
                {{ $search !== '' ? 'Nenhum cliente encontrado' : 'Nenhum cliente ainda' }}
            </p>
            <p class="mt-1 text-sm text-bakery-muted">
                {{ $search !== '' ? 'Tente outro nome ou limpe a busca.' : 'Toque em Novo para salvar o primeiro contato.' }}
            </p>
        </div>
    @else
        <div class="divide-y divide-bakery-border overflow-hidden rounded-xl border border-bakery-border bg-bakery-surface md:hidden">
            @foreach ($customers as $customer)
                <a
                    wire:key="customer-m-{{ $customer->id }}"
                    href="{{ route('customers.show', $customer) }}"
                    wire:navigate
                    class="flex min-h-[64px] items-center justify-between gap-3 px-4 py-3 transition hover:bg-bakery-surface-muted"
                >
                    <div class="min-w-0 flex-1">
                        <p class="truncate text-base font-bold text-bakery-ink">{{ $customer->name }}</p>
                        <p class="truncate text-sm text-bakery-muted tabular-nums">{{ Phone::format($customer->phone) }}</p>
                    </div>
                    <flux:icon.chevron-right variant="solid" class="size-5 shrink-0 text-bakery-muted" />
                </a>
            @endforeach
        </div>

        <div class="hidden overflow-hidden rounded-xl border border-bakery-border bg-bakery-surface md:block">
            <table class="w-full text-left text-sm">
                <thead class="border-b border-bakery-border bg-bakery-bg text-xs font-semibold text-bakery-muted">
                    <tr>
                        <th class="px-4 py-3">Cliente</th>
                        <th class="px-4 py-3">WhatsApp</th>
                        <th class="px-4 py-3">Aniversário</th>
                        <th class="px-4 py-3">Observação</th>
                        <th class="px-4 py-3 text-right">Detalhes</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-bakery-border">
                    @foreach ($customers as $customer)
                        <tr wire:key="customer-d-{{ $customer->id }}" class="transition hover:bg-bakery-surface-muted/60">
                            <td class="px-4 py-3.5 font-semibold text-bakery-ink">
                                <a href="{{ route('customers.show', $customer) }}" wire:navigate class="hover:text-bakery-accent hover:underline">
                                    {{ $customer->name }}
                                </a>
                            </td>
                            <td class="px-4 py-3.5 tabular-nums text-bakery-muted">{{ Phone::format($customer->phone) }}</td>
                            <td class="px-4 py-3.5 tabular-nums text-bakery-muted">{{ $customer->birthday?->format('d/m') ?? '-' }}</td>
                            <td class="max-w-xs truncate px-4 py-3.5 text-bakery-muted">{{ $customer->notes ?: '-' }}</td>
                            <td class="px-4 py-3.5 text-right">
                                <a href="{{ route('customers.show', $customer) }}" wire:navigate class="inline-flex min-h-[36px] items-center font-semibold text-bakery-accent hover:underline">
                                    Abrir
                                </a>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    <flux:modal wire:model="showCreateModal" class="w-full max-w-md">
        <form wire:submit="saveCustomer" class="flex flex-col gap-4">
            <div>
                <h2 class="text-xl font-bold text-bakery-ink">Novo cliente</h2>
                <p class="mt-0.5 text-sm text-bakery-muted">Nome e WhatsApp bastam para começar.</p>
            </div>

            <flux:input wire:model="name" label="Nome" placeholder="Ex: Maria Clara" required autofocus />
            <flux:input wire:model="phone" label="WhatsApp / Telefone" type="tel" inputmode="tel" placeholder="(11) 99999-8888" required />
            <flux:input wire:model="birthday" label="Aniversário (opcional, dd/mm/aaaa)" type="date" lang="pt-BR" />
            <flux:textarea wire:model="notes" label="Observação (opcional)" rows="2" placeholder="Ex: Prefere bolo menos doce, sem lactose..." />

            <div class="flex gap-3 pt-1">
                <flux:button type="button" wire:click="$set('showCreateModal', false)" class="flex-1">
                    Cancelar
                </flux:button>
                <flux:button type="submit" variant="primary" class="flex-1 !bg-bakery-accent !text-white hover:!bg-bakery-accent-dark font-semibold">
                    Salvar
                </flux:button>
            </div>
        </form>
    </flux:modal>
</div>
