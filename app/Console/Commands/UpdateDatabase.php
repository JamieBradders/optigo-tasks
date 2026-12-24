<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Bring an install's SQLite database up to date when the app starts, keeping a backup from just before each update.
 *
 * A backup is named as unfinished until its update succeeds. A container whose update fails is usually restarted over and over, and may
 * have run some of the migrations by then, so an unfinished backup is kept rather than replaced by a newer one.
 */
#[Signature('app:update-database')]
#[Description('Back up the SQLite database, then run any new migrations')]
class UpdateDatabase extends Command
{
    private const int BACKUPS_KEPT = 3;

    private const string UNFINISHED = '-unfinished-update';

    public function handle(): int
    {
        $database = DB::connection()->getDatabaseName();

        foreach ($this->pathsToWriteTo($database) as $path) {
            if (! File::isWritable($path)) {
                $this->components->error("{$path} cannot be written to. Give user ".posix_geteuid().' permission to write to it, then start the app again.');

                return self::FAILURE;
            }
        }

        $backup = null;

        if ($this->hasData($database) && $this->hasNewMigrations()) {
            $backup = $this->unfinishedBackup($database) ?? $this->backUp($database);
        }

        try {
            $this->call('migrate', ['--force' => true]);
        } catch (Throwable $exception) {
            if ($backup !== null) {
                $this->components->error("The update failed. To go back, stop the app, delete {$database}-journal if it exists, replace {$database} with {$backup}, and start the previous version.");
            }

            throw $exception;
        }

        $this->markUpdateFinished($database);

        return self::SUCCESS;
    }

    /**
     * @return array<int, string>
     */
    private function pathsToWriteTo(string $database): array
    {
        return [
            dirname($database),
            storage_path('app'),
            ...array_filter([$database, storage_path('app/private')], File::exists(...)),
        ];
    }

    private function hasData(string $database): bool
    {
        return File::exists($database) && File::size($database) > 0;
    }

    private function hasNewMigrations(): bool
    {
        return $this->callSilently('migrate:status', ['--pending' => true]) !== self::SUCCESS;
    }

    /**
     * Copy the database, and return the copy's path. SQLite makes the copy, because changes may still be in a file beside the database.
     */
    private function backUp(string $database): string
    {
        $backup = $this->backupsDirectory($database).'/database-'.now()->format('Y-m-d-His').self::UNFINISHED.'.sqlite';
        $partialCopy = $this->backupsDirectory($database).'/partial-copy.tmp';

        try {
            File::ensureDirectoryExists(dirname($backup));
            File::delete($partialCopy);
            DB::statement('VACUUM INTO ?', [$partialCopy]);
            $this->flushToDisk($partialCopy);
            File::move($partialCopy, $backup);
        } catch (Throwable $exception) {
            throw new RuntimeException('The database could not be backed up, so it has not been updated. '.$exception->getMessage(), previous: $exception);
        }

        $this->components->info("Backed up the database to {$backup}");

        // The new backup is set aside first, because it is not the last by name if the clock was ever ahead.
        $olderBackups = array_diff($this->backups($database), [$backup]);
        File::delete(array_slice($olderBackups, 0, -(self::BACKUPS_KEPT - 1)));

        return $backup;
    }

    /**
     * Wait until the file is really on the disk, so that losing power during the update cannot leave a damaged backup.
     */
    private function flushToDisk(string $path): void
    {
        $file = fopen($path, 'r+');

        if ($file === false || ! fsync($file)) {
            throw new RuntimeException("{$path} could not be written to the disk.");
        }

        fclose($file);
    }

    private function unfinishedBackup(string $database): ?string
    {
        return array_find($this->backups($database), fn (string $path): bool => str_contains(basename($path), self::UNFINISHED));
    }

    private function markUpdateFinished(string $database): void
    {
        $backup = $this->unfinishedBackup($database);

        if ($backup !== null) {
            File::move($backup, Str::replaceLast(self::UNFINISHED, '', $backup));
        }
    }

    /**
     * Get the paths of the backups this command made, oldest first. People may keep copies of their own beside them.
     *
     * @return array<int, string>
     */
    private function backups(string $database): array
    {
        return array_values(array_filter(
            File::glob($this->backupsDirectory($database).'/database-*.sqlite'),
            fn (string $path): bool => Str::isMatch('/^database-\d{4}-\d{2}-\d{2}-\d{6}('.self::UNFINISHED.')?\.sqlite$/', basename($path)),
        ));
    }

    private function backupsDirectory(string $database): string
    {
        return dirname($database).'/backups';
    }
}
