@props(['title' => null])

<!DOCTYPE html>
<html lang="pt-BR">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-dvh bg-bakery-bg text-bakery-ink antialiased">
        <div
            class="mx-auto flex min-h-dvh max-w-md flex-col justify-center px-4 py-6 sm:px-5 sm:py-10"
            style="padding-top: max(1.5rem, env(safe-area-inset-top, 0px)); padding-bottom: max(1.5rem, env(safe-area-inset-bottom, 0px)); padding-left: max(1rem, env(safe-area-inset-left, 0px)); padding-right: max(1rem, env(safe-area-inset-right, 0px));"
        >
            <div class="mb-5 flex flex-col items-center text-center sm:mb-7">
                <div class="mb-2.5 flex size-14 items-center justify-center rounded-2xl bg-bakery-accent text-white sm:mb-3 sm:size-16">
                    <flux:icon.cake variant="solid" class="size-8 sm:size-9" />
                </div>
                <p class="text-2xl font-bold tracking-tight text-bakery-ink">Confeita</p>
            </div>

            <div class="rounded-2xl border border-bakery-border bg-bakery-surface p-5 sm:p-6">
                {{ $slot }}
            </div>
        </div>

        @fluxScripts
    </body>
</html>
