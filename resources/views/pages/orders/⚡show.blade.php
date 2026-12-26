<?php

use App\Enums\OrderStatus;
use App\Models\BakerySetting;
use App\Models\Order;
use App\Services\PixPayload;
use App\Services\WhatsAppMessageBuilder;
use App\Support\Money;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts::app')] #[Title('Detalhes da encomenda')] class extends Component
{
    public Order $order;

    public string $pixTarget = 'deposit';

    public bool $showCancelModal = false;

    public bool $showRollbackModal = false;

    public ?string $pendingRollbackStatus = null;

    public function mount(Order $order): void
    {
        $this->order = $order->load(['customer', 'items']);
        if ($order->deposit_cents === 0 || $order->isDepositPaid()) {
            $this->pixTarget = 'total';
        }
    }

    public function advanceStatus(): void
    {
        $next = $this->order->status->nextStatus();
        if ($next === null) {
            return;
        }

        $this->order->transitionTo($next);
        $this->order->refresh()->load(['customer', 'items']);
    }

    public function setStatus(string $status): void
    {
        $enum = OrderStatus::tryFrom($status);
        if ($enum === null || $enum === $this->order->status) {
            return;
        }

        if ($enum !== OrderStatus::Cancelled && $enum->stepIndex() < $this->order->status->stepIndex()) {
            $this->pendingRollbackStatus = $enum->value;
            $this->showRollbackModal = true;

            return;
        }

        $this->order->transitionTo($enum);
        $this->order->refresh()->load(['customer', 'items']);
    }

    public function confirmRollbackStatus(): void
    {
        if ($this->pendingRollbackStatus === null) {
            $this->showRollbackModal = false;

            return;
        }

        $enum = OrderStatus::tryFrom($this->pendingRollbackStatus);
        if ($enum !== null) {
            $this->order->transitionTo($enum);
            $this->order->refresh()->load(['customer', 'items']);
        }

        $this->pendingRollbackStatus = null;
        $this->showRollbackModal = false;
    }

    public function openCancelModal(): void
    {
        if ($this->order->status === OrderStatus::Cancelled) {
            return;
        }

        $this->showCancelModal = true;
    }

    public function cancelOrder(): void
    {
        $this->order->transitionTo(OrderStatus::Cancelled);
        $this->showCancelModal = false;
        $this->order->refresh()->load(['customer', 'items']);
    }

    public function markBalancePaid(): void
    {
        if ($this->order->status === OrderStatus::Cancelled) {
            return;
        }

        $updates = ['balance_paid_at' => now()];
        if ($this->order->deposit_cents > 0 && ! $this->order->isDepositPaid()) {
            $updates['deposit_paid_at'] = now();
        }

        $this->order->update($updates);
        $this->order->refresh()->load(['customer', 'items']);
    }

    public function toggleDepositPaid(): void
    {
        if ($this->order->status === OrderStatus::Cancelled) {
            return;
        }

        $willBePaid = ! $this->order->isDepositPaid();
        $this->order->update([
            'deposit_paid_at' => $willBePaid ? now() : null,
        ]);

        if ($willBePaid && $this->order->status === OrderStatus::Pending) {
            $this->order->transitionTo(OrderStatus::Confirmed);
        }

        $this->pixTarget = $willBePaid ? 'total' : 'deposit';
        $this->order->refresh()->load(['customer', 'items']);
    }

    public function with(PixPayload $pix, WhatsAppMessageBuilder $wa): array
    {
        $setting = BakerySetting::current();
        $isCancelled = $this->order->status === OrderStatus::Cancelled;
        $pixAmountCents = $isCancelled
            ? 0
            : ($this->pixTarget === 'deposit' && $this->order->deposit_cents > 0
                ? $this->order->deposit_cents
                : $this->order->remainingCents());

        $pixCode = '';
        $pixQr = '';

        if (! $isCancelled && $setting->hasValidPixConfiguration() && $pixAmountCents > 0) {
            $pixCode = $pix->generate(
                pixKey: $setting->pix_key,
                merchantName: $setting->pixMerchantName(),
                merchantCity: $setting->pix_city,
                amountCents: $pixAmountCents,
                txid: 'ENC'.$this->order->id,
            );
            $pixQr = $pix->qrSvgDataUri($pixCode);
        }

        $depositPixCode = ! $isCancelled && $setting->hasValidPixConfiguration()
            ? $pix->generate(
                pixKey: $setting->pix_key,
                merchantName: $setting->pixMerchantName(),
                merchantCity: $setting->pix_city,
                amountCents: $this->order->deposit_cents > 0 ? $this->order->deposit_cents : $this->order->total_cents,
                txid: 'ENC'.$this->order->id,
            )
            : null;

        return [
            'money' => Money::class,
            'nextStatus' => $this->order->status->nextStatus(),
            'pixAmountCents' => $pixAmountCents,
            'pixCode' => $pixCode,
            'pixQr' => $pixQr,
            'hasPixKey' => $setting->hasValidPixConfiguration(),
            'waConfirm' => $wa->url($this->order->customer->phone, $wa->orderConfirmation($this->order)),
            'waDeposit' => $wa->url($this->order->customer->phone, $wa->orderDepositRequest($this->order, $depositPixCode)),
            'waReminder' => $wa->url($this->order->customer->phone, $wa->orderPickupReminder($this->order)),
            'waThanks' => $wa->url($this->order->customer->phone, $wa->orderThankYou($this->order)),
        ];
    }
};
?>

