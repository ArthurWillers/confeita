<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class RestoreDatabaseCommand extends Command
{
    protected $signature = 'confeita:restore {file : Caminho do arquivo .sqlite de backup} {--force : Confirmar restauração sem perguntar}';

    protected $description = 'Restaura um backup completo do banco SQLite com cópia de segurança prévia';

    public function handle(): int
    {
        $backupFile = (string) $this->argument('file');

        if (! file_exists($backupFile)) {
            $this->error("Arquivo de backup não encontrado: {$backupFile}");

            return self::FAILURE;
        }

        $header = file_get_contents($backupFile, false, null, 0, 16);
        if ($header === false || ! str_starts_with($header, 'SQLite format 3')) {
            $this->error('O arquivo informado não é um banco SQLite válido.');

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

        $safetyDir = storage_path('app/backups');
        if (! is_dir($safetyDir)) {
            mkdir($safetyDir, 0755, true);
        }

        if (file_exists($target)) {
            $safetyPath = $safetyDir.'/antes-restauracao-'.now('America/Sao_Paulo')->format('Y-m-d-His').'.sqlite';
            copy($target, $safetyPath);
            $this->line("Cópia de segurança criada em: {$safetyPath}");
        }

        DB::purge('sqlite');
        copy($backupFile, $target);
        DB::reconnect('sqlite');

        $this->info('Banco restaurado com sucesso.');

        return self::SUCCESS;
    }
}
