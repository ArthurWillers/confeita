@props([
    'label',
    'options' => [],
    'name' => '',
    'value' => '',
    'placeholder' => 'Selecione uma opção',
    'searchable' => false,
    'disabled' => false,
    'required' => false,
    'error' => '',
    'empty' => 'Nenhuma opção encontrada.',
])

@php
    $modelName = $attributes->wire('model')->value();
    $selectId = $attributes->get('id') ?? 'select-'.md5($name.$label.$modelName);
    $resolvedError = $error !== '' ? $error : ($modelName ? ($errors->first($modelName) ?? '') : '');
@endphp

<flux:field class="w-full min-w-0">
    <flux:label :for="$selectId" :required="$required">{{ $label }}</flux:label>
    <div
        {{ $attributes->whereStartsWith(['wire:model', 'x-model']) }}
        {{ $attributes->only('class')->class('relative w-full min-w-0') }}
        x-data="{
            value: String(@js((string) $value)),
            query: '',
            open: false,
            openUp: false,
            optionsMap: @js($options),
            normalize(text) {
                return String(text ?? '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLocaleLowerCase('pt-BR');
            },
            label() {
                const match = Object.entries(this.optionsMap).find(([k]) => String(k) === String(this.value));
                return match ? match[1] : @js($placeholder);
            },
            matches(optionLabel) {
                if (!this.query.trim()) return true;
                return this.normalize(optionLabel).includes(this.normalize(this.query.trim()));
            },
            filteredEntries() {
                return Object.entries(this.optionsMap).filter(([, label]) => this.matches(label));
            },
            toggle() {
                if (@js((bool) $disabled)) return;
                this.open = !this.open;
                if (this.open) {
                    const rect = this.$refs.trigger?.getBoundingClientRect();
                    this.openUp = rect ? ((window.innerHeight - rect.bottom) < 280 && rect.top > 240) : false;
                    this.$nextTick(() => this.$refs.search?.focus());
                }
            },
            choose(val) {
                this.value = String(val);
                this.query = '';
                this.open = false;
                this.$refs.trigger?.focus();
            },
            close() {
                this.open = false;
                this.query = '';
            },
        }"
        x-modelable="value"
        x-on:click.outside="close()"
        x-on:keydown.escape.stop.prevent="close(); $refs.trigger?.focus()"
    >
        <input type="hidden" name="{{ $name }}" x-bind:value="value" @disabled($disabled) />

        <button
            type="button"
            id="{{ $selectId }}"
            x-ref="trigger"
            data-flux-control
            @disabled($disabled)
            aria-haspopup="listbox"
            x-bind:aria-expanded="open"
            x-bind:aria-invalid="@js($resolvedError !== '')"
            class="select-trigger flex min-h-[48px] w-full items-center justify-between gap-3 rounded-xl border bg-bakery-surface px-3.5 text-start text-base shadow-xs outline-hidden transition disabled:cursor-not-allowed disabled:opacity-50 {{ $resolvedError !== '' ? 'border-bakery-danger' : 'border-bakery-input-border hover:border-bakery-muted' }}"
            x-bind:class="!value ? 'text-bakery-muted' : 'text-bakery-ink'"
            x-on:click="toggle()"
        >
            <span class="min-w-0 flex-1 truncate" x-text="label()">{{ $options[$value] ?? $placeholder }}</span>
            <flux:icon.chevron-down variant="solid" class="size-5 shrink-0 text-bakery-muted transition" x-bind:class="open ? 'rotate-180' : ''" />
        </button>

        <div
            x-cloak
            x-show="open"
            x-transition.opacity.duration.150ms
            x-on:click="close()"
            aria-hidden="true"
            class="fixed inset-0 z-40 bg-bakery-ink/40 sm:hidden"
        ></div>

        <div
            x-cloak
            x-show="open"
            x-transition.opacity.duration.150ms
            x-bind:class="openUp ? 'sm:bottom-full sm:mb-1.5 sm:top-auto' : 'sm:top-full sm:mt-1.5 sm:bottom-auto'"
            class="fixed inset-x-0 bottom-0 z-50 flex max-h-[75dvh] flex-col overflow-hidden rounded-t-2xl border border-bakery-border bg-bakery-surface pb-[max(0.75rem,env(safe-area-inset-bottom,0px))] shadow-xl sm:absolute sm:inset-x-0 sm:max-h-none sm:rounded-xl sm:pb-0 sm:shadow-lg"
        >
            <div class="flex items-center justify-between gap-2 border-b border-bakery-border px-4 py-2.5 sm:hidden">
                <span class="truncate text-sm font-bold text-bakery-ink">{{ $label }}</span>
                <button
                    type="button"
                    x-on:click="close(); $refs.trigger?.focus()"
                    aria-label="Fechar"
                    class="-mr-1.5 flex size-10 shrink-0 items-center justify-center rounded-xl text-bakery-muted hover:bg-bakery-surface-muted hover:text-bakery-ink"
                >
                    <flux:icon.x-mark variant="solid" class="size-5" />
                </button>
            </div>

            @if ($searchable && count($options) > 5)
                <div class="border-b border-bakery-border p-2">
                    <input
                        type="search"
                        x-ref="search"
                        x-model="query"
                        placeholder="Buscar..."
                        aria-label="Buscar {{ mb_strtolower($label) }}"
                        class="min-h-[44px] w-full rounded-lg border border-bakery-border bg-bakery-bg px-3 text-base text-bakery-ink placeholder:text-bakery-muted focus:border-bakery-accent focus:outline-hidden focus:ring-2 focus:ring-bakery-accent/30"
                    />
                </div>
            @endif

            <div role="listbox" aria-label="{{ $label }}" class="min-h-0 flex-1 overflow-y-auto overscroll-contain p-1.5 sm:max-h-56">
                <template x-for="[optVal, optLabel] in filteredEntries()" :key="optVal">
                    <button
                        type="button"
                        role="option"
                        x-bind:aria-selected="String(value) === String(optVal)"
                        x-on:click="choose(optVal)"
                        class="flex min-h-[46px] w-full items-center justify-between gap-2 rounded-lg px-3 py-2 text-start text-base transition hover:bg-bakery-surface-muted sm:min-h-[44px]"
                        x-bind:class="String(value) === String(optVal) ? 'bg-bakery-accent-soft font-semibold text-bakery-accent' : 'text-bakery-ink'"
                    >
                        <span class="min-w-0 flex-1 break-words" x-text="optLabel"></span>
                        <flux:icon.check-circle variant="solid" class="size-5 shrink-0 text-bakery-accent" x-show="String(value) === String(optVal)" />
                    </button>
                </template>
                <p x-show="filteredEntries().length === 0" class="px-3 py-4 text-center text-sm text-bakery-muted">
                    {{ $empty }}
                </p>
            </div>
        </div>
    </div>

    @if ($resolvedError !== '')
        <flux:error :message="$resolvedError" />
    @endif
</flux:field>
