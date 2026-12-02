<?php

namespace App\Support;

use Closure;
use Illuminate\Support\Facades\DB;

/**
 * Menyediakan resolusi koneksi dan transaksi terpadu untuk kelompok tabel SIMRS (`ref_*`),
 * memastikan seluruh model dan action dalam satu cluster selalu membaca/menulis ke koneksi yang sama.
 */
final class SimrsClusterConnection
{
    /**
     * @param  array<int, string>  $requiredTables
     */
    public static function resolve(array $requiredTables): ?string
    {
        if (! LegacyAccess::isEnabled()) {
            return null;
        }

        LegacyAccess::assertConnected();

        foreach ($requiredTables as $table) {
            if (! LegacyAccess::hasTable($table)) {
                return null;
            }
        }

        return 'legacy';
    }

    /**
     * @param  array<int, string>  $requiredTables
     */
    public static function resolvedConnectionName(array $requiredTables): string
    {
        return self::resolve($requiredTables) ?? (string) config('database.default');
    }

    /**
     * @template TReturn
     *
     * @param  array<int, string>  $requiredTables
     * @param  Closure(): TReturn  $callback
     * @return TReturn
     */
    public static function transaction(array $requiredTables, Closure $callback, int $attempts = 1): mixed
    {
        return DB::connection(self::resolve($requiredTables))->transaction($callback, $attempts);
    }
}
