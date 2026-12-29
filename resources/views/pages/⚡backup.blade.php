<?php

use App\Services\BackupService;
use Illuminate\Support\Facades\Artisan;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Symfony\Component\HttpFoundation\StreamedResponse;

new #[Layout('layouts::app')] #[Title('Backup')] class extends Component
{
    public string $feedbackMessage = '';

    public function downloadDatabaseBackup(): ?StreamedResponse
    {
        $filename = 'backup-confeita-'.now('America/Sao_Paulo')->format('Y-m-d-His').'.zip';
        $tempPath = storage_path('app/backups/'.$filename);

        $exitCode = Artisan::call('confeita:backup', ['--path' => $tempPath, '--zip' => true]);
        if ($exitCode !== 0 || ! file_exists($tempPath)) {
            $this->addError('backup', 'Não deu para gerar o backup agora. Tente de novo em alguns segundos.');

            return null;
        }

        $this->feedbackMessage = "Backup {$filename} pronto e baixado.";

        return response()->streamDownload(function () use ($tempPath): void {
            readfile($tempPath);
        }, $filename, ['Content-Type' => 'application/zip']);
    }

    public function with(BackupService $backups): array
    {
        return [
            'latestBackup' => $backups->latestBackupInfo(),
        ];
    }
};
?>

<div class="flex flex-col gap-5">
    <div>
        <h1 class="text-2xl font-bold tracking-tight text-bakery-ink">Backup</h1>
        <p class="mt-1 text-sm text-bakery-muted">
            Guarde uma cópia completa dos seus clientes, encomendas, rifas, produtos, receitas, compras e estoque.
        </p>
    </div>

    @if ($feedbackMessage !== '')
        <div role="status" class="flex items-center justify-between gap-3 rounded-xl border border-bakery-success/30 bg-bakery-success-soft px-4 py-3 text-sm font-semibold text-bakery-success">
            <span class="flex items-center gap-2">
                <flux:icon.check-circle variant="solid" class="size-5 shrink-0" />
                <span>{{ $feedbackMessage }}</span>
            </span>
            <button type="button" wire:click="$set('feedbackMessage', '')" aria-label="Fechar aviso" class="text-bakery-success/80 hover:text-bakery-success">
                <flux:icon.x-mark variant="solid" class="size-4" />
            </button>
        </div>
    @endif

    <section class="flex flex-col gap-4 rounded-xl border border-bakery-border bg-bakery-surface p-5">
        <div>
            <h2 class="text-base font-bold text-bakery-ink">Cópia completa da confeitaria</h2>
            <p class="mt-1 text-sm text-bakery-muted">
                O arquivo salvo inclui seus dados, fotos de produtos e logo. O sistema também faz uma cópia automática todo dia (mantendo as 14 mais recentes).
            </p>
            <p class="mt-2 text-xs font-semibold text-bakery-muted tabular-nums">
                @if ($latestBackup !== null)
                    Último backup salvo: {{ $latestBackup['created_at']->format('d/m/Y \à\s H:i') }} ({{ $latestBackup['filename'] }})
                @else
                    Nenhum backup salvo ainda.
                @endif
            </p>
        </div>

        @error('backup')
            <p role="alert" class="text-xs font-semibold text-bakery-danger">{{ $message }}</p>
        @enderror

        <flux:button
            type="button"
            wire:click="downloadDatabaseBackup"
            variant="primary"
            icon="arrow-down-tray"
            icon:variant="solid"
            class="w-full !bg-bakery-accent !text-white hover:!bg-bakery-accent-dark text-base font-semibold sm:w-fit"
        >
            Baixar backup completo
        </flux:button>
    </section>

    <section class="flex flex-col gap-2 rounded-xl border border-bakery-border bg-bakery-surface p-5">
        <h2 class="text-base font-bold text-bakery-ink">Como guardar e restaurar</h2>
        <p class="text-sm text-bakery-muted">
            Guarde esse arquivo em um lugar seguro, como Google Drive, e-mail para você mesmo ou computador.
        </p>
        <p class="text-sm text-bakery-muted">
            Se algum dia precisar voltar seus dados, basta enviar o último arquivo de backup para quem instalou o Confeita para você.
        </p>
    </section>

    <a
        href="{{ route('data.index') }}"
        wire:navigate
        class="inline-flex min-h-[48px] w-full items-center justify-center gap-2 rounded-xl border border-bakery-border bg-bakery-surface px-4 text-sm font-semibold text-bakery-ink hover:bg-bakery-surface-muted sm:w-fit"
    >
        <flux:icon.arrow-up-tray variant="solid" class="size-4 text-bakery-accent" />
        Ir para importar e exportar planilhas CSV
    </a>
</div>
