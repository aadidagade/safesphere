#!/usr/bin/env bash
# SafeSphere Automated Backup Script (MySQL + private_storage + SHA-256 checksums)
set -euo pipefail

BACKUP_ROOT="${BACKUP_ROOT:-/var/backups/safesphere}"
DB_HOST="${DB_HOST:-127.0.0.1}"
DB_PORT="${DB_PORT:-3306}"
DB_NAME="${DB_NAME:-safesphere}"
DB_USER="${DB_USER:-root}"
DB_PASS="${DB_PASS:-}"
PRIVATE_STORAGE_DIR="${PRIVATE_STORAGE_DIR:-/var/lib/safesphere/private_storage}"
RETENTION_DAYS="${RETENTION_DAYS:-14}"

STAMP="$(date -u +%Y%m%d_%H%M%SZ)"
TARGET_DIR="${BACKUP_ROOT}/${STAMP}"
mkdir -p "${TARGET_DIR}"

MYSQL_AUTH_ARGS=("-h" "${DB_HOST}" "-P" "${DB_PORT}" "-u" "${DB_USER}")
if [[ -n "${DB_PASS}" ]]; then
  MYSQL_AUTH_ARGS+=("-p${DB_PASS}")
fi

mysqldump "${MYSQL_AUTH_ARGS[@]}" --single-transaction --routines --triggers "${DB_NAME}" | gzip > "${TARGET_DIR}/db_${DB_NAME}.sql.gz"
tar -czf "${TARGET_DIR}/private_storage.tar.gz" -C "$(dirname "${PRIVATE_STORAGE_DIR}")" "$(basename "${PRIVATE_STORAGE_DIR}")"

(cd "${TARGET_DIR}" && sha256sum "db_${DB_NAME}.sql.gz" "private_storage.tar.gz" > SHA256SUMS)
find "${BACKUP_ROOT}" -mindepth 1 -maxdepth 1 -type d -mtime +"${RETENTION_DAYS}" -exec rm -rf {} +

echo "Backup completed: ${TARGET_DIR}"
