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
     * Tabel inti jadwal dokter & rujukannya (`ref_poliklinik`, `master_person_index`,
     * `ref_pegawai`, `ref_dokter`, `trx_jadwal_dokter`). `ref_spesialisasi` bersifat
     * opsional untuk kompatibilitas modul klinis legacy yang tidak mendefinisikannya.
     *
     * @var list<string>
     */
    private const array SCHEDULE_CLUSTER_TABLES = [
        'ref_poliklinik',
        'master_person_index',
        'ref_pegawai',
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
        'trx_jadwal_dokter' => self::SCHEDULE_CLUSTER_TABLES,
    ];

    public static function forTable(string $table): ?string
    {
        return SimrsClusterConnection::resolve(self::requiredTablesFor($table));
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
        return SimrsClusterConnection::transaction(self::requiredTablesFor($table), $callback, $attempts);
    }

    /**
     * Tentukan daftar tabel wajib agar skema legacy parsial (mis. tanpa `ref_pegawai`)
     * tidak memicu split-brain antara `trx_jadwal_dokter`, `ref_dokter`, `ref_poliklinik`, dan `ref_spesialisasi`.
     *
     * @return list<string>
     */
    private static function requiredTablesFor(string $table): array
    {
        if (! LegacyAccess::isEnabled()) {
            return self::SUBCLUSTER_TABLES[$table] ?? [$table];
        }

        if ($table === 'ref_poliklinik') {
            return self::legacyHasDoctorOrScheduleCluster()
                ? self::SCHEDULE_CLUSTER_TABLES
                : ['ref_poliklinik'];
        }

        if ($table === 'ref_spesialisasi') {
            if (self::legacyHasScheduleContext()) {
                return [...self::SCHEDULE_CLUSTER_TABLES, 'ref_spesialisasi'];
            }

            if (self::legacyHasAnyDoctorClusterTable()) {
                return [...self::SUBCLUSTER_TABLES['ref_dokter'], 'ref_spesialisasi'];
            }

            return ['ref_spesialisasi'];
        }

        if ($table === 'ref_dokter' && self::legacyHasScheduleContext()) {
            return self::SCHEDULE_CLUSTER_TABLES;
        }

        return self::SUBCLUSTER_TABLES[$table] ?? [$table];
    }

    private static function legacyHasDoctorOrScheduleCluster(): bool
    {
        return self::legacyHasAnyDoctorClusterTable() || self::legacyHasFullScheduleTable();
    }

    private static function legacyHasAnyDoctorClusterTable(): bool
    {
        return LegacyAccess::hasTable('ref_dokter')
            || LegacyAccess::hasTable('master_person_index')
            || LegacyAccess::hasTable('ref_pegawai');
    }

    private static function legacyHasScheduleContext(): bool
    {
        return LegacyAccess::hasTable('ref_poliklinik') || self::legacyHasFullScheduleTable();
    }

    private static function legacyHasFullScheduleTable(): bool
    {
        return LegacyAccess::hasTable('trx_jadwal_dokter')
            && Schema::connection('legacy')->hasColumn('trx_jadwal_dokter', 'id_dokter');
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
