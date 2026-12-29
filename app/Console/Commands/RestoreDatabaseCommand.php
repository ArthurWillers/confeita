<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\BackupService;
use Illuminate\Console\Command;
use Throwable;

class RestoreDatabaseCommand extends Command
{
    protected $signature = 'confeita:restore {file : Caminho do arquivo .sqlite ou .zip de backup} {--force : Confirmar restauração sem perguntar}';

    protected $description = 'Restaura um backup completo (.sqlite ou .zip) com cópia de segurança prévia';

    public function handle(BackupService $backups): int
    {
        $backupFile = (string) $this->argument('file');

        if (! file_exists($backupFile)) {
            $this->error("Arquivo de backup não encontrado: {$backupFile}");

            return self::FAILURE;
        }

        $target = (string) config('database.connections.sqlite.database');
        if ($target === '' || $target === ':memory:') {
            $this->error('Restauração suporta apenas banco SQLite em arquivo.');

            return self::FAILURE;
        }

        if (! $this->option('force') && ! $this->confirm("Isso vai substituir o banco atual ({$target}). Continuar?")) {
            $this->line('Restauração cancelada.');

            return self::SUCCESS;
        }

        try {
            $result = $backups->restoreFromFile($backupFile);
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        if ($result['safety_path'] !== null) {
            $this->line("Cópia de segurança criada em: {$result['safety_path']}");
        }

        if ($result['restored_files'] > 0) {
            $this->line("Arquivos de fotos/logo restaurados: {$result['restored_files']}");
        }

        $this->info('Banco restaurado com sucesso.');

        return self::SUCCESS;
    }
}
