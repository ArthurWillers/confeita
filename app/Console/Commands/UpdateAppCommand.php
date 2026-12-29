<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Contracts\Process\ProcessResult;
use Illuminate\Support\Facades\Process;
use RuntimeException;
use Throwable;

class UpdateAppCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'app:update
        {--force : Executa a atualização mesmo quando o Git já está atualizado}
        {--skip-backup : Pula o backup automático do banco SQLite antes de atualizar}
        {--skip-git : Pula a checagem e o git pull}
        {--skip-assets : Pula npm ci e npm run build}
        {--seed : Executa db:seed --force após as migrações}';

    /**
     * Command aliases.
     *
     * @var list<string>
     */
    protected $aliases = ['confeita:update'];

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Atualiza o Confeita (backup, git pull, composer, npm/vite, migrations, cache e fila)';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $nonInteractive = (bool) $this->option('no-interaction');
        $force = (bool) $this->option('force');
        $skipBackup = (bool) $this->option('skip-backup');
        $skipGit = (bool) $this->option('skip-git');
        $skipAssets = (bool) $this->option('skip-assets');
        $runSeeders = (bool) $this->option('seed');

        $this->info('Iniciando processo de atualização do Confeita...');

        if (! $this->checkRequiredCommands($skipGit, $skipAssets)) {
            return self::FAILURE;
        }

        if (! $skipGit) {
            if ($this->hasGitUpdates()) {
                $this->info('Novas atualizações encontradas no repositório.');
            } else {
                $this->warn('O repositório local já está na versão mais recente.');

                $proceed = $force || $nonInteractive || $this->confirm(
                    'Deseja executar a atualização (dependências, build, migrations e cache) mesmo assim?',
                    false,
                );

                if (! $proceed) {
                    $this->info('Atualização cancelada pelo usuário.');

                    return self::SUCCESS;
                }
            }
        }

        if (! $skipBackup && ! $this->createPreUpdateBackup()) {
            return self::FAILURE;
        }

        $maintenanceEnabled = false;

        try {
            $this->call('down');
            $maintenanceEnabled = true;
            $this->info('Aplicação em modo de manutenção.');

            if (! $skipGit) {
                $this->runShellStep('Atualizando código fonte (git pull)...', 'git pull --ff-only');
            }

            $composerCmd = 'composer install --no-interaction --optimize-autoloader';
            if (app()->isProduction()) {
                $composerCmd .= ' --no-dev';
            }
            $this->runShellStep('Instalando dependências do PHP (Composer)...', $composerCmd);

            if (! $skipAssets) {
                $this->runShellStep('Instalando dependências do Front-end (NPM)...', 'npm ci');
                $this->runShellStep('Compilando assets (Vite)...', 'npm run build');
            }

            $this->info('Executando migrações do banco de dados...');
            if ($this->callSilent('migrate', ['--force' => true]) !== self::SUCCESS) {
                throw new RuntimeException('Falha ao executar migrações do banco de dados.');
            }

            if (! is_link(public_path('storage'))) {
                $this->info('Criando link simbólico do storage...');
                $this->callSilent('storage:link', ['--relative' => true]);
            }

            if ($runSeeders) {
                $this->info('Populando o banco de dados (seeders)...');
                if ($this->callSilent('db:seed', ['--force' => true]) !== self::SUCCESS) {
                    throw new RuntimeException('Falha ao executar seeders.');
                }
            }

            $this->info('Otimizando caches do Laravel...');
            $this->callSilent('optimize:clear');
            $this->callSilent('optimize');

            $this->info('Sinalizando reinício dos workers de fila...');
            $this->callSilent('queue:restart');

            $this->restartSupervisorIfPresent();

            $this->info('Atualização do Confeita concluída com sucesso.');

            return self::SUCCESS;
        } catch (Throwable $e) {
            $this->error('Erro durante a atualização: '.$e->getMessage());
            $this->error('O processo foi interrompido.');

            return self::FAILURE;
        } finally {
            if ($maintenanceEnabled) {
                $this->call('up');
                $this->info('Aplicação ativa novamente.');
            }
        }
    }

    /**
     * Verifica se os binários necessários estão disponíveis no PATH.
     */
    private function checkRequiredCommands(bool $skipGit, bool $skipAssets): bool
    {
        $required = ['php', 'composer'];

        if (! $skipGit) {
            $required[] = 'git';
        }

        if (! $skipAssets) {
            $required[] = 'npm';
        }

        foreach ($required as $cmd) {
            if (! $this->runProcess("command -v {$cmd}")->successful()) {
                $this->error("Erro: O comando '{$cmd}' não está instalado ou não está no PATH.");

                return false;
            }
        }

        return true;
    }

    /**
     * Verifica se há commits pendentes no branch remoto.
     */
    private function hasGitUpdates(): bool
    {
        if (! is_dir(base_path('.git'))) {
            return false;
        }

        try {
            if ($this->runProcess('git fetch origin')->failed()) {
                return false;
            }

            $branchResult = $this->runProcess('git rev-parse --abbrev-ref HEAD');
            $currentBranch = trim($branchResult->output());

            if ($branchResult->failed() || $currentBranch === '' || $currentBranch === 'HEAD') {
                return false;
            }

            $localResult = $this->runProcess('git rev-parse HEAD');
            $remoteResult = $this->runProcess("git rev-parse origin/{$currentBranch}");

            if ($localResult->failed() || $remoteResult->failed()) {
                return false;
            }

            return trim($localResult->output()) !== trim($remoteResult->output());
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Cria backup do banco SQLite antes da atualização, quando aplicável.
     */
    private function createPreUpdateBackup(): bool
    {
        if (config('database.default') !== 'sqlite') {
            return true;
        }

        $source = (string) config('database.connections.sqlite.database');
        if ($source === '' || $source === ':memory:' || ! file_exists($source)) {
            return true;
        }

        $this->info('Criando backup de segurança do banco SQLite...');
        if ($this->call('confeita:backup') !== self::SUCCESS) {
            $this->error('Falha ao criar backup pré-atualização. Atualização abortada.');

            return false;
        }

        return true;
    }

    /**
     * Executa uma etapa externa via Process, lançando exceção em caso de falha.
     */
    private function runShellStep(string $message, string $command): void
    {
        $this->info($message);
        $result = $this->runProcess($command);

        if ($result->failed()) {
            $details = trim($result->errorOutput() ?: $result->output());
            throw new RuntimeException("Falha em '{$command}'".($details !== '' ? ': '.$details : '.'));
        }
    }

    /**
     * Reinicia processos gerenciados pelo Supervisor quando instalado.
     */
    private function restartSupervisorIfPresent(): void
    {
        if (! $this->runProcess('command -v supervisorctl')->successful()) {
            return;
        }

        $this->info('Reiniciando processos em background (Supervisor)...');
        $result = $this->runProcess('sudo -n supervisorctl restart all');

        if ($result->failed()) {
            $this->warn('Não foi possível reiniciar o Supervisor automaticamente (requer sudo sem senha).');
            $this->warn('Rode manualmente se necessário: sudo supervisorctl restart all');
        }
    }

    private function runProcess(string $command): ProcessResult
    {
        return Process::path(base_path())->timeout(600)->run($command);
    }
}
