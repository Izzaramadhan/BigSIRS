#!/bin/sh
set -eu

# Bootstrap BigSirs application & masked local legacy databases with least-privilege accounts.
# Never grants SUPER, FILE, PROCESS, GRANT OPTION, or global (*.*) privileges to application users.

APP_DB="${MYSQL_DATABASE:-bigsirs_dev}"
APP_USER="${MYSQL_USER:-bigsirs_user}"
APP_PASS="${MYSQL_PASSWORD:-change_app_password}"

LEGACY_DB="${LEGACY_DB_DATABASE:-simrs_legacy}"
LEGACY_USER="${LEGACY_DB_USERNAME:-bigsirs_legacy}"
LEGACY_PASS="${LEGACY_DB_PASSWORD:-change_legacy_password}"

BACKUP_FILE="/database/backup_db_simrs_masking-202609101406.sql"
if [ ! -f "$BACKUP_FILE" ] && [ -f "/backups/backup_db_simrs_masking-202609101406.sql" ]; then
    BACKUP_FILE="/backups/backup_db_simrs_masking-202609101406.sql"
fi

mysql -uroot -p"${MYSQL_ROOT_PASSWORD}" <<-EOSQL
    CREATE DATABASE IF NOT EXISTS \`${APP_DB}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
    CREATE DATABASE IF NOT EXISTS \`${LEGACY_DB}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

    CREATE USER IF NOT EXISTS '${APP_USER}'@'%' IDENTIFIED BY '${APP_PASS}';
    GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, INDEX, DROP, REFERENCES
        ON \`${APP_DB}\`.* TO '${APP_USER}'@'%';

    CREATE USER IF NOT EXISTS '${LEGACY_USER}'@'%' IDENTIFIED BY '${LEGACY_PASS}';
    GRANT SELECT, INSERT, UPDATE, DELETE
        ON \`${LEGACY_DB}\`.* TO '${LEGACY_USER}'@'%';

    FLUSH PRIVILEGES;
EOSQL

if [ -f "$BACKUP_FILE" ]; then
    TABLE_COUNT=$(mysql -N -uroot -p"${MYSQL_ROOT_PASSWORD}" -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='${LEGACY_DB}';")
    if [ "${TABLE_COUNT:-0}" -eq 0 ]; then
        echo "Restoring local masked SIMRS backup into ${LEGACY_DB}..."
        mysql -uroot -p"${MYSQL_ROOT_PASSWORD}" "${LEGACY_DB}" < "$BACKUP_FILE"
        echo "Local masked SIMRS backup restored into ${LEGACY_DB}."
    fi
fi
