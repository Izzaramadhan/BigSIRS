<?php

namespace App\Support;

use Closure;

/**
 * Menyatukan sumber data kelompok fasilitas rawat inap (Gedung, Lantai, Bangsal, Kelas, Kamar, Bed)
 * agar seluruh modul dalam cluster ini selalu membaca, memvalidasi, dan menulis ke satu koneksi yang sama.
 */
final class SimrsFacilityConnection
{
    /**
     * @var array<int, string>
     */
    public const array FACILITY_TABLES = [
        'ref_gedung',
        'ref_lantai',
        'ref_bangsal',
        'ref_kelas',
        'ref_kamar',
        'ref_bed',
    ];

    /**
     * Gunakan koneksi `legacy` (mis. `simrs_legacy` hasil restore backup) hanya jika aktif dan seluruh
     * tabel cluster `ref_*` tersedia di sana; jika tidak, semua modul cluster memakai koneksi default.
     */
    public static function name(): ?string
    {
        return SimrsClusterConnection::resolve(self::FACILITY_TABLES);
    }

    public static function resolvedConnectionName(): string
    {
        return SimrsClusterConnection::resolvedConnectionName(self::FACILITY_TABLES);
    }

    public static function isUsingLegacyConnection(): bool
    {
        return self::name() === 'legacy';
    }

    /**
     * @template TReturn
     *
     * @param  Closure(): TReturn  $callback
     * @return TReturn
     */
    public static function transaction(Closure $callback, int $attempts = 1): mixed
    {
        return SimrsClusterConnection::transaction(self::FACILITY_TABLES, $callback, $attempts);
    }
}
