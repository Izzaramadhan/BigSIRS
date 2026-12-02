param(
    [string]$MySqlHost = $(if ($env:LEGACY_DB_HOST) { $env:LEGACY_DB_HOST } else { "127.0.0.1" }),
    [string]$Port = $(if ($env:LEGACY_DB_PORT) { $env:LEGACY_DB_PORT } else { "3307" }),
    [string]$AdminUser = "root",
    [string]$AdminPassword = $env:MYSQL_ROOT_PASSWORD,
    [string]$AppDatabase = $(if ($env:DB_DATABASE) { $env:DB_DATABASE } else { "bigsirs_dev" }),
    [string]$AppUser = $(if ($env:DB_USERNAME) { $env:DB_USERNAME } else { "bigsirs_user" }),
    [string]$AppPassword = $(if ($env:DB_PASSWORD) { $env:DB_PASSWORD } else { "change_app_password" }),
    [string]$LegacyDatabase = $(if ($env:LEGACY_DB_DATABASE) { $env:LEGACY_DB_DATABASE } else { "simrs_legacy" }),
    [string]$LegacyUser = $(if ($env:LEGACY_DB_USERNAME) { $env:LEGACY_DB_USERNAME } else { "bigsirs_legacy" }),
    [string]$LegacyPassword = $(if ($env:LEGACY_DB_PASSWORD) { $env:LEGACY_DB_PASSWORD } else { "change_legacy_password" }),
    [string]$BackupFile = (Join-Path (Split-Path -Parent $PSScriptRoot) "database\backup_db_simrs_masking-202609101406.sql"),
    [string]$MySqlBin = "mysql"
)

$ErrorActionPreference = "Stop"

if (-not (Test-Path $BackupFile)) {
    throw "File backup lokal tidak ditemukan: $BackupFile"
}

if ([string]::IsNullOrWhiteSpace($AdminPassword)) {
    throw "MYSQL_ROOT_PASSWORD wajib disediakan melalui environment variable atau parameter -AdminPassword."
}

$sqlSetup = @"
CREATE DATABASE IF NOT EXISTS ``$AppDatabase`` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE DATABASE IF NOT EXISTS ``$LegacyDatabase`` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

CREATE USER IF NOT EXISTS '$AppUser'@'localhost' IDENTIFIED BY '$AppPassword';
CREATE USER IF NOT EXISTS '$AppUser'@'127.0.0.1' IDENTIFIED BY '$AppPassword';
CREATE USER IF NOT EXISTS '$AppUser'@'%' IDENTIFIED BY '$AppPassword';
GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, INDEX, DROP, REFERENCES ON ``$AppDatabase``.* TO '$AppUser'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, INDEX, DROP, REFERENCES ON ``$AppDatabase``.* TO '$AppUser'@'127.0.0.1';
GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, INDEX, DROP, REFERENCES ON ``$AppDatabase``.* TO '$AppUser'@'%';

CREATE USER IF NOT EXISTS '$LegacyUser'@'localhost' IDENTIFIED BY '$LegacyPassword';
CREATE USER IF NOT EXISTS '$LegacyUser'@'127.0.0.1' IDENTIFIED BY '$LegacyPassword';
CREATE USER IF NOT EXISTS '$LegacyUser'@'%' IDENTIFIED BY '$LegacyPassword';
GRANT SELECT, INSERT, UPDATE, DELETE ON ``$LegacyDatabase``.* TO '$LegacyUser'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON ``$LegacyDatabase``.* TO '$LegacyUser'@'127.0.0.1';
GRANT SELECT, INSERT, UPDATE, DELETE ON ``$LegacyDatabase``.* TO '$LegacyUser'@'%';

FLUSH PRIVILEGES;
"@

Write-Host "Menyiapkan database dan akun hak minimum ($AppUser, $LegacyUser)..."
$sqlSetup | & $MySqlBin "--host=$MySqlHost" "--port=$Port" "--user=$AdminUser" "--password=$AdminPassword"
if ($LASTEXITCODE -ne 0) {
    throw "Gagal mengeksekusi setup database/user MySQL (exit code $LASTEXITCODE)."
}

Write-Host "Memulihkan backup lokal ter-masking ke $LegacyDatabase..."
Get-Content -Path $BackupFile -Raw | & $MySqlBin "--host=$MySqlHost" "--port=$Port" "--user=$AdminUser" "--password=$AdminPassword" $LegacyDatabase
if ($LASTEXITCODE -ne 0) {
    throw "Gagal memulihkan backup SQL lokal ke $LegacyDatabase (exit code $LASTEXITCODE)."
}

Write-Host "Selesai: backup lokal dipulihkan dan akun hak minimum aktif."
