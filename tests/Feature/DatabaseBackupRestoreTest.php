<?php

use App\Models\BakerySetting;
use App\Models\User;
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

    $existingBackups = glob(storage_path('app/backups/backup-confeita-*.sqlite')) ?: [];
    $tempDb = sys_get_temp_dir().'/confeita-page-backup-'.uniqid().'.sqlite';
    touch($tempDb);
    config()->set('database.connections.sqlite.database', $tempDb);
    DB::purge('sqlite');
    DB::reconnect('sqlite');
    DB::connection('sqlite')->statement('CREATE TABLE sample (id INTEGER PRIMARY KEY)');

    try {
        Livewire::test('pages::backup')
            ->call('downloadDatabaseBackup')
            ->assertFileDownloaded();
    } finally {
        @unlink($tempDb);
        $newBackups = array_diff(glob(storage_path('app/backups/backup-confeita-*.sqlite')) ?: [], $existingBackups);
        foreach ($newBackups as $file) {
            @unlink($file);
        }
    }
});
