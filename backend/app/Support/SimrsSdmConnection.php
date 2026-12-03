<?php

namespace App\Support;

use Closure;
use Illuminate\Support\Facades\Schema;

/**
 * Menyatukan resolusi koneksi database untuk cluster Poliklinik & SDM SIMRS
 * (`ref_poliklinik`, `master_person_index`, `ref_pegawai`, `ref_spesialisasi`,
 * `ref_dokter`, `trx_jadwal_dokter`) agar seluruh relasi satu subcluster bebas split-brain.
 */
final class SimrsSdmConnection
{
    /**
     * @var list<string>
     */
    public const array TABLES = [
        'ref_poliklinik',
        'master_person_index',
        'ref_pegawai',
        'ref_spesialisasi',
        'ref_dokter',
        'trx_jadwal_dokter',
    ];

    /**
     * Tabel subcluster yang harus berada pada satu koneksi aktif yang sama.
     *
     * @var array<string, list<string>>
     */
    private const array SUBCLUSTER_TABLES = [
        'ref_poliklinik' => ['ref_poliklinik'],
        'ref_spesialisasi' => ['ref_spesialisasi'],
        'master_person_index' => ['master_person_index', 'ref_pegawai'],
        'ref_pegawai' => ['master_person_index', 'ref_pegawai'],
        'ref_dokter' => ['master_person_index', 'ref_pegawai', 'ref_dokter'],
        'trx_jadwal_dokter' => ['ref_poliklinik', 'master_person_index', 'ref_dokter', 'trx_jadwal_dokter'],
    ];

    public static function forTable(string $table): ?string
    {
        $tables = self::SUBCLUSTER_TABLES[$table] ?? [$table];

        return SimrsClusterConnection::resolve($tables);
    }

    public static function resolvedConnectionFor(string $table): string
    {
        return self::forTable($table) ?? 'default';
    }

    public static function isUsingLegacyFor(string $table): bool
    {
        return self::forTable($table) === 'legacy';
    }

    /**
     * @template TReturn
     *
     * @param  Closure(): TReturn  $callback
     * @return TReturn
     */
    public static function transactionFor(string $table, Closure $callback, int $attempts = 1): mixed
    {
        $tables = self::SUBCLUSTER_TABLES[$table] ?? [$table];

        return SimrsClusterConnection::transaction($tables, $callback, $attempts);
    }

    /**
     * Saring atribut tulis agar hanya mengirim kolom yang benar-benar ada saat menulis ke `legacy`.
     * Pada koneksi utama hasil migrasi 000013 skema sudah kanonik sehingga nol query tambahan.
     *
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    public static function filterWritableColumns(string $table, array $attributes): array
    {
        if (! self::isUsingLegacyFor($table)) {
            return $attributes;
        }

        $columns = Schema::connection('legacy')->getColumnListing($table);
        if ($columns === []) {
            return $attributes;
        }

        return array_intersect_key($attributes, array_flip($columns));
    }
}
