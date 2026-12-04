<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;

#[Signature('db:backup
    {--path= : Folder for the dump (default: config database.backup.path)}
    {--keep= : How many dumps of this database to keep, oldest are deleted; 0 keeps all (default: config database.backup.keep)}')]
#[Description('Dump the application database to a timestamped .sql file with mysqldump, then prune old dumps.')]
class BackupDatabase extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $connection = config('database.default');
        $settings = config("database.connections.{$connection}");

        if (! in_array($settings['driver'] ?? null, ['mysql', 'mariadb'], true)) {
            $this->error("db:backup only supports MySQL/MariaDB, the [{$connection}] connection uses [{$settings['driver']}].");

            return self::FAILURE;
        }

        $folder = $this->option('path') ?: (config('database.backup.path') ?? storage_path('app/private/backups'));
        File::ensureDirectoryExists($folder);

        $file = $folder.DIRECTORY_SEPARATOR.sprintf('%s-%s.sql', $settings['database'], Carbon::now()->format('Ymd-His'));

        $this->info("Backing up [{$settings['database']}]...");

        $result = Process::timeout(1800)
            // Through the environment, so the password never shows in the process list.
            ->env(['MYSQL_PWD' => (string) $settings['password']])
            ->run($this->dumpCommand($settings, $file));

        if ($result->failed() || ! $this->isComplete($file)) {
            File::delete($file);
            $this->error('Backup failed: '.trim($result->errorOutput() ?: 'the dump file is incomplete.'));

            return self::FAILURE;
        }

        $this->info(sprintf('Saved %s (%s).', $file, $this->humanSize(File::size($file))));

        $this->prune($folder, $settings['database']);

        return self::SUCCESS;
    }

    /**
     * A consistent snapshot without locking the app (InnoDB), including the
     * binlog position when binary logging is on, so the dump can later be
     * rolled forward with mysqlbinlog to any moment after it.
     *
     * @param  array<string, mixed>  $settings
     * @return list<string>
     */
    private function dumpCommand(array $settings, string $file): array
    {
        $command = [
            config('database.backup.mysqldump') ?? 'mysqldump',
            '--host='.$settings['host'],
            '--port='.$settings['port'],
            '--user='.$settings['username'],
            '--single-transaction',
            '--quick',
            '--routines',
            '--triggers',
            '--no-tablespaces',
            '--default-character-set=utf8mb4',
            '--result-file='.$file,
        ];

        if ($settings['driver'] === 'mysql') {
            $command[] = '--set-gtid-purged=OFF';
        }

        if ($this->binaryLogEnabled()) {
            $command[] = '--source-data=2';
        }

        $command[] = $settings['database'];

        return $command;
    }

    private function binaryLogEnabled(): bool
    {
        return (int) (DB::selectOne('SELECT @@log_bin AS enabled')->enabled ?? 0) === 1;
    }

    /**
     * mysqldump writes "-- Dump completed" as its very last line; a file
     * without it was cut off.
     */
    private function isComplete(string $file): bool
    {
        if (! File::exists($file) || File::size($file) === 0) {
            return false;
        }

        $handle = fopen($file, 'r');

        if ($handle === false) {
            return false;
        }

        fseek($handle, -200, SEEK_END);
        $tail = (string) fread($handle, 200);
        fclose($handle);

        return str_contains($tail, '-- Dump completed');
    }

    /**
     * Keep only the newest dumps of this database in the folder.
     */
    private function prune(string $folder, string $database): void
    {
        $keep = (int) ($this->option('keep') ?? config('database.backup.keep') ?? 30);

        if ($keep <= 0) {
            return;
        }

        $old = collect(File::glob($folder.DIRECTORY_SEPARATOR.$database.'-*.sql'))
            ->sortDesc()
            ->slice($keep);

        $old->each(fn (string $path) => File::delete($path));

        if ($old->isNotEmpty()) {
            $this->line("Removed {$old->count()} old backup(s), keeping the newest {$keep}.");
        }
    }

    private function humanSize(int $bytes): string
    {
        return $bytes >= 1048576
            ? round($bytes / 1048576, 1).' MB'
            : round($bytes / 1024, 1).' KB';
    }
}
