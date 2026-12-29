<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Process;

afterEach(function (): void {
    if (app()->isDownForMaintenance()) {
        Artisan::call('up');
    }

    Artisan::call('optimize:clear');
});

test('app:update fails when a required binary is missing', function (): void {
    Process::fake([
        'command -v php' => Process::result('/usr/bin/php'),
        'command -v composer' => Process::result('', 'not found', 1),
    ]);

    $this->artisan('app:update', ['--skip-backup' => true])
        ->expectsOutputToContain("O comando 'composer' não está instalado")
        ->assertFailed();

    Process::assertDidntRun('git pull --ff-only');
});

test('app:update cancels when git is up to date and user declines confirmation', function (): void {
    Process::fake([
        'command -v *' => Process::result('/usr/bin/ok'),
        'git fetch origin' => Process::result(),
        'git rev-parse --abbrev-ref HEAD' => Process::result("master\n"),
        'git rev-parse HEAD' => Process::result("abc123\n"),
        'git rev-parse origin/master' => Process::result("abc123\n"),
    ]);

    $this->artisan('app:update', ['--skip-backup' => true])
        ->expectsConfirmation(
            'Deseja executar a atualização (dependências, build, migrations e cache) mesmo assim?',
            'no',
        )
        ->expectsOutputToContain('Atualização cancelada pelo usuário.')
        ->assertSuccessful();

    Process::assertDidntRun('git pull --ff-only');
    Process::assertDidntRun('composer install --no-interaction --optimize-autoloader');
});

test('app:update executes full flow when git has updates and works via confeita:update alias', function (): void {
    Process::fake([
        'command -v supervisorctl' => Process::result('', '', 1),
        'command -v *' => Process::result('/usr/bin/ok'),
        'git fetch origin' => Process::result(),
        'git rev-parse --abbrev-ref HEAD' => Process::result("master\n"),
        'git rev-parse HEAD' => Process::result("oldhash\n"),
        'git rev-parse origin/master' => Process::result("newhash\n"),
        'git pull --ff-only' => Process::result('Updating oldhash..newhash'),
        'composer install*' => Process::result('Installed'),
        'npm ci' => Process::result('added packages'),
        'npm run build' => Process::result('built'),
    ]);

    $this->artisan('confeita:update', ['--skip-backup' => true])
        ->expectsOutputToContain('Novas atualizações encontradas no repositório.')
        ->expectsOutputToContain('Atualização do Confeita concluída com sucesso.')
        ->assertSuccessful();

    expect(app()->isDownForMaintenance())->toBeFalse();

    Process::assertRan('git pull --ff-only');
    Process::assertRan('composer install --no-interaction --optimize-autoloader');
    Process::assertRan('npm ci');
    Process::assertRan('npm run build');
});

test('app:update respects --skip-git and --skip-assets flags', function (): void {
    Process::fake([
        'command -v supervisorctl' => Process::result('', '', 1),
        'command -v *' => Process::result('/usr/bin/ok'),
        'composer install*' => Process::result('Installed'),
    ]);

    $this->artisan('app:update', [
        '--skip-backup' => true,
        '--skip-git' => true,
        '--skip-assets' => true,
    ])
        ->expectsOutputToContain('Atualização do Confeita concluída com sucesso.')
        ->assertSuccessful();

    Process::assertDidntRun('command -v git');
    Process::assertDidntRun('command -v npm');
    Process::assertDidntRun('git pull --ff-only');
    Process::assertDidntRun('npm ci');
    Process::assertDidntRun('npm run build');
    Process::assertRan('composer install --no-interaction --optimize-autoloader');
});

test('app:update returns failure and brings app back up if a step fails', function (): void {
    Process::fake([
        'command -v *' => Process::result('/usr/bin/ok'),
        'composer install*' => Process::result('Installed'),
        'npm ci' => Process::result('ok'),
        'npm run build' => Process::result('', 'Vite build error', 1),
    ]);

    $this->artisan('app:update', [
        '--skip-backup' => true,
        '--skip-git' => true,
    ])
        ->expectsOutputToContain("Falha em 'npm run build': Vite build error")
        ->expectsOutputToContain('Aplicação ativa novamente.')
        ->assertFailed();

    expect(app()->isDownForMaintenance())->toBeFalse();
});

test('app:update warns without failing when supervisor restart requires sudo password', function (): void {
    Process::fake([
        'command -v *' => Process::result('/usr/bin/ok'),
        'composer install*' => Process::result('Installed'),
        'sudo -n supervisorctl restart all' => Process::result('', 'sudo: a password is required', 1),
    ]);

    $this->artisan('app:update', [
        '--skip-backup' => true,
        '--skip-git' => true,
        '--skip-assets' => true,
    ])
        ->expectsOutputToContain('Não foi possível reiniciar o Supervisor automaticamente')
        ->expectsOutputToContain('Atualização do Confeita concluída com sucesso.')
        ->assertSuccessful();
});
