#!/usr/bin/env sh
set -eu

SCRIPT_DIR=$(CDPATH= cd -- "$(dirname -- "$0")" && pwd)
ROOT_DIR=$(dirname "$SCRIPT_DIR")

MYSQL_HOST="${LEGACY_DB_HOST-127.0.0.1}"
MYSQL_PORT="${LEGACY_DB_PORT-3307}"
ADMIN_USER="${MYSQL_ADMIN_USER:-root}"

APP_DB="${DB_DATABASE:-bigsirs_dev}"
APP_USER="${DB_USERNAME:-bigsirs_user}"
APP_PASS="${DB_PASSWORD:-change_app_password}"

LEGACY_DB="${LEGACY_DB_DATABASE:-simrs_legacy}"
LEGACY_USER="${LEGACY_DB_USERNAME:-bigsirs_legacy}"
LEGACY_PASS="${LEGACY_DB_PASSWORD:-change_legacy_password}"

VALIDATE_ONLY=0
BACKUP_FILE=""

for arg in "$@"; do
    case "$arg" in
        --validate-only)
            VALIDATE_ONLY=1
            ;;
        *)
            if [ -z "$BACKUP_FILE" ]; then
                BACKUP_FILE="$arg"
            fi
            ;;
    esac
done

BACKUP_FILE="${BACKUP_FILE:-$ROOT_DIR/database/backup_db_simrs_masking-202609101406.sql}"

validate_local_host() {
    raw_host="$1"
    nl=$(printf '\n_')
    nl="${nl%_}"
    cr=$(printf '\r')
    tab=$(printf '\t')
    case "$raw_host" in
        *"$nl"*|*"$cr"*)
            echo "Refusing non-local MySQL host (allowed: 127.0.0.1, localhost, ::1): $raw_host" >&2
            exit 1
            ;;
    esac

    normalized_host="$raw_host"
    while [ -n "$normalized_host" ]; do
        case "$normalized_host" in
            " "*|"$tab"*) normalized_host="${normalized_host#?}" ;;
            *" "|*"$tab") normalized_host="${normalized_host%?}" ;;
            *) break ;;
        esac
    done

    case "$normalized_host" in
        \[*\])
            normalized_host="${normalized_host#?}"
            normalized_host="${normalized_host%?}"
            while [ -n "$normalized_host" ]; do
                case "$normalized_host" in
                    " "*|"$tab"*) normalized_host="${normalized_host#?}" ;;
                    *" "|*"$tab") normalized_host="${normalized_host%?}" ;;
                    *) break ;;
                esac
            done
            ;;
    esac

    case "$normalized_host" in
        127.0.0.1)
            MYSQL_HOST="127.0.0.1"
            ;;
        [Ll][Oo][Cc][Aa][Ll][Hh][Oo][Ss][Tt])
            MYSQL_HOST="localhost"
            ;;
        ::1)
            MYSQL_HOST="::1"
            ;;
        *)
            echo "Refusing non-local MySQL host (allowed: 127.0.0.1, localhost, ::1): $raw_host" >&2
            exit 1
            ;;
    esac
}

validate_port() {
    case "$1" in
        ""|*[!0-9]*)
            echo "Invalid MySQL port: $1" >&2
            exit 1
            ;;
    esac
    if [ "${#1}" -gt 5 ] || [ "$1" -lt 1 ] || [ "$1" -gt 65535 ]; then
        echo "Invalid MySQL port: $1" >&2
        exit 1
    fi
}

validate_identifier() {
    case "$1" in
        ""|*[!a-zA-Z0-9_]*)
            echo "Invalid SQL identifier: $1" >&2
            exit 1
            ;;
    esac
}

validate_local_host "$MYSQL_HOST"
validate_port "$MYSQL_PORT"
validate_identifier "$APP_DB"
validate_identifier "$APP_USER"
validate_identifier "$LEGACY_DB"
validate_identifier "$LEGACY_USER"

case "$APP_DB" in
    mysql|information_schema|performance_schema|sys)
        echo "Refusing system schema as APP_DB: $APP_DB" >&2
        exit 1
        ;;
esac

if [ "$LEGACY_DB" = "$APP_DB" ]; then
    echo "Refusing restore target matching application database: $LEGACY_DB" >&2
    exit 1
fi

case "$LEGACY_DB" in
    simrs_legacy|simrs_legacy_test|simrs_legacy_restored)
        ;;
    *)
        echo "Refusing restore target outside allowed local legacy databases (simrs_legacy, simrs_legacy_test, simrs_legacy_restored): $LEGACY_DB" >&2
        exit 1
        ;;
esac

if [ ! -f "$BACKUP_FILE" ]; then
    echo "Backup file not found: $BACKUP_FILE" >&2
    exit 1
fi

if [ "$VALIDATE_ONLY" -eq 1 ]; then
    echo "Restore target validated: ${LEGACY_DB} on ${MYSQL_HOST}:${MYSQL_PORT}"
    exit 0
fi

ADMIN_PASSWORD="${MYSQL_ROOT_PASSWORD:?MYSQL_ROOT_PASSWORD is required}"

mysql --host="$MYSQL_HOST" --port="$MYSQL_PORT" --user="$ADMIN_USER" --password="$ADMIN_PASSWORD" <<-EOSQL
CREATE DATABASE IF NOT EXISTS \`${APP_DB}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE DATABASE IF NOT EXISTS \`${LEGACY_DB}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

CREATE USER IF NOT EXISTS '${APP_USER}'@'localhost' IDENTIFIED BY '${APP_PASS}';
CREATE USER IF NOT EXISTS '${APP_USER}'@'127.0.0.1' IDENTIFIED BY '${APP_PASS}';
CREATE USER IF NOT EXISTS '${APP_USER}'@'%' IDENTIFIED BY '${APP_PASS}';
GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, INDEX, DROP, REFERENCES ON \`${APP_DB}\`.* TO '${APP_USER}'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, INDEX, DROP, REFERENCES ON \`${APP_DB}\`.* TO '${APP_USER}'@'127.0.0.1';
GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, INDEX, DROP, REFERENCES ON \`${APP_DB}\`.* TO '${APP_USER}'@'%';

CREATE USER IF NOT EXISTS '${LEGACY_USER}'@'localhost' IDENTIFIED BY '${LEGACY_PASS}';
CREATE USER IF NOT EXISTS '${LEGACY_USER}'@'127.0.0.1' IDENTIFIED BY '${LEGACY_PASS}';
CREATE USER IF NOT EXISTS '${LEGACY_USER}'@'%' IDENTIFIED BY '${LEGACY_PASS}';
GRANT SELECT, INSERT, UPDATE, DELETE ON \`${LEGACY_DB}\`.* TO '${LEGACY_USER}'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON \`${LEGACY_DB}\`.* TO '${LEGACY_USER}'@'127.0.0.1';
GRANT SELECT, INSERT, UPDATE, DELETE ON \`${LEGACY_DB}\`.* TO '${LEGACY_USER}'@'%';

FLUSH PRIVILEGES;
EOSQL

mysql --host="$MYSQL_HOST" --port="$MYSQL_PORT" --user="$ADMIN_USER" --password="$ADMIN_PASSWORD" "$LEGACY_DB" < "$BACKUP_FILE"
echo "Local backup restored to ${LEGACY_DB} and least-privilege accounts provisioned."
