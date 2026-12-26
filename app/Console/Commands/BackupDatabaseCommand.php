<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class BackupDatabaseCommand extends Command
{
    protected $signature = 'confeita:backup {--path= : Caminho opcional do arquivo de destino}';

    protected $description = 'Cria um backup completo e consistente do banco SQLite';

    public function handle(): int
    {
        $source = (string) config('database.connections.sqlite.database');

        if ($source === '' || $source === ':memory:' || ! file_exists($source)) {
            $this->error('Banco SQLite não encontrado para backup.');

            return self::FAILURE;
        }

        $target = (string) ($this->option('path') ?: storage_path('app/backups/confeita-'.now('America/Sao_Paulo')->format('Y-m-d-His').'.sqlite'));
        $dir = dirname($target);

        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        if (file_exists($target)) {
            unlink($target);
        }

        $escaped = str_replace("'", "''", $target);
        DB::connection('sqlite')->statement("VACUUM INTO '{$escaped}'");

        $this->info("Backup salvo em: {$target}");

        return self::SUCCESS;
    }
}
