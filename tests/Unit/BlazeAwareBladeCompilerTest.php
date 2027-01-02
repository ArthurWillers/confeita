<?php

declare(strict_types=1);

use App\View\BlazeAwareBladeCompiler;
use Illuminate\Filesystem\Filesystem;

test('getCompiledPath scopes memoization by cachePath when cachePath changes at runtime', function (): void {
    $compiler = new BlazeAwareBladeCompiler(new Filesystem, '/tmp/views-main');
    $viewPath = '/var/www/html/resources/views/example.blade.php';

    $mainCompiled = $compiler->getCompiledPath($viewPath);
    expect($mainCompiled)->toStartWith('/tmp/views-main/');

    $property = new ReflectionProperty($compiler, 'cachePath');
    $property->setValue($compiler, '/tmp/views-main/blaze');

    $blazeCompiled = $compiler->getCompiledPath($viewPath);
    expect($blazeCompiled)
        ->toStartWith('/tmp/views-main/blaze/')
        ->not->toBe($mainCompiled);

    $property->setValue($compiler, '/tmp/views-main');

    expect($compiler->getCompiledPath($viewPath))->toBe($mainCompiled);
});
