<?php

use Illuminate\Support\Facades\DB;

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
