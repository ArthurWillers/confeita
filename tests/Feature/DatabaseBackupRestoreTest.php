<?php

use App\Models\BakerySetting;
use App\Models\User;
use App\Services\BackupService;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

test('confeita:backup creates a valid sqlite file and confeita:restore recovers previous state', function () {
    $tempDb = sys_get_temp_dir().'/confeita-test-db-'.uniqid().'.sqlite';
    $backupFile = sys_get_temp_dir().'/confeita-test-backup-'.uniqid().'.sqlite';

    touch($tempDb);
    config()->set('database.connections.sqlite.database', $tempDb);
    DB::purge('sqlite');
    DB::reconnect('sqlite');

    DB::connection('sqlite')->statement('CREATE TABLE sample (id INTEGER PRIMARY KEY, name TEXT)');
    DB::connection('sqlite')->table('sample')->insert(['name' => 'Original']);

    $this->artisan('confeita:backup', ['--path' => $backupFile])
        ->assertSuccessful();

    expect(file_exists($backupFile))->toBeTrue()
        ->and(file_get_contents($backupFile, false, null, 0, 16))->toStartWith('SQLite format 3');

    // Altera o banco depois do backup
    DB::connection('sqlite')->table('sample')->where('id', 1)->update(['name' => 'Alterado']);
    expect(DB::connection('sqlite')->table('sample')->value('name'))->toBe('Alterado');

    // Restaura e confere que voltou para "Original"
    $this->artisan('confeita:restore', ['file' => $backupFile, '--force' => true])
        ->assertSuccessful();

    expect(DB::connection('sqlite')->table('sample')->value('name'))->toBe('Original');

    @unlink($tempDb);
    @unlink($backupFile);
});

test('backup page is accessible from menu with simple pt-BR guidance and no terminal jargon', function () {
    $user = User::factory()->create();
    BakerySetting::factory()->create();
    $this->actingAs($user);

    $this->get(route('more'))
        ->assertOk()
        ->assertSeeText('Backup');

    $this->get(route('backup.index'))
        ->assertOk()
        ->assertSeeText('Baixar backup completo')
        ->assertDontSeeText('terminal')
        ->assertDontSeeText('sail artisan');

    $this->get(route('data.index'))
        ->assertOk()
        ->assertDontSeeText('terminal')
        ->assertDontSeeText('sail artisan');

    $originalDb = config('database.connections.sqlite.database');
    $existingBackups = array_merge(
        glob(storage_path('app/backups/backup-confeita-*.sqlite')) ?: [],
        glob(storage_path('app/backups/backup-confeita-*.zip')) ?: [],
    );
    $tempDb = sys_get_temp_dir().'/confeita-page-backup-'.uniqid().'.sqlite';
    touch($tempDb);
    config()->set('database.connections.sqlite.database', $tempDb);
    DB::purge('sqlite');
    DB::reconnect('sqlite');
    DB::connection('sqlite')->statement('CREATE TABLE sample (id INTEGER PRIMARY KEY)');

    try {
        Livewire::test('pages::backup')
            ->call('downloadDatabaseBackup')
            ->assertFileDownloaded()
            ->assertSeeText('Último backup salvo:');
    } finally {
        config()->set('database.connections.sqlite.database', $originalDb);
        DB::purge('sqlite');
        DB::reconnect('sqlite');
        @unlink($tempDb);
        $currentBackups = array_merge(
            glob(storage_path('app/backups/backup-confeita-*.sqlite')) ?: [],
            glob(storage_path('app/backups/backup-confeita-*.zip')) ?: [],
        );
        $newBackups = array_diff($currentBackups, $existingBackups);
        foreach ($newBackups as $file) {
            @unlink($file);
        }
    }
});

