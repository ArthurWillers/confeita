@props([
    'label' => 'Foto (opcional)',
    'file' => null,
    'existingUrl' => null,
    'accept' => 'image/*',
    'description' => 'Toque para tirar uma foto ou escolher da galeria.',
])

@php
    $model = $attributes->wire('model')->value();
    $uploadId = $attributes->get('id') ?? 'photo-'.md5($model.$label);
    $errorMsg = $model ? ($errors->first($model) ?? '') : '';
@endphp

<flux:field class="w-full min-w-0">
    <flux:label :for="$uploadId">{{ $label }}</flux:label>
    <div
        x-data="{ uploading: false, progress: 0 }"
        x-on:livewire-upload-start="uploading = true; progress = 0"
        x-on:livewire-upload-finish="uploading = false; progress = 100"
        x-on:livewire-upload-cancel="uploading = false"
        x-on:livewire-upload-error="uploading = false"
        x-on:livewire-upload-progress="progress = $event.detail.progress"
        class="flex flex-col gap-3"
    >
        <label
            for="{{ $uploadId }}"
            class="flex min-h-[88px] cursor-pointer items-center gap-4 rounded-xl border border-dashed bg-bakery-surface p-4 transition hover:bg-bakery-surface-muted {{ $errorMsg !== '' ? 'border-bakery-danger' : 'border-bakery-border' }}"
        >
            @if ($file && method_exists($file, 'temporaryUrl') && $file->isPreviewable())
                <img src="{{ $file->temporaryUrl() }}" alt="Prévia da foto" class="size-16 shrink-0 rounded-xl object-cover" />
            @elseif ($existingUrl)
                <img src="{{ $existingUrl }}" alt="Foto atual" class="size-16 shrink-0 rounded-xl object-cover" />
            @else
                <div class="flex size-16 shrink-0 items-center justify-center rounded-xl bg-bakery-surface-muted text-bakery-muted">
                    <flux:icon.camera variant="solid" class="size-7" />
                </div>
            @endif

            <div class="min-w-0 flex-1">
                <p class="text-base font-semibold text-bakery-ink">
                    {{ $file || $existingUrl ? 'Trocar foto' : 'Adicionar foto' }}
                </p>
                <p class="mt-0.5 text-sm text-bakery-muted">{{ $description }}</p>
            </div>

            <input
                type="file"
                id="{{ $uploadId }}"
                accept="{{ $accept }}"
                {{ $attributes->whereStartsWith('wire:model') }}
                class="sr-only"
            />
        </label>

        <div x-cloak x-show="uploading" class="flex items-center gap-3 text-sm text-bakery-muted" role="status">
            <progress max="100" x-bind:value="progress" class="h-2 flex-1 rounded-full accent-bakery-accent"></progress>
            <span class="tabular-nums" x-text="`${progress}%`"></span>
        </div>

        @if ($errorMsg !== '')
            <flux:error :message="$errorMsg" />
        @endif
    </div>
</flux:field>
