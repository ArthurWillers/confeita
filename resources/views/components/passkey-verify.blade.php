@props([
    'optionsRoute' => 'passkey.login-options',
    'submitRoute' => 'passkey.login',
    'label' => __('Sign in with a passkey'),
    'loadingLabel' => __('Authenticating...'),
    'separator' => __('Or continue with email'),
])

@assets
@vite('resources/js/passkeys.js')
@endassets

<div
    x-data="{
        supported: false,
        loading: false,
        error: null,
        updateSupport() {
            this.supported = Boolean(window.Passkeys?.isSupported());
        },
        init() {
            this.updateSupport();

            window.addEventListener('passkeys:ready', () => this.updateSupport(), { once: true });
        },
        isCancelledError(e) {
            const name = String(e?.name || e?.constructor?.name || '');
            const message = String(e?.message || '');

            return name === 'UserCancelledError'
                || name === 'NotAllowedError'
                || name === 'AbortError'
                || /cancel|abort/i.test(message);
        },
        async verify() {
            this.loading = true;
            this.error = null;
            try {
                const response = await window.Passkeys.verify({
                    routes: {
                        options: '{{ route($optionsRoute) }}',
                        submit: '{{ route($submitRoute) }}',
                    },
                });
                Livewire.navigate(response.redirect || '/inicio');
            } catch (e) {
                if (!this.isCancelledError(e)) {
                    this.error = 'Não foi possível validar a passkey. Tente novamente ou use e-mail e senha.';
                }
            } finally {
                this.loading = false;
            }
        },
    }"
>
    <template x-if="supported">
        <div>
            <div class="grid gap-2">
                <flux:button
                    variant="outline"
                    icon="finger-print"
                    icon:variant="solid"
                    class="w-full !border-bakery-input-border !bg-bakery-surface !text-bakery-ink hover:!bg-bakery-surface-muted font-semibold"
                    x-on:click="verify()"
                    x-bind:disabled="loading"
                >
                    <span x-show="!loading">{{ $label }}</span>
                    <span x-show="loading" x-cloak>{{ $loadingLabel }}</span>
                </flux:button>
                <p x-show="error" x-text="error" x-cloak
                   class="text-sm text-center text-bakery-danger"></p>
            </div>

            <div class="relative my-6">
                <div class="absolute inset-0 flex items-center">
                    <div class="w-full border-t border-bakery-border"></div>
                </div>
                <div class="relative flex justify-center text-xs font-medium uppercase tracking-wide">
                    <span class="bg-bakery-surface px-3 text-bakery-muted">
                        {{ $separator }}
                    </span>
                </div>
            </div>
        </div>
    </template>
</div>
