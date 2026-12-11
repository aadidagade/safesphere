#!/usr/bin/env bash
# SafeSphere Recovery & Verification Script (Staging / Production Restore)
set -euo pipefail

if [[ $# -lt 1 ]]; then
  echo "Usage: $0 <backup_dir> [target_db_name] [target_storage_parent]"
  exit 1
fi

BACKUP_DIR="$1"
TARGET_DB="${2:-${DB_NAME:-safesphere_staging}}"
TARGET_STORAGE_PARENT="${3:-/var/lib/safesphere-staging}"
DB_HOST="${DB_HOST:-127.0.0.1}"
DB_PORT="${DB_PORT:-3306}"
DB_USER="${DB_USER:-root}"
DB_PASS="${DB_PASS:-}"

(cd "${BACKUP_DIR}" && sha256sum -c SHA256SUMS)

MYSQL_AUTH_ARGS=("-h" "${DB_HOST}" "-P" "${DB_PORT}" "-u" "${DB_USER}")
if [[ -n "${DB_PASS}" ]]; then
  MYSQL_AUTH_ARGS+=("-p${DB_PASS}")
fi

mysql "${MYSQL_AUTH_ARGS[@]}" -e "CREATE DATABASE IF NOT EXISTS \`${TARGET_DB}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
DB_FILE=$(find "${BACKUP_DIR}" -maxdepth 1 -name "db_*.sql.gz" | head -n 1)
gzip -dc "${DB_FILE}" | mysql "${MYSQL_AUTH_ARGS[@]}" "${TARGET_DB}"

mkdir -p "${TARGET_STORAGE_PARENT}"
tar -xzf "${BACKUP_DIR}/private_storage.tar.gz" -C "${TARGET_STORAGE_PARENT}"

echo "Restore completed into DB '${TARGET_DB}' and storage '${TARGET_STORAGE_PARENT}'."
