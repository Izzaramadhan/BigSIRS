<?php

namespace App\Support;

use Closure;

/**
 * Menyelesaikan koneksi database cluster Wilayah SIMRS (`ref_provinsi`, `ref_kabupaten`,
 * `ref_kecamatan`, `ref_kelurahan`) serta menjalankan transaksi yang sesuai.
 */
final class SimrsRegionConnection
{
    /**
     * @var list<string>
     */
    public const array TABLES = [
        'ref_provinsi',
        'ref_kabupaten',
        'ref_kecamatan',
        'ref_kelurahan',
    ];

    public static function name(): string
    {
        return SimrsClusterConnection::resolvedConnectionName(self::TABLES);
    }

    public static function forTable(string $table): ?string
    {
        if (LegacyAccess::isAvailable($table)) {
            return 'legacy';
        }

        return null;
    }

    /**
     * @template TReturn
     *
     * @param  Closure(): TReturn  $callback
     * @return TReturn
     */
    public static function transaction(Closure $callback, int $attempts = 1): mixed
    {
        return SimrsClusterConnection::transaction(self::TABLES, $callback, $attempts);
    }

    /**
     * @template TReturn
     *
     * @param  Closure(): TReturn  $callback
     * @return TReturn
     */
    public static function transactionFor(string $table, Closure $callback, int $attempts = 1): mixed
    {
        return SimrsClusterConnection::transaction([$table], $callback, $attempts);
    }
}
