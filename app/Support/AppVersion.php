<?php

declare(strict_types=1);

namespace App\Support;

use Carbon\Carbon;

class AppVersion
{
    public static function commit(): string
    {
        $configured = trim((string) config('app.version', ''));
        if ($configured !== '') {
            return $configured;
        }

        $gitDir = base_path('.git');
        $headFile = $gitDir.'/HEAD';
        if (! is_file($headFile)) {
            return 'dev';
        }

        $head = trim((string) file_get_contents($headFile));
        if (str_starts_with($head, 'ref:')) {
            $ref = trim(substr($head, 4));
            $refPath = $gitDir.'/'.$ref;
            if (is_file($refPath)) {
                $hash = trim((string) file_get_contents($refPath));

                return $hash !== '' ? substr($hash, 0, 7) : 'dev';
            }

            $packedRefs = $gitDir.'/packed-refs';
            if (is_file($packedRefs)) {
                foreach (file($packedRefs, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
                    if (str_starts_with($line, '#') || str_starts_with($line, '^')) {
                        continue;
                    }
                    [$hash, $refName] = array_pad(explode(' ', $line, 2), 2, '');
                    if (trim($refName) === $ref && $hash !== '') {
                        return substr($hash, 0, 7);
                    }
                }
            }

            return 'dev';
        }

        return $head !== '' ? substr($head, 0, 7) : 'dev';
    }

    public static function updatedDate(): ?string
    {
        $gitDir = base_path('.git');
        $headFile = $gitDir.'/HEAD';
        if (! is_file($headFile)) {
            return null;
        }

        $targetFile = $headFile;
        $head = trim((string) file_get_contents($headFile));
        if (str_starts_with($head, 'ref:')) {
            $refPath = $gitDir.'/'.trim(substr($head, 4));
            if (is_file($refPath)) {
                $targetFile = $refPath;
            }
        }

        $mtime = filemtime($targetFile);
        if ($mtime === false) {
            return null;
        }

        return Carbon::createFromTimestamp($mtime, 'America/Sao_Paulo')->format('d/m/Y');
    }

    public static function cacheKey(): string
    {
        $safe = preg_replace('/[^a-zA-Z0-9._-]/', '', self::commit()) ?: 'dev';

        return 'confeita-shell-'.$safe;
    }

    public static function label(): string
    {
        $commit = self::commit();
        $date = self::updatedDate();

        return $date !== null ? "{$commit} · {$date}" : $commit;
    }
}
