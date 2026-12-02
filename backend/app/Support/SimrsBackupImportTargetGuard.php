<?php

namespace App\Support;

/**
 * Penjaga tujuan koneksi impor backup SIMRS agar tidak pernah menulis ke koneksi `legacy`.
 */
final class SimrsBackupImportTargetGuard
{
    /**
     * @var array<int, string>
     */
    private const array ALLOWED_APP_CONNECTIONS = [
        'mysql',
        'mariadb',
        'pgsql',
        'sqlite',
    ];

    public static function resolve(?string $requestedConnection): string
    {
        $defaultConnection = (string) config('database.default');

        return is_string($requestedConnection) && $requestedConnection !== ''
            ? $requestedConnection
            : $defaultConnection;
    }

    public static function isAllowed(string $connection): bool
    {
        $defaultConnection = (string) config('database.default');

        if (str_contains(strtolower($connection), 'legacy')) {
            return false;
        }

        if ($connection !== $defaultConnection && ! in_array($connection, self::ALLOWED_APP_CONNECTIONS, true)) {
            return false;
        }

        return is_array(config("database.connections.{$connection}"));
    }
}
