@props([
    'label' => 'Data',
    'value' => '',
    'required' => false,
    'disabled' => false,
    'error' => '',
])

@php
    $modelName = $attributes->wire('model')->value();
    $inputId = $attributes->get('id') ?? 'date-br-'.md5($label.$modelName);
    $resolvedError = $error !== '' ? $error : ($modelName ? ($errors->first($modelName) ?? '') : '');
@endphp

<flux:field class="w-full min-w-0">
    <flux:label :for="$inputId" :required="$required">{{ $label }}</flux:label>
    <div
        {{ $attributes->whereStartsWith(['wire:model', 'x-model']) }}
        x-data="{
            value: String(@js((string) $value)),
            display: '',
            init() {
                this.syncFromIso(this.value);
                this.$watch('value', (val) => this.syncFromIso(val));
            },
            syncFromIso(iso) {
                const match = /^(\d{4})-(\d{2})-(\d{2})/.exec(String(iso ?? '').trim());
                if (match) {
                    this.display = `${match[3]}/${match[2]}/${match[1]}`;
                } else if (!iso) {
                    this.display = '';
                }
            },
            handleInput(e) {
                let digits = e.target.value.replace(/\D/g, '').slice(0, 8);
                let out = digits;
                if (digits.length > 4) {
                    out = `${digits.slice(0, 2)}/${digits.slice(2, 4)}/${digits.slice(4)}`;
                } else if (digits.length > 2) {
                    out = `${digits.slice(0, 2)}/${digits.slice(2)}`;
                }
                this.display = out;
                e.target.value = out;
                if (digits.length === 8) {
                    const dd = digits.slice(0, 2);
                    const mm = digits.slice(2, 4);
                    const yyyy = digits.slice(4, 8);
                    const dayNum = parseInt(dd, 10);
                    const monthNum = parseInt(mm, 10);
                    if (monthNum >= 1 && monthNum <= 12 && dayNum >= 1 && dayNum <= 31) {
                        this.value = `${yyyy}-${mm}-${dd}`;
                    }
                } else if (digits.length === 0) {
                    this.value = '';
                }
            },
            pickNative(e) {
                if (e.target.value) {
                    this.value = e.target.value;
                    this.syncFromIso(e.target.value);
                }
            },
        }"
        x-modelable="value"
        class="relative flex w-full items-center"
    >
        <input
            type="text"
            id="{{ $inputId }}"
            inputmode="numeric"
            maxlength="10"
            placeholder="dd/mm/aaaa"
            x-bind:value="display"
            x-on:input="handleInput($event)"
            data-flux-control
            @disabled($disabled)
            @required($required)
            class="min-h-[48px] w-full rounded-xl border bg-bakery-surface px-3.5 pr-12 text-base tabular-nums text-bakery-ink shadow-xs outline-hidden transition placeholder:text-bakery-muted focus:border-bakery-accent focus:ring-2 focus:ring-bakery-accent/30 disabled:cursor-not-allowed disabled:opacity-50 {{ $resolvedError !== '' ? 'border-bakery-danger' : 'border-bakery-input-border hover:border-bakery-muted' }}"
        />
        <label
            class="absolute right-1 flex size-10 cursor-pointer items-center justify-center rounded-lg text-bakery-muted transition hover:bg-bakery-surface-muted hover:text-bakery-ink"
            title="Abrir calendário"
            aria-label="Abrir calendário"
        >
            <flux:icon.calendar-days variant="solid" class="size-5" />
            <input
                type="date"
                tabindex="-1"
                x-bind:value="value"
                x-on:change="pickNative($event)"
                class="sr-only"
                @disabled($disabled)
            />
        </label>
    </div>

    @if ($resolvedError !== '')
        <flux:error :message="$resolvedError" />
    @endif
</flux:field>
