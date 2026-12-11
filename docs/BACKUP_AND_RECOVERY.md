# SafeSphere Backup and Recovery Runbook

## 1. Automated Backups
Backups capture two stateful components atomically:
1. **MySQL Database** (`mysqldump --single-transaction --routines --triggers`)
2. **Private File Storage** (`PRIVATE_STORAGE_DIR` archive)
3. **Integrity Manifest** (`SHA256SUMS` covering both archives)

### Linux (`deploy/scripts/backup.sh`)
Schedule daily via cron or systemd timer (e.g. `02:00 UTC`):
```bash
DB_NAME=safesphere_prod DB_USER=safesphere_backup DB_PASS="$BACKUP_PASS" \
PRIVATE_STORAGE_DIR=/var/lib/safesphere/private_storage \
BACKUP_ROOT=/var/backups/safesphere \
bash deploy/scripts/backup.sh
```
Old backups beyond `RETENTION_DAYS` (default 14) are pruned automatically.

### Windows (`deploy/scripts/backup.ps1`)
```powershell
powershell -ExecutionPolicy Bypass -File deploy/scripts/backup.ps1 -DbName safesphere
```

## 2. Restoration Procedure

### Linux (`deploy/scripts/restore.sh`)
```bash
bash deploy/scripts/restore.sh /var/backups/safesphere/20261211_020000Z safesphere_staging /var/lib/safesphere-staging
php backend/migrate.php
```

### Windows (`deploy/scripts/restore.ps1`)
```powershell
powershell -ExecutionPolicy Bypass -File deploy/scripts/restore.ps1 `
  -BackupDir "storage\backups\20261211_020000Z" `
  -TargetDbName safesphere_staging
```

## 3. Recovery Verification Checklist
1. Verify `SHA256SUMS` passes before importing SQL or extracting files.
2. Confirm row counts on core tables (`users`, `friendships`, `messages`, `safety_events`, `sos_requests`, `files`).
3. Run `php backend/migrate.php` against the restored database to verify schema compatibility.
4. Run `php backend/workers/analysis_worker.php --once`, `php backend/workers/notification_worker.php --once`, and `php backend/workers/maintenance.php`.
5. Confirm `GET /api/health.php` returns HTTP 200 against the restored database.
