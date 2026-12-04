# MediCore HIS — Production Operations & Disaster Recovery Runbook

## 1. Runtime Services & Process Supervision
MediCore requires three always-on processes alongside the PHP-FPM / Nginx web server:

1. **Laravel Scheduler (Cron / Windows Task Scheduler):**
   * **Linux Cron:** `* * * * * cd /var/www/medicore_backend && php artisan schedule:run >> /dev/null 2>&1`
   * **Scheduled Jobs Confirmed (`php artisan schedule:list`):**
     * `SendAppointmentRemindersJob` — Hourly (`0 * * * *`), sends idempotent 24-hour reminders.
     * `backup:run` — Daily at `02:00` (`0 2 * * *`), creates compressed DB + private attachments backup and replicates off-server.
     * `sanctum:prune-expired` — Daily at `03:00` (`0 3 * * *`), purges expired API tokens.
2. **Queue Worker (Supervisor / systemd):**
   * Command: `php artisan queue:work --queue=default --tries=3 --backoff=10,60,300 --sleep=3 --max-time=3600`
   * Handles async emails (`SendNotificationEmailJob`), CSV report exports (`GenerateReportCsvExportJob`), and scheduled reminders.
3. **Database & Private Storage:**
   * MySQL 8.0+ / MariaDB 10.6+ with InnoDB `utf8mb4_unicode_ci`.
   * Private attachments stored exclusively under `storage/app/private` (never symlinked to `public/`).

---

## 2. Monitoring & Alerting Checks
* **Liveness & Readiness Probe:** Poll `GET /api/v1/health` every 60 seconds; alert if HTTP status `!= 200` or database/cache check fails.
* **Failed Queue Jobs:** Monitor `GET /api/v1/admin/failed-jobs` (or `php artisan queue:failed`). Retry transient failures via `POST /api/v1/admin/failed-jobs/{uuid}/retry`.
* **Backup Verification Alert:** Monitor `audit_logs` for daily `system.backup.completed` entries and alert if absent for > 26 hours.
* **Break-Glass Security Audit:** Review `audit_logs` where `is_break_glass = true` daily via Admin dashboard.

---

## 3. Backup & Disaster Recovery Procedure
### Automated Backup
* Runs nightly at `02:00` via `php artisan backup:run`.
* Stores primary archive on `BACKUP_PRIMARY_DISK` (`storage/app/private/backups/medicore-backup-YYYY-MM-DD_HHMMSS.zip`) and replicates immediately to `BACKUP_OFFSITE_DISK` (S3 / off-server storage).
* Retains archives for `BACKUP_RETENTION_DAYS` (default `30` days).

### Restore Drill & Emergency Recovery
1. **Verify & Time Restore into Isolated Test Database:**
   ```bash
   php artisan backup:restore-verify --disk=offsite --target-db=medicore_restore_test