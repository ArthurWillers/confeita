@props(['title' => null])

<!DOCTYPE html>
<html lang="pt-BR">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-bakery-bg text-bakery-ink antialiased">
        <div class="mx-auto flex min-h-screen max-w-md flex-col justify-center px-5 py-10">
            <div class="mb-7 flex flex-col items-center text-center">
                <div class="mb-3 flex size-16 items-center justify-center rounded-2xl bg-bakery-accent text-white">
                    <flux:icon.cake variant="solid" class="size-9" />
                </div>
                <p class="text-2xl font-bold tracking-tight text-bakery-ink">Confeita</p>
            </div>

            <div class="rounded-2xl border border-bakery-border bg-bakery-surface p-6">
                {{ $slot }}
            </div>
        </div>

        @fluxScripts
    </body>
</html>
