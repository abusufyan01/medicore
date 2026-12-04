<?php

declare(strict_types=1);

$defaultMysqlDump = DIRECTORY_SEPARATOR === '\\' && file_exists('C:\\xampp\\mysql\\bin\\mysqldump.exe')
    ? 'C:\\xampp\\mysql\\bin\\mysqldump.exe'
    : 'mysqldump';

$defaultMysql = DIRECTORY_SEPARATOR === '\\' && file_exists('C:\\xampp\\mysql\\bin\\mysql.exe')
    ? 'C:\\xampp\\mysql\\bin\\mysql.exe'
    : 'mysql';

return [
    'primary_disk' => env('BACKUP_PRIMARY_DISK', 'local'),
    'offsite_disk' => env('BACKUP_OFFSITE_DISK', 'offsite'),
    'directory' => env('BACKUP_DIRECTORY', 'backups'),
    'retention_days' => (int) env('BACKUP_RETENTION_DAYS', 30),
    'mysqldump_binary' => env('MYSQLDUMP_BINARY', $defaultMysqlDump),
    'mysql_binary' => env('MYSQL_BINARY', $defaultMysql),
    'restore_test_db' => env('BACKUP_RESTORE_TEST_DB', 'medicore_restore_test'),
];
