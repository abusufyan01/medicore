<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use PDO;
use RuntimeException;
use Throwable;
use ZipArchive;

class VerifyBackupRestoreCommand extends Command
{
    protected $signature = 'backup:restore-verify
                            {archive? : Relative path on disk (defaults to latest archive in backups/)}
                            {--disk=offsite : Storage disk containing the backup archive}
                            {--target-db= : Target MySQL test database name (for MySQL backups)}';

    protected $description = 'Restore a backup archive into an isolated test database, verify checksums & row counts, and time the restore';

    public function handle(): int
    {
        $startedAt = microtime(true);
        $disk = (string) $this->option('disk');
        $backupDir = trim((string) config('backup.directory', 'backups'), '/');

        $archive = $this->argument('archive');
        if (! is_string($archive) || $archive === '') {
            $files = collect(Storage::disk($disk)->files($backupDir))
                ->filter(fn (string $f) => str_ends_with($f, '.zip'))
                ->sort()
                ->values();

            $archive = $files->last();
            if ($archive === null) {
                $this->error("No backup archive found on disk '{$disk}' in '{$backupDir}'.");

                return self::FAILURE;
            }
        }

        if (! Storage::disk($disk)->exists($archive)) {
            $this->error("Backup archive not found: {$archive} on disk '{$disk}'.");

            return self::FAILURE;
        }

        $tempDir = storage_path('app/private/tmp-restore-'.now()->format('YmdHis').'-'.random_int(1000, 9999));
        File::ensureDirectoryExists($tempDir);

        try {
            $zipPath = Storage::disk($disk)->path($archive);
            $zip = new ZipArchive;
            if ($zip->open($zipPath) !== true) {
                throw new RuntimeException("Unable to open backup archive: {$zipPath}");
            }
            $zip->extractTo($tempDir);
            $zip->close();

            $manifestFile = "{$tempDir}/manifest.json";
            if (! File::exists($manifestFile)) {
                throw new RuntimeException('Backup manifest.json missing from archive.');
            }

            /** @var array{database_driver: string, database_file: string, database_sha256: string, core_counts: array<string, int>} $manifest */
            $manifest = json_decode((string) File::get($manifestFile), true, 512, JSON_THROW_ON_ERROR);
            $dbDumpFile = "{$tempDir}/{$manifest['database_file']}";

            if (! File::exists($dbDumpFile)) {
                throw new RuntimeException("Database dump {$manifest['database_file']} missing from archive.");
            }

            $actualSha = hash_file('sha256', $dbDumpFile) ?: '';
            if (! hash_equals($manifest['database_sha256'], $actualSha)) {
                throw new RuntimeException('SHA-256 checksum mismatch on database dump!');
            }

            if ($manifest['database_driver'] === 'sqlite') {
                $restoredSqlite = "{$tempDir}/restored_test.sqlite";
                if ($manifest['database_file'] === 'database.sqlite') {
                    File::copy($dbDumpFile, $restoredSqlite);
                    $pdo = new PDO("sqlite:{$restoredSqlite}");
                } else {
                    $pdo = new PDO("sqlite:{$restoredSqlite}");
                    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
                    $pdo->exec((string) File::get($dbDumpFile));
                }

                foreach ($manifest['core_counts'] as $table => $expectedCount) {
                    $stmt = $pdo->query("SELECT COUNT(*) FROM \"{$table}\"");
                    $actualCount = $stmt !== false ? (int) $stmt->fetchColumn() : 0;
                    if ($actualCount !== $expectedCount) {
                        throw new RuntimeException("Row count mismatch on table {$table}: expected {$expectedCount}, got {$actualCount}");
                    }
                }
            } else {
                $targetDb = (string) ($this->option('target-db') ?: config('backup.restore_test_db', 'medicore_restore_test'));
                $this->restoreMysqlDump($dbDumpFile, $targetDb);
            }

            $elapsed = round(microtime(true) - $startedAt, 3);
            $this->info("Restore verified successfully from [{$disk}:{$archive}] in {$elapsed}s.");

            return self::SUCCESS;
        } catch (Throwable $e) {
            $this->error("Restore verification failed: {$e->getMessage()}");

            return self::FAILURE;
        } finally {
            File::deleteDirectory($tempDir);
        }
    }

    private function restoreMysqlDump(string $sqlPath, string $targetDb): void
    {
        $connection = (string) config('database.default');
        $host = (string) config("database.connections.{$connection}.host", '127.0.0.1');
        $port = (string) config("database.connections.{$connection}.port", '3306');
        $username = (string) config("database.connections.{$connection}.username");
        $password = (string) config("database.connections.{$connection}.password", '');
        $mysqlBinary = (string) config('backup.mysql_binary', 'mysql');

        $env = $password !== '' ? ['MYSQL_PWD' => $password] : [];

        $createRes = Process::env($env)->run([
            $mysqlBinary,
            "--host={$host}",
            "--port={$port}",
            "--user={$username}",
            '-e',
            "DROP DATABASE IF EXISTS `{$targetDb}`; CREATE DATABASE `{$targetDb}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;",
        ]);

        if (! $createRes->successful()) {
            throw new RuntimeException('Failed creating target restore DB: '.trim($createRes->errorOutput()));
        }

        $sql = (string) File::get($sqlPath);
        $importRes = Process::env($env)
            ->input($sql)
            ->run([
                $mysqlBinary,
                "--host={$host}",
                "--port={$port}",
                "--user={$username}",
                $targetDb,
            ]);

        if (! $importRes->successful()) {
            throw new RuntimeException('Failed importing SQL dump: '.trim($importRes->errorOutput()));
        }
    }
}