test('full zip backup includes sqlite database and storage photos and restores both into a clean target', function () {
    $originalDb = config('database.connections.sqlite.database');
    $tmpRoot = sys_get_temp_dir().'/confeita-zip-test-'.uniqid();
    mkdir($tmpRoot.'/storage-src/products', 0755, true);
    mkdir($tmpRoot.'/storage-dst', 0755, true);
    mkdir($tmpRoot.'/safety', 0755, true);

    $sourceDb = $tmpRoot.'/source.sqlite';
    $cleanDb = $tmpRoot.'/clean.sqlite';
    $zipPath = $tmpRoot.'/backup.zip';

    try {
        touch($sourceDb);
        config()->set('database.connections.sqlite.database', $sourceDb);
        DB::purge('sqlite');
        DB::reconnect('sqlite');

        DB::connection('sqlite')->statement('CREATE TABLE items (id INTEGER PRIMARY KEY, title TEXT)');
        DB::connection('sqlite')->table('items')->insert(['title' => 'Bolo de Morango']);

        file_put_contents($tmpRoot.'/storage-src/products/bolo.jpg', 'FAKE-JPG-DATA');
        file_put_contents($tmpRoot.'/storage-src/logo.png', 'FAKE-PNG-DATA');

        $service = app(BackupService::class);
        $service->createFullZipBackup($zipPath, $tmpRoot.'/storage-src');

        expect(is_file($zipPath))->toBeTrue();

        $zip = new ZipArchive;
        expect($zip->open($zipPath))->toBeTrue();
        expect($zip->locateName('database.sqlite'))->not->toBeFalse()
            ->and($zip->locateName('manifest.json'))->not->toBeFalse()
            ->and($zip->locateName('storage/products/bolo.jpg'))->not->toBeFalse()
            ->and($zip->locateName('storage/logo.png'))->not->toBeFalse();
        $zip->close();

        // Troca para base limpa e pasta de fotos vazia
        touch($cleanDb);
        config()->set('database.connections.sqlite.database', $cleanDb);
        DB::purge('sqlite');
        DB::reconnect('sqlite');

        $result = $service->restoreFromFile($zipPath, $tmpRoot.'/storage-dst', $tmpRoot.'/safety');

        expect($result['restored_files'])->toBe(2)
            ->and($result['safety_path'])->not->toBeNull()
            ->and(is_file((string) $result['safety_path']))->toBeTrue()
            ->and(DB::connection('sqlite')->table('items')->value('title'))->toBe('Bolo de Morango')
            ->and(file_get_contents($tmpRoot.'/storage-dst/products/bolo.jpg'))->toBe('FAKE-JPG-DATA')
            ->and(file_get_contents($tmpRoot.'/storage-dst/logo.png'))->toBe('FAKE-PNG-DATA');
    } finally {
        config()->set('database.connections.sqlite.database', $originalDb);
        DB::purge('sqlite');
        DB::reconnect('sqlite');
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($tmpRoot, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($iterator as $item) {
            $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
        }
        @rmdir($tmpRoot);
    }
});

test('backup retention keeps only the 14 newest files and daily backup is scheduled', function () {
    $dir = sys_get_temp_dir().'/confeita-prune-'.uniqid();
    mkdir($dir, 0755, true);

    try {
        for ($i = 1; $i <= 18; $i++) {
            $file = sprintf('%s/confeita-2026-12-%02d-030000.zip', $dir, $i);
            file_put_contents($file, 'zip');
            touch($file, time() - (20 - $i) * 3600);
        }

        $removed = app(BackupService::class)->pruneBackups(14, $dir);

        expect($removed)->toBe(4)
            ->and(count(glob($dir.'/confeita-*.zip') ?: []))->toBe(14);
    } finally {
        foreach (glob($dir.'/*') ?: [] as $f) {
            @unlink($f);
        }
        @rmdir($dir);
    }

    $events = collect(app(Schedule::class)->events())
        ->map(fn ($event): string => (string) $event->command);

    expect($events->contains(fn (string $cmd): bool => str_contains($cmd, 'confeita:backup --zip --keep=14')))->toBeTrue();
});

test('backup page rejects invalid files and wrong confirmation on restore', function () {
    $user = User::factory()->create();
    BakerySetting::factory()->create();
    $this->actingAs($user);

    $fakeInvalid = UploadedFile::fake()->createWithContent('nao-e-backup.sqlite', 'texto qualquer');

    Livewire::test('pages::backup')
        ->set('restoreFile', $fakeInvalid)
        ->set('restoreConfirmation', 'errado')
        ->call('restoreDatabaseBackup')
        ->assertHasErrors(['restoreConfirmation']);

    Livewire::test('pages::backup')
        ->set('restoreFile', $fakeInvalid)
        ->set('restoreConfirmation', 'RESTAURAR')
        ->call('restoreDatabaseBackup')
        ->assertHasErrors(['restoreFile']);
});

test('backup page restores valid backup file and creates automatic safety copy', function () {
    $user = User::factory()->create();
    BakerySetting::factory()->create();
    $this->actingAs($user);

    $originalDb = config('database.connections.sqlite.database');
    $existingSafety = glob(storage_path('app/backups/antes-restauracao-*.sqlite')) ?: [];
    $tempDb = sys_get_temp_dir().'/confeita-ui-restore-db-'.uniqid().'.sqlite';
    $backupSnapshot = sys_get_temp_dir().'/confeita-ui-restore-snap-'.uniqid().'.sqlite';

    touch($tempDb);
    config()->set('database.connections.sqlite.database', $tempDb);
    DB::purge('sqlite');
    DB::reconnect('sqlite');

    DB::connection('sqlite')->statement('CREATE TABLE sample (id INTEGER PRIMARY KEY, name TEXT)');
    DB::connection('sqlite')->table('sample')->insert(['name' => 'Estado Original']);

    app(BackupService::class)->createSqliteBackup($backupSnapshot);
    DB::connection('sqlite')->table('sample')->where('id', 1)->update(['name' => 'Estado Alterado']);

    try {
        $uploaded = UploadedFile::fake()->createWithContent(
            'backup.sqlite',
            (string) file_get_contents($backupSnapshot),
        );

        Livewire::test('pages::backup')
            ->set('restoreFile', $uploaded)
            ->set('restoreConfirmation', 'RESTAURAR')
            ->call('restoreDatabaseBackup')
            ->assertHasNoErrors()
            ->assertSeeText('Backup restaurado com sucesso');

        expect(DB::connection('sqlite')->table('sample')->value('name'))->toBe('Estado Original');

        $newSafety = array_values(array_diff(
            glob(storage_path('app/backups/antes-restauracao-*.sqlite')) ?: [],
            $existingSafety,
        ));
        expect($newSafety)->toHaveCount(1);
    } finally {
        config()->set('database.connections.sqlite.database', $originalDb);
        DB::purge('sqlite');
        DB::reconnect('sqlite');
        @unlink($tempDb);
        @unlink($backupSnapshot);
        $newSafety = array_diff(
            glob(storage_path('app/backups/antes-restauracao-*.sqlite')) ?: [],
            $existingSafety,
        );
        foreach ($newSafety as $file) {
            @unlink($file);
        }
    }
});
