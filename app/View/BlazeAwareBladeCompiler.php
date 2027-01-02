<?php

declare(strict_types=1);

namespace App\View;

use Illuminate\Support\Str;
use Illuminate\View\Compilers\BladeCompiler;

/**
 * Keeps compiled view path memoization scoped by $cachePath.
 *
 * shortcut: Laravel 13.50 memoizes Compiler::getCompiledPath() only by $path,
 * which breaks livewire/blaze 1.0.21 when BladeRenderer temporarily swaps
 * $cachePath to storage/framework/views/blaze during folding. Remove once
 * Laravel or livewire/blaze ships an upstream fix.
 */
class BlazeAwareBladeCompiler extends BladeCompiler
{
    public function getCompiledPath($path): string
    {
        $pathString = (string) $path;
        $key = $this->cachePath."\0".$pathString;

        return $this->compiledPaths[$key] ??= $this->cachePath.'/'.hash('xxh128', 'v2'.Str::after($pathString, $this->basePath)).'.'.$this->compiledExtension;
    }
}
