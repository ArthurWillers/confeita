<x-layouts::auth title="Entrar">
    <div class="flex flex-col gap-5">
        <div class="text-center">
            <h1 class="text-xl font-bold text-bakery-ink">Entrar na sua confeitaria</h1>
            <p class="mt-1 text-sm text-bakery-muted">Use seu e-mail e senha para abrir o caderno.</p>
        </div>

        <x-auth-session-status class="text-center" :status="session('status')" />

        <x-passkey-verify />

        <form method="POST" action="{{ route('login.store') }}" class="flex flex-col gap-4">
            @csrf

            <flux:input
                name="email"
                label="E-mail"
                :value="old('email')"
                type="email"
                required
                autofocus
                autocomplete="email"
                placeholder="contato@confeita.local"
                class="text-base"
            />

            <flux:input
                name="password"
                label="Senha"
                type="password"
                required
                autocomplete="current-password"
                placeholder="Sua senha"
                viewable
                class="text-base"
            />

            @if (Route::has('password.request'))
                <div class="text-right">
                    <flux:link class="text-sm font-medium text-bakery-accent" :href="route('password.request')" wire:navigate>
                        Esqueci minha senha
                    </flux:link>
                </div>
            @endif

            <flux:checkbox name="remember" label="Manter conectado neste celular" :checked="true" />

            <flux:button variant="primary" type="submit" class="mt-1 w-full !bg-bakery-accent !text-white hover:!bg-bakery-accent-dark text-base font-semibold" data-test="login-button">
                Entrar
            </flux:button>
        </form>
    </div>
</x-layouts::auth>
