<?php

use App\Services\BackupService;
use Illuminate\Support\Facades\Artisan;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;
use Symfony\Component\HttpFoundation\StreamedResponse;

new #[Layout('layouts::app')] #[Title('Backup')] class extends Component
{
    use WithFileUploads;

    public string $feedbackMessage = '';

    /** @var mixed */
    public $restoreFile = null;

    public string $restoreConfirmation = '';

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

    public function restoreDatabaseBackup(BackupService $backups): void
    {
        $this->resetValidation(['restoreFile', 'restoreConfirmation']);

        $this->validate([
            'restoreFile' => ['required', 'file', 'max:102400'],
            'restoreConfirmation' => ['required', 'string'],
        ], [
            'restoreFile.required' => 'Escolha um arquivo de backup (.zip ou .sqlite).',
            'restoreConfirmation.required' => 'Digite RESTAURAR para confirmar.',
        ]);

        if (mb_strtoupper(trim($this->restoreConfirmation)) !== 'RESTAURAR') {
            $this->addError('restoreConfirmation', 'Digite exatamente a palavra RESTAURAR para confirmar.');

            return;
        }

        $realPath = $this->restoreFile->getRealPath();
        if (! is_string($realPath) || (! $backups->isZipFile($realPath) && ! $backups->hasValidSqliteHeader($realPath))) {
            $this->addError('restoreFile', 'Esse arquivo não é um backup válido do Confeita (.zip ou .sqlite).');

            return;
        }

        try {
            $result = $backups->restoreFromFile($realPath);
        } catch (Throwable $e) {
            $this->addError('restoreFile', $e->getMessage());

            return;
        }

        $this->restoreFile = null;
        $this->restoreConfirmation = '';

        $extra = $result['restored_files'] > 0
            ? " ({$result['restored_files']} arquivo(s) de foto/logo restaurados)"
            : '';
        $this->feedbackMessage = "Backup restaurado com sucesso{$extra}. Uma cópia de segurança dos dados anteriores foi salva automaticamente.";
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

    <section class="flex flex-col gap-4 rounded-xl border border-bakery-border bg-bakery-surface p-5">
        <div>
            <h2 class="text-base font-bold text-bakery-ink">Restaurar um backup</h2>
            <p class="mt-1 text-sm text-bakery-muted">
                Escolha um arquivo de backup (.zip ou .sqlite) salvo antes. O sistema guarda automaticamente uma cópia de segurança dos seus dados atuais antes de restaurar.
            </p>
        </div>

        <form wire:submit="restoreDatabaseBackup" class="flex flex-col gap-3.5">
            <div class="flex flex-col gap-1.5">
                <label for="restore-backup-file" class="text-[15px] font-semibold text-bakery-ink">
                    Arquivo de backup (.zip ou .sqlite)
                </label>
                <input
                    id="restore-backup-file"
                    type="file"
                    wire:model="restoreFile"
                    accept=".zip,.sqlite,.db"
                    class="block min-h-[48px] w-full rounded-xl border border-bakery-input-border bg-bakery-bg px-3 py-2.5 text-sm text-bakery-ink file:mr-3 file:rounded-lg file:border-0 file:bg-bakery-accent-soft file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-bakery-accent"
                />
                @error('restoreFile')
                    <p role="alert" class="text-xs font-semibold text-bakery-danger">{{ $message }}</p>
                @enderror
            </div>

            <div class="flex flex-col gap-1">
                <flux:input
                    wire:model="restoreConfirmation"
                    label="Digite RESTAURAR para confirmar"
                    placeholder="RESTAURAR"
                    autocomplete="off"
                />
                @error('restoreConfirmation')
                    <p role="alert" class="text-xs font-semibold text-bakery-danger">{{ $message }}</p>
                @enderror
            </div>

            <flux:button
                type="submit"
                icon="arrow-path"
                icon:variant="solid"
                class="w-full !bg-bakery-danger !text-white hover:opacity-90 text-base font-semibold sm:w-fit"
            >
                Restaurar backup agora
            </flux:button>
        </form>
    </section>

    <section class="flex flex-col gap-2 rounded-xl border border-bakery-border bg-bakery-surface p-5">
        <h2 class="text-base font-bold text-bakery-ink">Como guardar com segurança</h2>
        <p class="text-sm text-bakery-muted">
            Guarde esse arquivo em um lugar seguro, como Google Drive, e-mail para você mesmo ou computador.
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
