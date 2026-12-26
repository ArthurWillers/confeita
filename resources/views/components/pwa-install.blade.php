@props(['dismissible' => false])

<div
    x-data="{
        installed: false,
        dismissed: false,
        deferredPrompt: null,
        showGuide: false,
        init() {
            this.installed = window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true;
            if (@js($dismissible)) {
                try {
                    this.dismissed = localStorage.getItem('confeita_pwa_dismissed') === '1';
                } catch (e) {}
            }
            window.addEventListener('beforeinstallprompt', (e) => {
                e.preventDefault();
                this.deferredPrompt = e;
            });
            window.addEventListener('appinstalled', () => {
                this.installed = true;
                this.deferredPrompt = null;
            });
        },
        async install() {
            if (this.deferredPrompt) {
                this.deferredPrompt.prompt();
                await this.deferredPrompt.userChoice.catch(() => {});
                this.deferredPrompt = null;
                return;
            }
            this.showGuide = !this.showGuide;
        },
        dismiss() {
            this.dismissed = true;
            try {
                localStorage.setItem('confeita_pwa_dismissed', '1');
            } catch (e) {}
        }
    }"
    x-show="!installed && !dismissed"
    x-cloak
    class="rounded-xl border border-bakery-border bg-bakery-surface p-4"
>
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="flex min-w-0 items-center gap-3">
            <div class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-bakery-accent-soft text-bakery-accent">
                <flux:icon.device-phone-mobile variant="solid" class="size-5" />
            </div>
            <div class="min-w-0">
                <p class="text-sm font-bold text-bakery-ink">Instalar app no celular</p>
                <p class="text-xs text-bakery-muted">Abra direto da tela inicial como um aplicativo.</p>
            </div>
        </div>

        <div class="flex items-center gap-2">
            <button
                type="button"
                x-on:click="install()"
                class="inline-flex min-h-[44px] items-center justify-center rounded-xl bg-bakery-accent px-4 text-sm font-semibold text-white transition hover:bg-bakery-accent-dark"
            >
                <span x-text="deferredPrompt ? 'Instalar agora' : 'Como instalar'">Como instalar</span>
            </button>
            @if ($dismissible)
                <button
                    type="button"
                    x-on:click="dismiss()"
                    aria-label="Fechar aviso de instalação"
                    class="flex size-11 items-center justify-center rounded-xl text-bakery-muted hover:bg-bakery-surface-muted hover:text-bakery-ink"
                >
                    <flux:icon.x-mark variant="solid" class="size-5" />
                </button>
            @endif
        </div>
    </div>

    <div x-show="showGuide" x-transition.opacity.duration.150ms class="mt-3 grid grid-cols-1 gap-2 border-t border-bakery-border pt-3 text-xs text-bakery-muted sm:grid-cols-2">
        <div class="rounded-lg bg-bakery-bg p-3">
            <p class="font-bold text-bakery-ink">Android (Chrome)</p>
            <p class="mt-0.5">Toque no menu de 3 pontos (⋮) no canto superior e escolha <strong>Instalar app</strong> ou <strong>Adicionar à tela inicial</strong>.</p>
        </div>
        <div class="rounded-lg bg-bakery-bg p-3">
            <p class="font-bold text-bakery-ink">iPhone (Safari)</p>
            <p class="mt-0.5">Toque em <strong>Compartilhar</strong> na barra de baixo e escolha <strong>Adicionar à Tela de Início</strong>.</p>
        </div>
    </div>
</div>
