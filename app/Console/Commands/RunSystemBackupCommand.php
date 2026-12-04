<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Shared\Audit\AuditLog;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;
use ZipArchive;

class RunSystemBackupCommand extends Command
{
    protected $signature = 'backup:run {--skip-offsite : Skip copying archive to the off-server disk}';

    protected $description = 'Create a compressed database + private medical-records backup and replicate it off-server';

    public function handle(): int
    {
        $startedAt = microtime(true);
        $timestamp = now()->format('Y-m-d_His');
        $archiveName = "medicore-backup-{$timestamp}.zip";

        $primaryDisk = (string) config('backup.primary_disk', 'local');
        $offsiteDisk = (string) config('backup.offsite_disk', 'offsite');
        $backupDir = trim((string) config('backup.directory', 'backups'), '/');
        $retentionDays = max(1, (int) config('backup.retention_days', 30));

        $tempDir = storage_path("app/private/tmp-backup-{$timestamp}");
        File::ensureDirectoryExists($tempDir);

        try {
            $connection = (string) config('database.default');
            $driver = (string) config("database.connections.{$connection}.driver");
            $dbDumpFilename = $driver === 'sqlite' ? 'database.sqlite' : 'database.sql';
            $dbDumpPath = "{$tempDir}/{$dbDumpFilename}";

            if ($driver === 'sqlite') {
                $sqlitePath = (string) config("database.connections.{$connection}.database");
                if ($sqlitePath === ':memory:' || ! File::exists($sqlitePath)) {
                    // Export SQLite schema & data as SQL statements for :memory: test runs
                    $dbDumpFilename = 'database.sql';
                    $dbDumpPath = "{$tempDir}/database.sql";
                    $this->dumpViaPdoSql($dbDumpPath);
                } else {
                    File::copy($sqlitePath, $dbDumpPath);
                }
            } else {
                $this->dumpMysqlDatabase($connection, $dbDumpPath);
            }

            $dbChecksum = hash_file('sha256', $dbDumpPath) ?: '';

            $manifest = [
                'app' => config('app.name', 'MediCore'),
                'created_at' => now()->toIso8601String(),
                'database_driver' => $driver,
                'database_file' => $dbDumpFilename,
                'database_sha256' => $dbChecksum,
                'core_counts' => [
                    'users' => Schema::hasTable('users') ? DB::table('users')->count() : 0,
                    'patients' => Schema::hasTable('patients') ? DB::table('patients')->count() : 0,
                    'appointments' => Schema::hasTable('appointments') ? DB::table('appointments')->count() : 0,
                    'consultations' => Schema::hasTable('consultations') ? DB::table('consultations')->count() : 0,
                    'admissions' => Schema::hasTable('admissions') ? DB::table('admissions')->count() : 0,
                    'invoices' => Schema::hasTable('invoices') ? DB::table('invoices')->count() : 0,
                ],
            ];

            $manifestPath = "{$tempDir}/manifest.json";
            File::put($manifestPath, (string) json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

            // Package database dump, manifest, and private medical-record attachments into ZIP
            Storage::disk($primaryDisk)->makeDirectory($backupDir);
            $primaryRelativePath = "{$backupDir}/{$archiveName}";
            $primaryAbsolutePath = Storage::disk($primaryDisk)->path($primaryRelativePath);

            $zip = new ZipArchive;
            if ($zip->open($primaryAbsolutePath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException("Cannot create backup zip archive at {$primaryAbsolutePath}");
            }

            $zip->addFile($dbDumpPath, $dbDumpFilename);
            $zip->addFile($manifestPath, 'manifest.json');

            $privateAttachmentsDir = storage_path('app/private/medical-records');
            if (File::isDirectory($privateAttachmentsDir)) {
                foreach (File::allFiles($privateAttachmentsDir) as $file) {
                    $zip->addFile($file->getRealPath(), 'private/medical-records/'.$file->getRelativePathname());
                }

            }

            $zip->close();

            // Replicate archive to off-server disk
            $offsiteReplicated = false;
            if (! (bool) $this->option('skip-offsite')) {
                $stream = Storage::disk($primaryDisk)->readStream($primaryRelativePath);
                if ($stream === null) {
                    throw new RuntimeException("Failed reading primary backup stream for offsite upload: {$primaryRelativePath}");
                }
                Storage::disk($offsiteDisk)->put("{$backupDir}/{$archiveName}", $stream);
                if (is_resource($stream)) {
                    fclose($stream);
                }
                $offsiteReplicated = true;
            }

            // Prune expired backups on primary & offsite disks
            $this->pruneOldBackups($primaryDisk, $backupDir, $retentionDays);
            if ($offsiteReplicated) {
                $this->pruneOldBackups($offsiteDisk, $backupDir, $retentionDays);
            }

            $elapsed = round(microtime(true) - $startedAt, 3);

            if (Schema::hasTable('audit_logs')) {
                AuditLog::create([
                    'event' => 'system.backup.completed',
                    'auditable_type' => 'system',
                    'auditable_id' => 0,
                    'new_values' => [
                        'archive' => $archiveName,
                        'primary_disk' => $primaryDisk,
                        'offsite_disk' => $offsiteReplicated ? $offsiteDisk : null,
                        'elapsed_seconds' => $elapsed,
                    ],
                ]);
            }

            $this->info("Backup completed: {$primaryRelativePath} (offsite: ".($offsiteReplicated ? 'yes' : 'skipped').", {$elapsed}s)");

            return self::SUCCESS;
        } catch (Throwable $e) {
            Log::critical('MediCore daily backup failed', [
                'error' => $e->getMessage(),
            ]);
            $this->error("Backup failed: {$e->getMessage()}");

            return self::FAILURE;
        } finally {
            File::deleteDirectory($tempDir);
        }
    }

    private function dumpMysqlDatabase(string $connection, string $outputPath): void
    {
        $host = (string) config("database.connections.{$connection}.host", '127.0.0.1');
        $port = (string) config("database.connections.{$connection}.port", '3306');
        $database = (string) config("database.connections.{$connection}.database");
        $username = (string) config("database.connections.{$connection}.username");
        $password = (string) config("database.connections.{$connection}.password", '');
        $binary = (string) config('backup.mysqldump_binary', 'mysqldump');

        $command = [
            $binary,
            "--host={$host}",
            "--port={$port}",
            "--user={$username}",
            '--single-transaction',
            '--routines',
            '--triggers',
            $database,
        ];

        $env = $password !== '' ? ['MYSQL_PWD' => $password] : [];
        $result = Process::env($env)->run($command);

        if (! $result->successful()) {
            throw new RuntimeException('mysqldump failed: '.trim($result->errorOutput()));
        }

        File::put($outputPath, $result->output());
    }

    private function dumpViaPdoSql(string $outputPath): void
    {
        $tables = DB::select("SELECT name, sql FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%'");
        $lines = ['PRAGMA foreign_keys=OFF;', 'BEGIN TRANSACTION;'];

        foreach ($tables as $table) {
            $lines[] = $table->sql.';';
            $rows = DB::table($table->name)->get();
            foreach ($rows as $row) {
                $arr = (array) $row;
                $cols = implode(', ', array_map(static fn (string $c): string => '"'.str_replace('"', '""', $c).'"', array_keys($arr)));
                $vals = implode(', ', array_map(static function ($v): string {
                    if ($v === null) {
                        return 'NULL';
                    }
                    if (is_int($v) || is_float($v)) {
                        return (string) $v;
                    }

                    return "'".str_replace("'", "''", (string) $v)."'";
                }, array_values($arr)));
                $lines[] = "INSERT INTO \"{$table->name}\" ({$cols}) VALUES ({$vals});";
            }
        }

        $lines[] = 'COMMIT;';
        File::put($outputPath, implode("\n", $lines)."\n");
    }

    private function pruneOldBackups(string $disk, string $directory, int $retentionDays): void
    {
        $cutoff = now()->subDays($retentionDays)->getTimestamp();
        foreach (Storage::disk($disk)->files($directory) as $file) {
            if (Storage::disk($disk)->lastModified($file) < $cutoff) {
                Storage::disk($disk)->delete($file);
            }
        }
    }
}
