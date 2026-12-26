@props([
    'label' => null,
    'name' => '',
    'placeholder' => '0,00',
    'required' => false,
    'disabled' => false,
    'helper' => null,
])

@php
    $modelName = $attributes->wire('model')->value();
    $inputId = $attributes->get('id') ?? 'money-'.md5($name.$label.$modelName);
    $errorMsg = $modelName ? ($errors->first($modelName) ?? '') : '';
@endphp

<flux:field class="w-full min-w-0">
    @if ($label)
        <flux:label :for="$inputId" :required="$required">{{ $label }}</flux:label>
    @endif
    <div class="relative flex items-center">
        <span class="pointer-events-none absolute left-3.5 text-base font-semibold text-bakery-muted">R$</span>
        <input
            type="text"
            inputmode="decimal"
            id="{{ $inputId }}"
            name="{{ $name }}"
            placeholder="{{ $placeholder }}"
            data-flux-control
            @required($required)
            @disabled($disabled)
            {{ $attributes->whereStartsWith(['wire:model', 'x-model', 'wire:change']) }}
            class="min-h-[48px] w-full rounded-xl border bg-bakery-surface py-2.5 pl-11 pr-3.5 text-base font-medium text-bakery-ink tabular-nums placeholder:text-bakery-placeholder focus:border-bakery-accent focus:outline-hidden focus:ring-2 focus:ring-bakery-accent/30 disabled:opacity-50 {{ $errorMsg !== '' ? 'border-bakery-danger' : 'border-bakery-border' }}"
        />
    </div>
    @if ($helper)
        <p class="text-xs text-bakery-muted">{{ $helper }}</p>
    @endif
    @if ($errorMsg !== '')
        <flux:error :message="$errorMsg" />
    @endif
</flux:field>
