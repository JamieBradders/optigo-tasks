<?php

use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Symfony\Component\Console\Output\BufferedOutput;

/*
 * Each test runs the command against an install of its own: a directory holding a real database file, as in the Docker image. New versions
 * of the app are imitated by adding migrations to the install.
 */
beforeEach(function () {
    $this->install = sys_get_temp_dir().'/optigo-tasks-install-'.Str::random(12);
    File::makeDirectory("{$this->install}/migrations", recursive: true);
    app('migrator')->path("{$this->install}/migrations");

    $this->usualConnection = DB::getDefaultConnection();
    config(['database.connections.install' => [
        ...config('database.connections.sqlite'),
        'database' => "{$this->install}/database.sqlite",
    ]]);
    DB::setDefaultConnection('install');
});

afterEach(function () {
    DB::purge('install');
    DB::setDefaultConnection($this->usualConnection);
    File::chmod($this->install, 0755);

    if (File::isDirectory("{$this->install}/storage/app")) {
        File::chmod("{$this->install}/storage/app", 0755);
    }

    File::deleteDirectory($this->install);
});

/**
 * Add a migration to the install, as a new version of the app would.
 */
function addMigration(string $name, string $up): void
{
    File::put(test()->install."/migrations/{$name}.php", <<<PHP
        <?php
        return new class extends Illuminate\Database\Migrations\Migration {
            public function up(): void { {$up} }
        };
        PHP);
}

function addTableMigration(string $table): void
{
    addMigration("2099_01_01_000000_create_{$table}_table", "Illuminate\Support\Facades\Schema::create('{$table}', fn (\$table) => \$table->id());");
}

function addFailingMigration(): void
{
    addMigration('2099_01_02_000000_fail', "throw new RuntimeException('The disk is on fire.');");
}

/**
 * Run an update that throws, and return what it printed. The output expectations of artisan() are not checked when a command throws.
 */
function outputOfFailedUpdate(): string
{
    $output = new BufferedOutput;

    expect(fn () => Artisan::call('app:update-database', outputBuffer: $output))->toThrow(RuntimeException::class, 'The disk is on fire.');

    return $output->fetch();
}

/**
 * @return list<string> The paths of the install's backups, oldest first.
 */
function backups(): array
{
    return File::glob(test()->install.'/backups/*');
}

function openBackup(string $path): PDO
{
    return new PDO("sqlite:{$path}");
}

test('a first start creates the database without a backup', function () {
    $this->artisan('app:update-database')->assertSuccessful();

    expect(Schema::hasTable('tasks'))->toBeTrue()
        ->and(backups())->toBeEmpty();
});

test('an update backs up the database before migrating it', function () {
    $this->artisan('app:update-database');
    User::factory()->create(['name' => 'Sam Taylor']);
    addTableMigration('milestones');
    $this->travelTo('2026-12-24 08:15:30');

    $this->artisan('app:update-database')->assertSuccessful();

    expect(Schema::hasTable('milestones'))->toBeTrue()
        ->and(backups())->toBe(["{$this->install}/backups/database-2026-12-24-081530.sqlite"]);
    $backup = openBackup(backups()[0]);
    expect($backup->query('PRAGMA integrity_check')->fetchColumn())->toBe('ok')
        ->and($backup->query('SELECT name FROM users')->fetchAll(PDO::FETCH_COLUMN))->toBe(['Sam Taylor'])
        ->and($backup->query("SELECT count(*) FROM sqlite_master WHERE name = 'milestones'")->fetchColumn())->toBe(0);
});

