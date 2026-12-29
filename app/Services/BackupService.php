<?php

declare(strict_types=1);

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use SplFileInfo;
use ZipArchive;

class BackupService
{
    public const string SQLITE_HEADER = 'SQLite format 3';

    public function createSqliteBackup(?string $targetPath = null): string
    {
        $source = $this->sqliteDatabasePath();

        if ($source === '' || $source === ':memory:' || ! file_exists($source)) {
            throw new RuntimeException('Banco SQLite não encontrado para backup.');
        }

        $target = $targetPath ?: $this->defaultBackupDir().'/confeita-'.now('America/Sao_Paulo')->format('Y-m-d-His').'.sqlite';
        $this->ensureDirectory(dirname($target));

        if (file_exists($target)) {
            unlink($target);
        }

        $escaped = str_replace("'", "''", $target);
        DB::connection('sqlite')->statement("VACUUM INTO '{$escaped}'");

        return $target;
    }

    public function createFullZipBackup(?string $targetPath = null, ?string $publicStoragePath = null): string
    {
        if (! class_exists(ZipArchive::class)) {
            throw new RuntimeException('Extensão PHP zip não está instalada.');
        }

        $target = $targetPath ?: $this->defaultBackupDir().'/confeita-'.now('America/Sao_Paulo')->format('Y-m-d-His').'.zip';
        $this->ensureDirectory(dirname($target));

        $tempSqlite = sys_get_temp_dir().'/confeita-vacuum-'.uniqid('', true).'.sqlite';
        $this->createSqliteBackup($tempSqlite);

        $zip = new ZipArchive;
        if ($zip->open($target, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            @unlink($tempSqlite);
            throw new RuntimeException("Não foi possível criar o arquivo ZIP em: {$target}");
        }

        $addedFiles = 0;

        try {
            $zip->addFile($tempSqlite, 'database.sqlite');

            $storageRoot = rtrim($publicStoragePath ?? storage_path('app/public'), '/\\');
            if (is_dir($storageRoot)) {
                $iterator = new RecursiveIteratorIterator(
                    new RecursiveDirectoryIterator($storageRoot, RecursiveDirectoryIterator::SKIP_DOTS),
                );

                /** @var SplFileInfo $file */
                foreach ($iterator as $file) {
                    if (! $file->isFile()) {
                        continue;
                    }

                    $realPath = $file->getPathname();
                    $relative = ltrim(str_replace('\\', '/', substr($realPath, strlen($storageRoot))), '/');

                    if ($relative === '' || str_contains($relative, '..')) {
                        continue;
                    }

                    $zip->addFile($realPath, 'storage/'.$relative);
                    $addedFiles++;
                }
            }

            $zip->addFromString('manifest.json', (string) json_encode([
                'app' => config('app.name', 'Confeita'),
                'created_at' => now('America/Sao_Paulo')->toIso8601String(),
                'storage_files' => $addedFiles,
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

            $zip->close();
        } finally {
            @unlink($tempSqlite);
        }

        return $target;
    }

    public function pruneBackups(int $keep = 14, ?string $backupDir = null): int
    {
        if ($keep < 1) {
            return 0;
        }

        $dir = $backupDir ?? $this->defaultBackupDir();
        if (! is_dir($dir)) {
            return 0;
        }

        $files = array_merge(
            glob($dir.'/confeita-*.zip') ?: [],
            glob($dir.'/confeita-*.sqlite') ?: [],
        );

        usort($files, static fn (string $a, string $b): int => (filemtime($b) ?: 0) <=> (filemtime($a) ?: 0) ?: strcmp($b, $a));

        $deleted = 0;
        foreach (array_slice($files, $keep) as $oldFile) {
            if (is_file($oldFile) && @unlink($oldFile)) {
                $deleted++;
            }
        }

        return $deleted;
    }

    /**
     * @return array{filename: string, path: string, size_bytes: int, created_at: Carbon}|null
     */
    public function latestBackupInfo(?string $backupDir = null): ?array
    {
        $dir = $backupDir ?? $this->defaultBackupDir();
        if (! is_dir($dir)) {
            return null;
        }

        $files = array_merge(
            glob($dir.'/confeita-*.zip') ?: [],
            glob($dir.'/backup-confeita-*.zip') ?: [],
            glob($dir.'/confeita-*.sqlite') ?: [],
            glob($dir.'/backup-confeita-*.sqlite') ?: [],
        );

        if ($files === []) {
            return null;
        }

        usort($files, static fn (string $a, string $b): int => (filemtime($b) ?: 0) <=> (filemtime($a) ?: 0) ?: strcmp($b, $a));

        $latest = $files[0];
        $mtime = filemtime($latest) ?: time();

        return [
            'filename' => basename($latest),
            'path' => $latest,
            'size_bytes' => filesize($latest) ?: 0,
            'created_at' => Carbon::createFromTimestamp($mtime, 'America/Sao_Paulo'),
        ];
    }

    public function hasValidSqliteHeader(string $filePath): bool
    {
        if (! is_file($filePath)) {
            return false;
        }

        $header = file_get_contents($filePath, false, null, 0, 16);

        return $header !== false && str_starts_with($header, self::SQLITE_HEADER);
    }

    public function isZipFile(string $filePath): bool
    {
        if (! is_file($filePath)) {
            return false;
        }

        $header = file_get_contents($filePath, false, null, 0, 4);

        return $header === "PK\x03\x04";
    }

    /**
     * @return array{safety_path: ?string, restored_files: int}
     */
    public function restoreFromFile(string $backupFile, ?string $publicStoragePath = null, ?string $safetyDir = null): array
    {
        if (! is_file($backupFile)) {
            throw new RuntimeException("Arquivo de backup não encontrado: {$backupFile}");
        }

        $target = $this->sqliteDatabasePath();
        if ($target === '' || $target === ':memory:') {
            throw new RuntimeException('Restauração suporta apenas banco SQLite em arquivo.');
        }

        $isZip = $this->isZipFile($backupFile);
        $tempSqlite = null;
        $restoredFiles = 0;

        try {
            if ($isZip) {
                $tempSqlite = $this->extractSqliteFromZip($backupFile);
                $sqliteSource = $tempSqlite;
            } else {
                if (! $this->hasValidSqliteHeader($backupFile)) {
                    throw new RuntimeException('O arquivo informado não é um backup válido (.sqlite ou .zip do Confeita).');
                }
                $sqliteSource = $backupFile;
            }

            $safetyPath = null;
            $resolvedSafetyDir = $safetyDir ?? $this->defaultBackupDir();
            $this->ensureDirectory($resolvedSafetyDir);

            if (is_file($target)) {
                $safetyPath = $resolvedSafetyDir.'/antes-restauracao-'.now('America/Sao_Paulo')->format('Y-m-d-His').'.sqlite';
                copy($target, $safetyPath);
            }

            DB::purge('sqlite');
            copy($sqliteSource, $target);
            DB::reconnect('sqlite');

            if ($isZip) {
                $restoredFiles = $this->restoreStorageFilesFromZip($backupFile, $publicStoragePath ?? storage_path('app/public'));
            }

            return [
                'safety_path' => $safetyPath,
                'restored_files' => $restoredFiles,
            ];
        } finally {
            if ($tempSqlite !== null) {
                @unlink($tempSqlite);
            }
        }
    }

    private function extractSqliteFromZip(string $zipPath): string
    {
        if (! class_exists(ZipArchive::class)) {
            throw new RuntimeException('Extensão PHP zip não está instalada.');
        }

        $zip = new ZipArchive;
        if ($zip->open($zipPath) !== true) {
            throw new RuntimeException('Não foi possível abrir o arquivo ZIP de backup.');
        }

        try {
            $stream = $zip->getStream('database.sqlite');
            if ($stream === false) {
                throw new RuntimeException('O arquivo ZIP não contém o banco database.sqlite.');
            }

            $tempSqlite = sys_get_temp_dir().'/confeita-restore-'.uniqid('', true).'.sqlite';
            file_put_contents($tempSqlite, $stream);
            fclose($stream);

            if (! $this->hasValidSqliteHeader($tempSqlite)) {
                @unlink($tempSqlite);
                throw new RuntimeException('O banco dentro do arquivo ZIP não é um SQLite válido.');
            }

            return $tempSqlite;
        } finally {
            $zip->close();
        }
    }

    private function restoreStorageFilesFromZip(string $zipPath, string $publicStoragePath): int
    {
        $zip = new ZipArchive;
        if ($zip->open($zipPath) !== true) {
            return 0;
        }

        $restored = 0;
        $storageRoot = rtrim($publicStoragePath, '/\\');
        $this->ensureDirectory($storageRoot);

        try {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $entryName = $zip->getNameIndex($i);
                if (! is_string($entryName) || ! str_starts_with($entryName, 'storage/') || str_ends_with($entryName, '/')) {
                    continue;
                }

                $relative = substr($entryName, strlen('storage/'));
                if ($relative === '' || str_contains($relative, '..') || str_starts_with($relative, '/')) {
                    continue;
                }

                $destination = $storageRoot.'/'.$relative;
                $this->ensureDirectory(dirname($destination));

                $stream = $zip->getStream($entryName);
                if ($stream !== false) {
                    file_put_contents($destination, $stream);
                    fclose($stream);
                    $restored++;
                }
            }
        } finally {
            $zip->close();
        }

        return $restored;
    }

    private function sqliteDatabasePath(): string
    {
        return (string) config('database.connections.sqlite.database');
    }

    private function defaultBackupDir(): string
    {
        return storage_path('app/backups');
    }

    private function ensureDirectory(string $dir): void
    {
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
    }
}
