<?php

use App\Services\CsvCatalogService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;
use Symfony\Component\HttpFoundation\StreamedResponse;

new #[Layout('layouts::app')] #[Title('Importar e exportar CSV')] class extends Component
{
    use WithFileUploads;

    #[Url(as: 'tipo')]
    public string $type = 'customers';

    public ?UploadedFile $csvFile = null;

    public string $pastedCsv = '';

    public bool $updateDuplicates = false;

    public string $feedbackMessage = '';

    /** @var array{rows: array<int, array<string, mixed>>, valid_count: int, duplicate_count: int, error_count: int}|null */
    public ?array $preview = null;

    public function mount(): void
    {
        if (! array_key_exists($this->type, CsvCatalogService::typeLabels())) {
            $this->type = 'customers';
        }
    }

    public function updatedType(): void
    {
        $this->preview = null;
        $this->csvFile = null;
        $this->pastedCsv = '';
        $this->updateDuplicates = false;
        $this->feedbackMessage = '';
        $this->resetValidation();
    }

    public function downloadTemplate(CsvCatalogService $service): StreamedResponse
    {
        $csv = $service->templateCsv($this->type);
        $slug = CsvCatalogService::fileSlug($this->type);
        $filename = "modelo-{$slug}-confeita.csv";
        $this->feedbackMessage = "Modelo {$filename} baixado.";

        return response()->streamDownload(function () use ($csv): void {
            echo $csv;
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function exportCurrent(CsvCatalogService $service): StreamedResponse
    {
        $csv = $service->exportCsv($this->type);
        $slug = CsvCatalogService::fileSlug($this->type);
        $filename = "exportacao-{$slug}-".now('America/Sao_Paulo')->format('Y-m-d').'.csv';
        $this->feedbackMessage = "Cópia {$filename} exportada.";

        return response()->streamDownload(function () use ($csv): void {
            echo $csv;
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function downloadDatabaseBackup(): ?StreamedResponse
    {
        $filename = 'backup-confeita-'.now('America/Sao_Paulo')->format('Y-m-d-His').'.sqlite';
        $tempPath = storage_path('app/backups/'.$filename);

        $exitCode = Artisan::call('confeita:backup', ['--path' => $tempPath]);
        if ($exitCode !== 0 || ! file_exists($tempPath)) {
            $this->addError('backup', 'Não deu para gerar o backup agora. Tente de novo em alguns segundos.');

            return null;
        }

        $this->feedbackMessage = "Backup completo {$filename} gerado.";

        return response()->streamDownload(function () use ($tempPath): void {
            readfile($tempPath);
        }, $filename, ['Content-Type' => 'application/octet-stream']);
    }

    public function analyzeCsv(CsvCatalogService $service): void
    {
        $this->resetValidation();
        $this->feedbackMessage = '';
        $content = '';
        if ($this->csvFile !== null) {
            $this->validate(['csvFile' => ['file', 'max:2048']]);
            $content = (string) file_get_contents($this->csvFile->getRealPath());
        } elseif (trim($this->pastedCsv) !== '') {
            $content = $this->pastedCsv;
        } else {
            $this->addError('pastedCsv', 'Envie um arquivo CSV ou cole o conteúdo abaixo.');

            return;
        }

        $this->preview = $service->preview($this->type, $content);
        if ($this->preview['rows'] === []) {
            $this->addError('pastedCsv', 'Nenhuma linha encontrada. Confira se há cabeçalho e pelo menos uma linha de dados.');
            $this->preview = null;
        }
    }

    public function confirmImport(CsvCatalogService $service): void
    {
        if ($this->preview === null || $this->preview['rows'] === []) {
            return;
        }

        $result = $service->commit($this->type, $this->preview['rows'], $this->updateDuplicates);

        $this->preview = null;
        $this->csvFile = null;
        $this->pastedCsv = '';

        $parts = [];
        if ($result['created'] > 0) {
            $parts[] = "{$result['created']} cadastrado(s)";
        }
        if ($result['updated'] > 0) {
            $parts[] = "{$result['updated']} atualizado(s)";
        }
        if ($result['skipped'] > 0) {
            $parts[] = "{$result['skipped']} ignorado(s)";
        }

        $this->feedbackMessage = 'Importação concluída: '.($parts !== [] ? implode(', ', $parts) : 'nenhuma alteração').'.';
    }

    public function clearPreview(): void
    {
        $this->preview = null;
    }

    public function with(): array
    {
        return [
            'typeLabels' => CsvCatalogService::typeLabels(),
        ];
    }
};
?>

<div class="flex flex-col gap-5">
    <div>
        <h1 class="text-2xl font-bold tracking-tight text-bakery-ink">Importar e exportar CSV</h1>
        <p class="mt-1 text-sm text-bakery-muted">
            Baixe o modelo, organize seus cadernos em CSV e confira a prévia linha por linha antes de salvar.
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

    <div class="flex flex-wrap gap-2">
        @foreach ($typeLabels as $key => $label)
            <button
                type="button"
                wire:key="csv-tab-{{ $key }}"
                wire:click="$set('type', '{{ $key }}')"
                class="min-h-[44px] rounded-xl border px-4 text-sm font-semibold transition {{ $type === $key ? 'border-bakery-accent bg-bakery-accent text-white' : 'border-bakery-border bg-bakery-surface text-bakery-ink hover:bg-bakery-surface-muted' }}"
            >
                {{ $label }}
            </button>
        @endforeach
    </div>

    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
        <button
            type="button"
            wire:click="downloadTemplate"
            class="flex min-h-[54px] items-center justify-center gap-2 rounded-xl border border-bakery-border bg-bakery-surface px-4 text-sm font-semibold text-bakery-ink transition hover:bg-bakery-surface-muted"
        >
            <flux:icon.document-arrow-down variant="solid" class="size-5 text-bakery-accent" />
            Baixar modelo de {{ mb_strtolower($typeLabels[$type]) }}
        </button>

        <button
            type="button"
            wire:click="exportCurrent"
            class="flex min-h-[54px] items-center justify-center gap-2 rounded-xl border border-bakery-border bg-bakery-surface px-4 text-sm font-semibold text-bakery-ink transition hover:bg-bakery-surface-muted"
        >
            <flux:icon.arrow-up-tray variant="solid" class="size-5 text-bakery-success" />
            Exportar {{ mb_strtolower($typeLabels[$type]) }} atuais (backup)
        </button>
    </div>

    <section class="flex flex-col gap-4 rounded-xl border border-bakery-border bg-bakery-surface p-5">
        <h2 class="text-base font-bold text-bakery-ink">Importar {{ mb_strtolower($typeLabels[$type]) }}</h2>

        <div class="flex flex-col gap-2">
            <span class="text-sm font-semibold text-bakery-ink">Enviar arquivo .csv</span>
            <div class="flex flex-wrap items-center gap-3">
                <label
                    for="csv-upload"
                    class="inline-flex min-h-[44px] cursor-pointer items-center gap-2 rounded-xl border border-bakery-input-border bg-bakery-bg px-4 text-sm font-semibold text-bakery-ink transition hover:bg-bakery-surface-muted"
                >
                    <flux:icon.arrow-up-tray variant="solid" class="size-4 text-bakery-accent" />
                    Escolher arquivo .csv
                </label>
                <span class="text-sm text-bakery-muted">
                    {{ $csvFile ? $csvFile->getClientOriginalName() : 'Nenhum arquivo selecionado' }}
                </span>
            </div>
            <input
                id="csv-upload"
                type="file"
                wire:model="csvFile"
                accept=".csv,text/csv,text/plain"
                class="sr-only"
            />
            @error('csvFile')
                <p role="alert" class="text-xs font-semibold text-bakery-danger">{{ $message }}</p>
            @enderror
        </div>

        <flux:textarea
            wire:model="pastedCsv"
            label="Ou cole o texto CSV aqui"
            rows="6"
            placeholder="Cole o CSV com cabeçalho na primeira linha..."
            class="font-mono text-xs"
        />

        <flux:button
            type="button"
            wire:click="analyzeCsv"
            variant="primary"
            class="w-full !bg-bakery-accent !text-white font-semibold sm:w-fit"
        >
            Conferir prévia antes de importar
        </flux:button>
    </section>

    @if ($preview !== null)
        <section class="flex flex-col gap-4 rounded-xl border border-bakery-border bg-bakery-surface p-5">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2 class="text-base font-bold text-bakery-ink">Prévia da importação</h2>
                    <p class="mt-0.5 text-xs text-bakery-muted tabular-nums">
                        {{ $preview['valid_count'] }} novo(s) · {{ $preview['duplicate_count'] }} duplicado(s) · {{ $preview['error_count'] }} erro(s)
                    </p>
                </div>
                <button type="button" wire:click="clearPreview" class="text-xs font-semibold text-bakery-muted hover:text-bakery-ink">
                    Limpar prévia
                </button>
            </div>

            @if ($preview['duplicate_count'] > 0)
                <div class="rounded-xl border border-bakery-warning/40 bg-bakery-warning-soft p-3.5 text-sm text-bakery-warning">
                    <p class="font-semibold">Duplicados foram detectados e não serão apagados.</p>
                    <div class="mt-2">
                        <flux:checkbox
                            wire:model="updateDuplicates"
                            label="Atualizar os registros duplicados com os dados do CSV (por padrão eles são ignorados)"
                        />
                    </div>
                </div>
            @endif

            <div class="flex flex-col gap-2.5 md:hidden">
                @foreach ($preview['rows'] as $row)
                    <div wire:key="csv-card-{{ $row['line'] }}" class="flex flex-col gap-1.5 rounded-xl border border-bakery-border bg-bakery-bg p-3.5 text-sm">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-xs font-semibold tabular-nums text-bakery-muted">Linha {{ $row['line'] }}</span>
                            @if ($row['status'] === 'ok')
                                <span class="text-xs font-semibold text-bakery-success">Novo</span>
                            @elseif ($row['status'] === 'duplicate')
                                <span class="rounded-full bg-bakery-warning-soft px-2.5 py-0.5 text-xs font-bold text-bakery-warning">Duplicado</span>
                            @else
                                <span class="rounded-full bg-bakery-danger-soft px-2.5 py-0.5 text-xs font-bold text-bakery-danger">Erro</span>
                            @endif
                        </div>
                        <p class="font-semibold text-bakery-ink">{{ $row['summary'] }}</p>
                        @if (filled($row['message']))
                            <p class="text-xs text-bakery-muted">{{ $row['message'] }}</p>
                        @endif
                    </div>
                @endforeach
            </div>

            <div class="hidden overflow-x-auto rounded-xl border border-bakery-border md:block">
                <table class="w-full border-collapse text-left text-sm">
                    <thead class="border-b border-bakery-border bg-bakery-bg text-xs font-semibold text-bakery-muted">
                        <tr>
                            <th class="px-3 py-2.5">Linha</th>
                            <th class="px-3 py-2.5">Situação</th>
                            <th class="px-3 py-2.5">Resumo</th>
                            <th class="px-3 py-2.5">Detalhe</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-bakery-border">
                        @foreach ($preview['rows'] as $row)
                            <tr wire:key="csv-row-{{ $row['line'] }}">
                                <td class="px-3 py-2.5 tabular-nums text-bakery-muted">{{ $row['line'] }}</td>
                                <td class="px-3 py-2.5">
                                    @if ($row['status'] === 'ok')
                                        <span class="text-xs font-semibold text-bakery-success">Novo</span>
                                    @elseif ($row['status'] === 'duplicate')
                                        <span class="rounded-full bg-bakery-warning-soft px-2.5 py-0.5 text-xs font-bold text-bakery-warning">Duplicado</span>
                                    @else
                                        <span class="rounded-full bg-bakery-danger-soft px-2.5 py-0.5 text-xs font-bold text-bakery-danger">Erro</span>
                                    @endif
                                </td>
                                <td class="px-3 py-2.5 font-semibold text-bakery-ink">{{ $row['summary'] }}</td>
                                <td class="px-3 py-2.5 text-xs text-bakery-muted">{{ $row['message'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if ($preview['valid_count'] > 0 || ($preview['duplicate_count'] > 0 && $updateDuplicates))
                <flux:button
                    type="button"
                    wire:click="confirmImport"
                    variant="primary"
                    class="w-full !bg-bakery-success !text-white text-base font-semibold sm:w-fit"
                >
                    Confirmar importação
                </flux:button>
            @endif
        </section>
    @endif

    <section class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-bakery-border bg-bakery-surface p-5">
        <div>
            <h2 class="text-base font-bold text-bakery-ink">Backup completo do sistema</h2>
            <p class="mt-0.5 text-sm text-bakery-muted">
                Para guardar uma cópia inteira de clientes, encomendas, rifas, receitas, compras e estoque, abra a tela de Backup.
            </p>
        </div>

        <a
            href="{{ route('backup.index') }}"
            wire:navigate
            class="inline-flex min-h-[48px] items-center justify-center gap-2 rounded-xl border border-bakery-border bg-bakery-bg px-4 text-sm font-semibold text-bakery-ink hover:bg-bakery-surface-muted"
        >
            <flux:icon.arrow-down-tray variant="solid" class="size-4 text-bakery-accent" />
            Abrir Backup
        </a>
    </section>
</div>