test('a backup includes changes that were not yet in the main database file when the app stopped', function () {
    $this->artisan('app:update-database');
    File::move("{$this->install}/database.sqlite", "{$this->install}/running.sqlite");
    DB::purge('install');
    $running = new PDO("sqlite:{$this->install}/running.sqlite");
    $running->exec('PRAGMA journal_mode = WAL');
    $running->exec("INSERT INTO users (name, email, password) VALUES ('Sam Taylor', 'sam@example.com', 'secret')");
    File::copy("{$this->install}/running.sqlite", "{$this->install}/database.sqlite");
    File::copy("{$this->install}/running.sqlite-wal", "{$this->install}/database.sqlite-wal");
    addTableMigration('milestones');

    $this->artisan('app:update-database')->assertSuccessful();

    expect(openBackup(backups()[0])->query('SELECT name FROM users')->fetchAll(PDO::FETCH_COLUMN))->toBe(['Sam Taylor']);
});

test('restarting the same version makes no more backups', function () {
    $this->artisan('app:update-database');
    addTableMigration('milestones');
    $this->artisan('app:update-database');
    $afterUpdate = backups();

    foreach (range(1, 4) as $restart) {
        $this->travel(1)->minutes();
        $this->artisan('app:update-database')->assertSuccessful();
    }

    expect($afterUpdate)->toHaveCount(1)
        ->and(backups())->toBe($afterUpdate);
});

test('only the three newest backups are kept', function () {
    $this->artisan('app:update-database');

    foreach (range(1, 5) as $day) {
        $this->travelTo("2026-12-0{$day} 09:00:00");
        addTableMigration("extra_{$day}");
        $this->artisan('app:update-database')->assertSuccessful();
    }

    expect(array_map(basename(...), backups()))->toBe([
        'database-2026-12-03-090000.sqlite',
        'database-2026-12-04-090000.sqlite',
        'database-2026-12-05-090000.sqlite',
    ]);
});

test('the backup just made is kept even when the others have later dates', function () {
    $this->artisan('app:update-database');

    foreach (['2030-01-01', '2030-01-02', '2030-01-03', '2026-12-24'] as $day) {
        $this->travelTo("{$day} 09:00:00");
        addTableMigration('extra_'.Str::of($day)->replace('-', '_'));
        $this->artisan('app:update-database')->assertSuccessful();
    }

    expect(array_map(basename(...), backups()))->toBe([
        'database-2026-12-24-090000.sqlite',
        'database-2030-01-02-090000.sqlite',
        'database-2030-01-03-090000.sqlite',
    ]);
});

test('copies people made themselves are neither counted nor deleted', function () {
    $this->artisan('app:update-database');
    File::makeDirectory("{$this->install}/backups");
    $ownCopies = array_map(fn (string $name): string => "{$this->install}/backups/{$name}.sqlite", ['database-a', 'database-b', 'database-c', 'database-d']);
    array_map(fn (string $path) => File::put($path, 'mine'), $ownCopies);
    addTableMigration('milestones');
    $this->travelTo('2026-12-24 08:15:30');

    $this->artisan('app:update-database')->assertSuccessful();

    expect(backups())->toBe(["{$this->install}/backups/database-2026-12-24-081530.sqlite", ...$ownCopies]);
});

test('retrying an update that keeps failing keeps the backup from before the first try', function () {
    $this->artisan('app:update-database');
    addTableMigration('milestones');
    addFailingMigration();
    $this->travelTo('2026-12-24 08:15:30');

    foreach (range(1, 5) as $try) {
        expect(fn () => $this->artisan('app:update-database')->run())->toThrow(RuntimeException::class, 'The disk is on fire.');
        $this->travel(1)->minutes();
    }

    expect(backups())->toBe(["{$this->install}/backups/database-2026-12-24-081530-unfinished-update.sqlite"])
        ->and(openBackup(backups()[0])->query("SELECT count(*) FROM sqlite_master WHERE name = 'milestones'")->fetchColumn())->toBe(0);
});

test('a failed update says how to go back', function () {
    $this->artisan('app:update-database');
    addFailingMigration();
    $this->travelTo('2026-12-24 08:15:30');

    expect(outputOfFailedUpdate())
        ->toContain("{$this->install}/backups/database-2026-12-24-081530-unfinished-update.sqlite")
        ->toContain("{$this->install}/database.sqlite-journal");
});

