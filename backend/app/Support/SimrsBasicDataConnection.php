<?php

namespace App\Support;

use Closure;

/**
 * Menyelesaikan koneksi database cluster Data Dasar SIMRS (`ref_pendidikan`, `ref_pekerjaan`, `ref_jabatan`, dll.)
 * serta menjalankan transaksi yang sesuai.
 */
final class SimrsBasicDataConnection
{
    /**
     * @var list<string>
     */
    public const array TABLES = [
        'ref_pendidikan',
        'ref_pekerjaan',
        'ref_jabatan',
        'ref_jenis_layanan',
        'ref_jenis_diet',
        'ref_jenis_kegiatan',
        'ref_jenis_surat',
        'ref_penanganan_lanjutan',
        'ref_jenis_asuransi',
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
