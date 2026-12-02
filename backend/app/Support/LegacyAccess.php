<?php

namespace App\Support;

use App\Exceptions\LegacyConnectionUnavailableException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class LegacyAccess
{
    /**
     * Cache table existence checks for the lifecycle of the request.
     *
     * @var array<string, bool>
     */
    protected static array $tableExistsCache = [];

    /**
     * Check if direct legacy access feature is enabled.
     */
    public static function isEnabled(): bool
    {
        if (config('simrs.legacy_enabled') === false) {
            return false;
        }

        return (bool) config('database.use_direct_legacy', true);
    }

    /**
     * Ensure the configured legacy database connection can be established.
     */
    public static function assertConnected(): void
    {
        try {
            DB::connection('legacy')->getPdo();
        } catch (\Throwable $e) {
            Log::error('Koneksi database SIMRS legacy gagal saat mode legacy aktif: '.$e->getMessage());

            throw new LegacyConnectionUnavailableException(previous: $e);
        }
    }

    /**
     * Check if a specific table exists in the legacy database connection.
     */
    public static function hasTable(string $table): bool
    {
        if (isset(self::$tableExistsCache[$table])) {
            return self::$tableExistsCache[$table];
        }

        self::assertConnected();

        try {
            return self::$tableExistsCache[$table] = Schema::connection('legacy')->hasTable($table);
        } catch (\Throwable $e) {
            unset(self::$tableExistsCache[$table]);
            Log::error("Gagal memeriksa keberadaan tabel '{$table}' pada database SIMRS legacy: ".$e->getMessage());

            throw new LegacyConnectionUnavailableException(previous: $e);
        }
    }

    /**
     * Check if direct legacy access is enabled and the table is present.
     */
    public static function isAvailable(string $table): bool
    {
        return self::isEnabled() && self::hasTable($table);
    }

    /**
     * Clear cached table checks (useful during tests).
     */
    public static function clearCache(): void
    {
        self::$tableExistsCache = [];
    }
}
