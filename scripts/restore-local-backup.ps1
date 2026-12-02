param(
    [string]$MySqlHost = $(if (Test-Path Env:LEGACY_DB_HOST) { $env:LEGACY_DB_HOST } else { "127.0.0.1" }),
    [string]$Port = $(if (Test-Path Env:LEGACY_DB_PORT) { $env:LEGACY_DB_PORT } else { "3307" }),
    [string]$AdminUser = "root",
    [string]$AdminPassword = $env:MYSQL_ROOT_PASSWORD,
    [string]$AppDatabase = $(if ($env:DB_DATABASE) { $env:DB_DATABASE } else { "bigsirs_dev" }),
    [string]$AppUser = $(if ($env:DB_USERNAME) { $env:DB_USERNAME } else { "bigsirs_user" }),
    [string]$AppPassword = $(if ($env:DB_PASSWORD) { $env:DB_PASSWORD } else { "change_app_password" }),
    [string]$LegacyDatabase = $(if ($env:LEGACY_DB_DATABASE) { $env:LEGACY_DB_DATABASE } else { "simrs_legacy" }),
    [string]$LegacyUser = $(if ($env:LEGACY_DB_USERNAME) { $env:LEGACY_DB_USERNAME } else { "bigsirs_legacy" }),
    [string]$LegacyPassword = $(if ($env:LEGACY_DB_PASSWORD) { $env:LEGACY_DB_PASSWORD } else { "change_legacy_password" }),
    [string]$BackupFile = (Join-Path (Split-Path -Parent $PSScriptRoot) "database\backup_db_simrs_masking-202609101406.sql"),
    [string]$MySqlBin = "mysql",
    [switch]$ValidateOnly
)

$ErrorActionPreference = "Stop"

function Assert-LocalMySqlHost {
    param(
        [string]$Value
    )

    if ($null -eq $Value) {
        throw "Menolak host MySQL nonlokal di luar host lokal yang diizinkan (127.0.0.1, localhost, ::1): <empty>"
    }

    if ($Value -match '[\r\n]') {
        throw "Menolak host MySQL nonlokal di luar host lokal yang diizinkan (127.0.0.1, localhost, ::1): $Value"
    }

    $normalized = $Value.Trim()
    if ($normalized.StartsWith("[") -and $normalized.EndsWith("]") -and $normalized.Length -ge 2) {
        $normalized = $normalized.Substring(1, $normalized.Length - 2).Trim()
    }
    $normalized = $normalized.ToLowerInvariant()

    if ($normalized -notin @("127.0.0.1", "localhost", "::1")) {
        throw "Menolak host MySQL nonlokal di luar host lokal yang diizinkan (127.0.0.1, localhost, ::1): $Value"
    }

    return $normalized
}

function Assert-ValidPort {
    param(
        [string]$Value
    )

    if ([string]::IsNullOrWhiteSpace($Value)) {
        throw "Port MySQL tidak valid: $Value"
    }

    $trimmed = $Value.Trim()
    if ($trimmed -notmatch '^\d+$') {
        throw "Port MySQL tidak valid: $Value"
    }

    [int]$portNumber = 0
    if (-not [int]::TryParse($trimmed, [ref]$portNumber) -or $portNumber -lt 1 -or $portNumber -gt 65535) {
        throw "Port MySQL tidak valid: $Value"
    }

    return $trimmed
}

function Assert-SqlIdentifier {
    param(
        [string]$Value,
        [string]$Label
    )

    if ([string]::IsNullOrWhiteSpace($Value) -or $Value -notmatch '^[a-zA-Z0-9_]+$') {
        throw "Identifier SQL tidak valid untuk ${Label}: $Value"
    }
}

$SystemSchemas = @("mysql", "information_schema", "performance_schema", "sys")
$AllowedLegacyDatabases = @("simrs_legacy", "simrs_legacy_test", "simrs_legacy_restored")

$MySqlHost = Assert-LocalMySqlHost -Value $MySqlHost
$Port = Assert-ValidPort -Value $Port

Assert-SqlIdentifier -Value $AppDatabase -Label "AppDatabase"
Assert-SqlIdentifier -Value $AppUser -Label "AppUser"
Assert-SqlIdentifier -Value $LegacyDatabase -Label "LegacyDatabase"
Assert-SqlIdentifier -Value $LegacyUser -Label "LegacyUser"

if ($SystemSchemas -contains $AppDatabase.ToLowerInvariant()) {
    throw "Menolak schema sistem sebagai AppDatabase: $AppDatabase"
}

if ($LegacyDatabase -eq $AppDatabase) {
    throw "Menolak tujuan restore karena sama dengan database aplikasi ($AppDatabase)."
}

if ($AllowedLegacyDatabases -notcontains $LegacyDatabase) {
    throw "Menolak tujuan restore di luar daftar database legacy lokal yang diizinkan (simrs_legacy, simrs_legacy_test, simrs_legacy_restored): $LegacyDatabase"
}

if (-not (Test-Path $BackupFile)) {
    throw "File backup lokal tidak ditemukan: $BackupFile"
}

if ($ValidateOnly) {
    Write-Host "Tujuan restore tervalidasi: $LegacyDatabase pada ${MySqlHost}:${Port}"
    exit 0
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
