@props([
    'label' => 'Hora',
    'value' => '',
    'required' => false,
    'disabled' => false,
    'error' => '',
])

@php
    $modelName = $attributes->wire('model')->value();
    $inputId = $attributes->get('id') ?? 'time-br-'.md5($label.$modelName);
    $resolvedError = $error !== '' ? $error : ($modelName ? ($errors->first($modelName) ?? '') : '');
@endphp

<flux:field class="w-full min-w-0">
    <flux:label :for="$inputId" :required="$required">{{ $label }}</flux:label>
    <div
        {{ $attributes->whereStartsWith(['wire:model', 'x-model']) }}
        x-data="{
            value: String(@js((string) $value)),
            handleInput(e) {
                let digits = e.target.value.replace(/\D/g, '').slice(0, 4);
                let out = digits;
                if (digits.length > 2) {
                    out = `${digits.slice(0, 2)}:${digits.slice(2)}`;
                }
                e.target.value = out;
                if (digits.length === 4) {
                    const hh = parseInt(digits.slice(0, 2), 10);
                    const mm = parseInt(digits.slice(2, 4), 10);
                    if (hh >= 0 && hh <= 23 && mm >= 0 && mm <= 59) {
                        this.value = `${digits.slice(0, 2)}:${digits.slice(2, 4)}`;
                    }
                } else if (digits.length === 0) {
                    this.value = '';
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
            maxlength="5"
            placeholder="HH:mm"
            x-bind:value="value"
            x-on:input="handleInput($event)"
            data-flux-control
            @disabled($disabled)
            @required($required)
            class="min-h-[48px] w-full rounded-xl border bg-bakery-surface px-3.5 text-base tabular-nums text-bakery-ink shadow-xs outline-hidden transition placeholder:text-bakery-muted focus:border-bakery-accent focus:ring-2 focus:ring-bakery-accent/30 disabled:cursor-not-allowed disabled:opacity-50 {{ $resolvedError !== '' ? 'border-bakery-danger' : 'border-bakery-input-border hover:border-bakery-muted' }}"
        />
    </div>

    @if ($resolvedError !== '')
        <flux:error :message="$resolvedError" />
    @endif
</flux:field>