<div class="flex flex-col gap-5">
    <div class="flex items-center justify-between">
        <a href="{{ route('orders.index') }}" wire:navigate class="inline-flex min-h-[44px] items-center gap-1.5 text-sm font-semibold text-bakery-muted hover:text-bakery-ink">
            <flux:icon.chevron-left variant="solid" class="size-4" />
            Agenda
        </a>

        <a href="{{ route('orders.edit', $order) }}" wire:navigate class="inline-flex min-h-[44px] items-center px-3 text-sm font-semibold text-bakery-accent hover:underline">
            Editar
        </a>
    </div>

    <div class="grid grid-cols-1 gap-5 lg:grid-cols-12 lg:items-start">
    <section class="flex flex-col gap-4 rounded-xl border border-bakery-border bg-bakery-surface p-5 lg:col-span-7">
        <div class="flex items-start justify-between gap-3">
            <div class="min-w-0">
                <a href="{{ route('customers.show', $order->customer) }}" wire:navigate class="text-xl font-bold text-bakery-ink hover:underline">
                    {{ $order->customer->name }}
                </a>
                <p class="mt-0.5 text-base font-semibold text-bakery-accent tabular-nums">
                    {{ $order->delivery_at->format('d/m/Y \à\s H:i') }} · {{ $order->delivery_type->label() }}
                </p>
                @if ($order->delivery_address)
                    <p class="mt-1 text-sm text-bakery-muted">{{ $order->delivery_address }}</p>
                @endif
            </div>
            <span class="shrink-0 rounded-full px-3 py-1 text-xs font-bold {{ $order->status->badgeClasses() }}">
                {{ $order->status->label() }}
            </span>
        </div>

        @if ($order->status === OrderStatus::Cancelled)
            <div class="rounded-xl border border-bakery-danger/30 bg-bakery-danger-soft px-4 py-3 text-sm font-semibold text-bakery-danger">
                Esta encomenda foi cancelada.
            </div>
        @else
            <div class="flex flex-wrap gap-1.5" aria-label="Etapas da encomenda">
                @foreach (OrderStatus::pipeline() as $stepStatus)
                    @php($isCurrent = $order->status === $stepStatus)
                    <button
                        type="button"
                        wire:key="step-{{ $stepStatus->value }}"
                        wire:click="setStatus('{{ $stepStatus->value }}')"
                        class="min-h-[38px] rounded-lg px-2.5 text-xs font-semibold transition {{ $isCurrent ? 'bg-bakery-accent text-white' : 'bg-bakery-bg text-bakery-muted hover:bg-bakery-surface-muted hover:text-bakery-ink' }}"
                    >
                        {{ $stepStatus->label() }}
                    </button>
                @endforeach
            </div>
        @endif

        <div class="divide-y divide-bakery-border border-y border-bakery-border/80">
            @foreach ($order->items as $item)
                <div wire:key="detail-item-{{ $item->id }}" class="flex items-start justify-between gap-3 py-3">
                    <div class="min-w-0">
                        <p class="text-base font-semibold text-bakery-ink">
                            {{ $item->formattedQuantity() }} {{ $item->unit }} · {{ $item->product_name }}
                        </p>
                        @if (filled($item->notes))
                            <p class="mt-0.5 text-sm font-medium text-bakery-warning">{{ $item->notes }}</p>
                        @endif
                    </div>
                    <span class="shrink-0 whitespace-nowrap text-base font-semibold tabular-nums text-bakery-ink">
                        {{ $money::format($item->subtotal_cents) }}
                    </span>
                </div>
            @endforeach
        </div>

        <div class="grid grid-cols-2 gap-3 text-sm">
            <div class="rounded-xl bg-bakery-bg p-3">
                <p class="text-bakery-muted">Total</p>
                <p class="mt-0.5 text-lg font-bold tabular-nums whitespace-nowrap text-bakery-ink">{{ $money::format($order->total_cents) }}</p>
            </div>
            @if ($order->status === OrderStatus::Cancelled)
                <div class="rounded-xl bg-bakery-danger-soft p-3">
                    <p class="text-bakery-danger">Situação</p>
                    <p class="mt-0.5 text-lg font-bold text-bakery-danger">Cancelada</p>
                </div>
            @else
                <div class="rounded-xl bg-bakery-bg p-3">
                    <p class="text-bakery-muted">Falta receber</p>
                    <p class="mt-0.5 text-lg font-bold tabular-nums whitespace-nowrap {{ $order->remainingCents() > 0 ? 'text-bakery-accent' : 'text-bakery-success' }}">
                        {{ $money::format($order->remainingCents()) }}
                    </p>
                </div>
            @endif
        </div>

        @if ($order->status !== OrderStatus::Cancelled && $order->deposit_cents > 0)
            <button
                type="button"
                wire:click="toggleDepositPaid"
                class="flex min-h-[52px] w-full items-center justify-between rounded-xl px-4 text-base font-semibold transition {{ $order->isDepositPaid() ? 'bg-bakery-success-soft text-bakery-success' : 'bg-bakery-warning-soft text-bakery-warning' }}"
            >
                <span class="whitespace-nowrap">Sinal de {{ $money::format($order->deposit_cents) }}</span>
                <span class="inline-flex items-center gap-1.5">
                    <flux:icon.check-circle variant="solid" class="size-5" />
                    {{ $order->isDepositPaid() ? 'Pago' : 'Marcar pago' }}
                </span>
            </button>
        @endif

        @if ($order->status !== OrderStatus::Cancelled && $order->remainingCents() > 0 && ($order->deposit_cents === 0 || $order->isDepositPaid()))
            <flux:button
                type="button"
                wire:click="markBalancePaid"
                variant="primary"
                class="w-full !bg-bakery-success !text-white text-base font-semibold"
            >
                Marcar restante como pago ({{ $money::format($order->remainingCents()) }})
            </flux:button>
        @elseif ($order->isBalancePaid())
            <div class="flex items-center gap-2 rounded-xl bg-bakery-success-soft px-4 py-3 text-sm font-semibold text-bakery-success">
                <flux:icon.check-circle variant="solid" class="size-5 shrink-0" />
                <span>Pagamento quitado em {{ $order->balance_paid_at?->copy()->timezone('America/Sao_Paulo')->format('d/m/Y \à\s H:i') }}.</span>
            </div>
        @endif

        @if ($order->status !== OrderStatus::Cancelled && $nextStatus)
            <flux:button
                type="button"
                wire:click="advanceStatus"
                variant="primary"
                class="w-full !bg-bakery-accent !text-white hover:!bg-bakery-accent-dark text-base font-semibold"
            >
                Avançar para: {{ $nextStatus->label() }}
            </flux:button>
        @endif

        @if (! empty($order->status_history))
            <div class="rounded-xl border border-bakery-border/80 bg-bakery-bg p-3.5 text-xs">
                <p class="font-bold uppercase tracking-wide text-bakery-muted">Histórico de etapas</p>
                <ul class="mt-2 flex flex-col gap-1 text-bakery-muted">
                    @foreach (array_reverse($order->status_history) as $entry)
                        @php($fromLabel = OrderStatus::tryFrom($entry['from'] ?? '')?->label() ?? ($entry['from'] ?? ''))
                        @php($toLabel = OrderStatus::tryFrom($entry['to'] ?? '')?->label() ?? ($entry['to'] ?? ''))
                        @php($atFormatted = isset($entry['at']) ? \Carbon\Carbon::parse($entry['at'])->timezone('America/Sao_Paulo')->format('d/m H:i') : '')
                        <li class="tabular-nums">
                            <span class="font-semibold text-bakery-ink">{{ $atFormatted }}</span> · {{ $fromLabel }} → <strong class="text-bakery-ink">{{ $toLabel }}</strong>
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif
    </section>

    <div class="flex flex-col gap-5 lg:col-span-5">
    @if ($order->status === OrderStatus::Cancelled)
        <section class="flex flex-col gap-2 rounded-xl border border-bakery-border bg-bakery-surface p-5">
            <h2 class="text-lg font-bold text-bakery-ink">Cobrança desativada</h2>
            <p class="text-sm text-bakery-muted">
                Esta encomenda está cancelada. QR Code Pix e mensagens de cobrança não ficam disponíveis para pedidos cancelados.
            </p>
        </section>
    @else
        <section class="flex flex-col gap-4 rounded-xl border border-bakery-border bg-bakery-surface p-5">
            <div class="flex items-center justify-between gap-3">
                <h2 class="text-lg font-bold text-bakery-ink">Cobrar no Pix</h2>
                @if ($order->deposit_cents > 0)
                    <div class="flex gap-1 rounded-lg bg-bakery-surface-muted p-1">
                        <button type="button" wire:click="$set('pixTarget', 'deposit')" class="rounded-md px-3 py-1.5 text-xs font-bold {{ $pixTarget === 'deposit' ? 'bg-bakery-surface text-bakery-ink shadow-xs' : 'text-bakery-muted' }}">
                            Sinal
                        </button>
                        <button type="button" wire:click="$set('pixTarget', 'total')" class="rounded-md px-3 py-1.5 text-xs font-bold {{ $pixTarget === 'total' ? 'bg-bakery-surface text-bakery-ink shadow-xs' : 'text-bakery-muted' }}">
                            Restante
                        </button>
                    </div>
                @endif
            </div>

            @if (! $hasPixKey)
                <p class="text-sm text-bakery-muted">
                    Configure sua chave Pix, cidade e recebedor nas
                    <a href="{{ route('bakery.settings') }}" wire:navigate class="font-semibold text-bakery-accent underline">configurações da confeitaria</a>
                    para gerar o QR Code.
                </p>
            @elseif ($pixCode !== '')
                <div class="flex flex-col items-center gap-3 rounded-xl bg-bakery-bg p-4" x-data="{ copied: false }">
                    <p class="text-xs font-semibold text-bakery-muted">
                        @if ($order->deposit_cents > 0 && $pixTarget === 'deposit')
                            Mostrando Pix do sinal{{ $order->isDepositPaid() ? ' (já marcado como pago)' : '' }}
                        @elseif ($order->deposit_cents > 0 && $pixTarget === 'total')
                            Mostrando Pix do restante
                        @else
                            Mostrando Pix do valor total
                        @endif
                    </p>
                    <p class="text-lg font-bold tabular-nums text-bakery-ink">{{ $money::format($pixAmountCents) }}</p>
                    <img src="{{ $pixQr }}" alt="QR Code Pix" class="size-48 rounded-xl bg-white p-2" />
                    <button
                        type="button"
                        x-on:click="navigator.clipboard?.writeText(@js($pixCode)); copied = true; setTimeout(() => copied = false, 2000)"
                        class="flex min-h-[48px] w-full items-center justify-center gap-2 rounded-xl bg-bakery-ink px-4 text-base font-semibold text-white"
                    >
                        <flux:icon.clipboard-document variant="solid" class="size-5" />
                        <span x-text="copied ? 'Código copiado!' : 'Copiar Pix copia e cola'">Copiar Pix copia e cola</span>
                    </button>
                </div>
            @else
                <p class="text-sm text-bakery-success font-semibold">Nada pendente para cobrar nesta encomenda.</p>
            @endif
        </section>

        <section class="flex flex-col gap-3 rounded-2xl border border-bakery-border bg-bakery-surface p-5">
            <h2 class="text-lg font-bold text-bakery-ink">Mensagens prontas (WhatsApp)</h2>
            <div class="grid grid-cols-1 gap-2.5">
                <a href="{{ $waConfirm }}" target="_blank" rel="noopener noreferrer" class="flex min-h-[50px] items-center justify-between rounded-xl border border-bakery-border bg-bakery-bg px-4 text-base font-semibold text-bakery-ink hover:bg-bakery-surface-muted">
                    <span>Confirmar pedido</span>
                    <flux:icon.chat-bubble-left-ellipsis variant="solid" class="size-5 text-bakery-success" />
                </a>
                <a href="{{ $waDeposit }}" target="_blank" rel="noopener noreferrer" class="flex min-h-[50px] items-center justify-between rounded-xl border border-bakery-border bg-bakery-bg px-4 text-base font-semibold text-bakery-ink hover:bg-bakery-surface-muted">
                    <span>Cobrar sinal com Pix</span>
                    <flux:icon.chat-bubble-left-ellipsis variant="solid" class="size-5 text-bakery-success" />
                </a>
                <a href="{{ $waReminder }}" target="_blank" rel="noopener noreferrer" class="flex min-h-[50px] items-center justify-between rounded-xl border border-bakery-border bg-bakery-bg px-4 text-base font-semibold text-bakery-ink hover:bg-bakery-surface-muted">
                    <span>Lembrar {{ $order->delivery_type === \App\Enums\DeliveryType::Delivery ? 'entrega' : 'retirada' }}</span>
                    <flux:icon.chat-bubble-left-ellipsis variant="solid" class="size-5 text-bakery-success" />
                </a>
                <a href="{{ $waThanks }}" target="_blank" rel="noopener noreferrer" class="flex min-h-[50px] items-center justify-between rounded-xl border border-bakery-border bg-bakery-bg px-4 text-base font-semibold text-bakery-ink hover:bg-bakery-surface-muted">
                    <span>Agradecer cliente</span>
                    <flux:icon.chat-bubble-left-ellipsis variant="solid" class="size-5 text-bakery-success" />
                </a>
            </div>
        </section>

        <flux:button
            type="button"
            wire:click="openCancelModal"
            class="w-full !text-bakery-danger font-semibold"
        >
            Cancelar encomenda
        </flux:button>
    @endif
    </div>
    </div>

    @if ($order->status !== OrderStatus::Cancelled)
        <flux:modal wire:model="showCancelModal" class="max-w-md">
            <div class="flex flex-col gap-4">
                <h2 class="text-lg font-bold text-bakery-ink">Cancelar encomenda?</h2>
                <p class="text-sm text-bakery-muted">
                    A encomenda de <strong>{{ $order->customer->name }}</strong> será marcada como cancelada e deixará de aparecer nas cobranças e na lotação do dia.
                </p>
                <div class="flex flex-col gap-2 sm:flex-row sm:justify-end">
                    <flux:button type="button" wire:click="$set('showCancelModal', false)" class="font-semibold">
                        Manter encomenda
                    </flux:button>
                    <flux:button type="button" wire:click="cancelOrder" variant="danger" class="font-semibold">
                        Confirmar cancelamento
                    </flux:button>
                </div>
            </div>
        </flux:modal>
    @endif

    <flux:modal wire:model="showRollbackModal" class="max-w-md">
        @php($targetRollback = $pendingRollbackStatus ? OrderStatus::tryFrom($pendingRollbackStatus) : null)
        <div class="flex flex-col gap-4">
            <h2 class="text-lg font-bold text-bakery-ink">Voltar etapa da encomenda?</h2>
            <p class="text-sm text-bakery-muted">
                Você está voltando de <strong>{{ $order->status->label() }}</strong> para <strong>{{ $targetRollback?->label() ?? '' }}</strong>. Essa mudança ficará registrada no histórico.
            </p>
            <div class="flex flex-col gap-2 sm:flex-row sm:justify-end">
                <flux:button type="button" wire:click="$set('showRollbackModal', false)" class="font-semibold">
                    Cancelar
                </flux:button>
                <flux:button type="button" wire:click="confirmRollbackStatus" variant="primary" class="!bg-bakery-accent !text-white font-semibold">
                    Voltar para {{ $targetRollback?->label() ?? '' }}
                </flux:button>
            </div>
        </div>
    </flux:modal>
</div>