test('a first start that fails has no backup to go back to', function () {
    addFailingMigration();

    expect(outputOfFailedUpdate())->not->toContain('To go back')
        ->and(backups())->toBeEmpty();
});

test('a fixed version finishes a failed update, and the next update gets a backup of its own', function () {
    $this->artisan('app:update-database');
    addFailingMigration();
    $this->travelTo('2026-12-24 08:15:30');
    expect(fn () => $this->artisan('app:update-database')->run())->toThrow(RuntimeException::class);

    File::delete("{$this->install}/migrations/2099_01_02_000000_fail.php");
    addTableMigration('milestones');
    $this->travelTo('2026-12-25 10:00:00');
    $this->artisan('app:update-database')->assertSuccessful();
    addTableMigration('labels');
    $this->travelTo('2026-12-26 11:00:00');
    $this->artisan('app:update-database')->assertSuccessful();

    expect(array_map(basename(...), backups()))->toBe([
        'database-2026-12-24-081530.sqlite',
        'database-2026-12-26-110000.sqlite',
    ]);
});

test('going back to the old version and updating again later makes a new backup', function () {
    $this->artisan('app:update-database');
    addFailingMigration();
    $this->travelTo('2026-12-24 08:15:30');
    expect(fn () => $this->artisan('app:update-database')->run())->toThrow(RuntimeException::class);

    DB::purge('install');
    File::copy(backups()[0], "{$this->install}/database.sqlite");
    File::delete("{$this->install}/migrations/2099_01_02_000000_fail.php");
    $this->artisan('app:update-database')->assertSuccessful();
    User::factory()->create(['name' => 'Sam Taylor']);
    addTableMigration('milestones');
    $this->travelTo('2026-12-31 12:00:00');
    $this->artisan('app:update-database')->assertSuccessful();

    expect(backups())->toHaveCount(2)
        ->and(openBackup(backups()[1])->query('SELECT name FROM users')->fetchAll(PDO::FETCH_COLUMN))->toBe(['Sam Taylor']);
});

test('the database is not migrated when it cannot be backed up', function () {
    $this->artisan('app:update-database');
    addTableMigration('milestones');
    File::put("{$this->install}/backups", 'not a directory');

    expect(fn () => $this->artisan('app:update-database')->run())
        ->toThrow(RuntimeException::class, 'The database could not be backed up, so it has not been updated.');

    expect(Schema::hasTable('milestones'))->toBeFalse();
});

test('nothing starts when the data directory cannot be written to', function () {
    File::chmod($this->install, 0555);

    $this->artisan('app:update-database')
        ->expectsOutputToContain("{$this->install} cannot be written to")
        ->assertFailed();
    expect(File::exists("{$this->install}/database.sqlite"))->toBeFalse();
})->skip(fn (): bool => posix_geteuid() === 0, 'Root can write anywhere.');

test('nothing starts when an uploads directory cannot be written to', function (string $directory) {
    $this->app->useStoragePath("{$this->install}/storage");
    File::makeDirectory("{$this->install}/storage/app/private", recursive: true);
    File::chmod("{$this->install}/{$directory}", 0555);

    $this->artisan('app:update-database')
        ->expectsOutputToContain("{$this->install}/{$directory} cannot be written to")
        ->assertFailed();
    expect(File::exists("{$this->install}/database.sqlite"))->toBeFalse();
})->with(['storage/app', 'storage/app/private'])->skip(fn (): bool => posix_geteuid() === 0, 'Root can write anywhere.');

test('nothing starts when the database file cannot be written to', function () {
    $this->artisan('app:update-database');
    File::chmod("{$this->install}/database.sqlite", 0444);

    $this->artisan('app:update-database')
        ->expectsOutputToContain("{$this->install}/database.sqlite cannot be written to")
        ->assertFailed();
})->skip(fn (): bool => posix_geteuid() === 0, 'Root can write anywhere.');
