<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\BackupService;
use Illuminate\Console\Command;
use Throwable;

class BackupDatabaseCommand extends Command
{
    protected $signature = 'confeita:backup
        {--path= : Caminho opcional do arquivo de destino (.sqlite ou .zip)}
        {--zip : Gera backup completo em .zip (SQLite + fotos e logo)}
        {--keep=14 : Quantidade máxima de backups automáticos mantidos na pasta padrão}';

    protected $description = 'Cria um backup completo do banco SQLite (e fotos/logo em .zip) com retenção automática';

    public function handle(BackupService $backups): int
    {
        $pathOption = (string) ($this->option('path') ?? '');
        $useZip = (bool) $this->option('zip') || str_ends_with(mb_strtolower($pathOption), '.zip');
        $targetPath = $pathOption !== '' ? $pathOption : null;

        try {
            $savedPath = $useZip
                ? $backups->createFullZipBackup($targetPath)
                : $backups->createSqliteBackup($targetPath);
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        if ($targetPath === null) {
            $keep = max(1, (int) $this->option('keep'));
            $removed = $backups->pruneBackups($keep);
            if ($removed > 0) {
                $this->line("Retenção aplicada: {$removed} backup(s) antigo(s) removido(s).");
            }
        }

        $this->info("Backup salvo em: {$savedPath}");

        return self::SUCCESS;
    }
}
