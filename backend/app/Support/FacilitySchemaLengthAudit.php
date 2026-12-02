<?php

namespace App\Support;

use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Mengaudit baris pada tabel fasilitas sebelum (atau sesudah) migrasi ke skema SIMRS
 * untuk melaporkan nilai yang melebihi batas panjang kolom tujuan serta risiko tabrakan kode unik.
 */
final class FacilitySchemaLengthAudit
{
    /**
     * @var array<int, array{source_table: string, source_column: string, target_table: string, target_column: string, max_length: int, check_collision?: bool}>
     */
    public const array PRE_MIGRATION_RULES = [
        [
            'source_table' => 'buildings',
            'source_column' => 'name',
            'target_table' => 'ref_gedung',
            'target_column' => 'nama',
            'max_length' => 100,
        ],
        [
            'source_table' => 'floors',
            'source_column' => 'name',
            'target_table' => 'ref_lantai',
            'target_column' => 'nama',
            'max_length' => 100,
        ],
        [
            'source_table' => 'wards',
            'source_column' => 'name',
            'target_table' => 'ref_bangsal',
            'target_column' => 'nama',
            'max_length' => 100,
        ],
        [
            'source_table' => 'room_classes',
            'source_column' => 'code',
            'target_table' => 'ref_kelas',
            'target_column' => 'kode',
            'max_length' => 10,
            'check_collision' => true,
        ],
        [
            'source_table' => 'room_classes',
            'source_column' => 'name',
            'target_table' => 'ref_kelas',
            'target_column' => 'nama',
            'max_length' => 50,
        ],
        [
            'source_table' => 'room_classes',
            'source_column' => 'description',
            'target_table' => 'ref_kelas',
            'target_column' => 'deskripsi',
            'max_length' => 50,
        ],
        [
            'source_table' => 'room_classes',
            'source_column' => 'aplicare_code',
            'target_table' => 'ref_kelas',
            'target_column' => 'kode_aplicares',
            'max_length' => 5,
        ],
        [
            'source_table' => 'room_classes',
            'source_column' => 'sirs_code',
            'target_table' => 'ref_kelas',
            'target_column' => 'kode_sirs',
            'max_length' => 100,
        ],
        [
            'source_table' => 'rooms',
            'source_column' => 'code',
            'target_table' => 'ref_kamar',
            'target_column' => 'kode',
            'max_length' => 10,
            'check_collision' => true,
        ],
        [
            'source_table' => 'rooms',
            'source_column' => 'name',
            'target_table' => 'ref_kamar',
            'target_column' => 'nama',
            'max_length' => 100,
        ],
        [
            'source_table' => 'beds',
            'source_column' => 'name',
            'target_table' => 'ref_bed',
            'target_column' => 'nama',
            'max_length' => 100,
        ],
    ];

    /**
     * @var array<int, array{source_table: string, source_column: string, target_table: string, target_column: string, max_length: int}>
     */
    public const array SIMRS_TABLE_RULES = [
        [
            'source_table' => 'ref_gedung',
            'source_column' => 'nama',
            'target_table' => 'ref_gedung',
            'target_column' => 'nama',
            'max_length' => 100,
        ],
        [
            'source_table' => 'ref_lantai',
            'source_column' => 'nama',
            'target_table' => 'ref_lantai',
            'target_column' => 'nama',
            'max_length' => 100,
        ],
        [
            'source_table' => 'ref_bangsal',
            'source_column' => 'kode',
            'target_table' => 'ref_bangsal',
            'target_column' => 'kode',
            'max_length' => 10,
        ],
        [
            'source_table' => 'ref_bangsal',
            'source_column' => 'nama',
            'target_table' => 'ref_bangsal',
            'target_column' => 'nama',
            'max_length' => 100,
        ],
        [
            'source_table' => 'ref_kelas',
            'source_column' => 'kode',
            'target_table' => 'ref_kelas',
            'target_column' => 'kode',
            'max_length' => 10,
        ],
        [
            'source_table' => 'ref_kelas',
            'source_column' => 'nama',
            'target_table' => 'ref_kelas',
            'target_column' => 'nama',
            'max_length' => 50,
        ],
        [
            'source_table' => 'ref_kelas',
            'source_column' => 'deskripsi',
            'target_table' => 'ref_kelas',
            'target_column' => 'deskripsi',
            'max_length' => 50,
        ],
        [
            'source_table' => 'ref_kelas',
            'source_column' => 'kode_aplicares',
            'target_table' => 'ref_kelas',
            'target_column' => 'kode_aplicares',
            'max_length' => 5,
        ],
        [
            'source_table' => 'ref_kelas',
            'source_column' => 'kode_sirs',
            'target_table' => 'ref_kelas',
            'target_column' => 'kode_sirs',
            'max_length' => 100,
        ],
        [
            'source_table' => 'ref_kamar',
            'source_column' => 'kode',
            'target_table' => 'ref_kamar',
            'target_column' => 'kode',
            'max_length' => 10,
        ],
        [
            'source_table' => 'ref_kamar',
            'source_column' => 'nama',
            'target_table' => 'ref_kamar',
            'target_column' => 'nama',
            'max_length' => 100,
        ],
        [
            'source_table' => 'ref_bed',
            'source_column' => 'nama',
            'target_table' => 'ref_bed',
            'target_column' => 'nama',
            'max_length' => 100,
        ],
    ];

    /**
     * Audit seluruh tabel fasilitas lama (sebelum migrasi `000003`/`000004`) terhadap batas panjang SIMRS.
     *
     * @param  array<int, string>|null  $onlyTables
     * @return array{
     *     connection: string,
     *     scope: 'pre_migration',
     *     checked_tables: array<int, string>,
     *     total_rows_checked: int,
     *     overflow_count: int,
     *     overflows: array<int, array{source_table: string, source_column: string, target_table: string, target_column: string, id: int|string, max_length: int, actual_length: int, excess_chars: int, is_soft_deleted: bool, value: string, truncated_value: string}>,
     *     collision_risks: array<int, array{source_table: string, source_column: string, truncated_key: string, row_ids: array<int, int|string>}>
     * }
     */
    public function auditPreMigration(?string $connection = null, ?array $onlyTables = null): array
    {
        $rules = self::PRE_MIGRATION_RULES;
        if ($onlyTables !== null) {
            $rules = array_values(array_filter(
                $rules,
                static fn (array $rule): bool => in_array($rule['source_table'], $onlyTables, true),
            ));
        }

        return (new SimrsSchemaLengthAudit)->run($rules, $connection, 'pre_migration');
    }

    /**
     * Audit pra-migrasi sebelum perubahan DDL dijalankan: hentikan upgrade bila ada tabrakan kode
     * setelah pemotongan, atau catat peringatan bila hanya terjadi pemotongan panjang kolom.
     *
     * @param  array<int, string>|null  $onlyTables
     * @param  array<int, string>|null  $collisionTables
     * @return array{
     *     connection: string,
     *     scope: 'pre_migration',
     *     checked_tables: array<int, string>,
     *     total_rows_checked: int,
     *     overflow_count: int,
     *     overflows: array<int, array{source_table: string, source_column: string, target_table: string, target_column: string, id: int|string, max_length: int, actual_length: int, excess_chars: int, is_soft_deleted: bool, value: string, truncated_value: string}>,
     *     collision_risks: array<int, array{source_table: string, source_column: string, truncated_key: string, row_ids: array<int, int|string>}>
     * }
     */
    public function auditAndGuardPreMigration(
        ?string $connection,
        ?array $onlyTables,
        string $overflowWarningMessage,
        string $migrationContext,
        ?array $collisionTables = null,
    ): array {
        $overflowAudit = $this->auditPreMigration($connection, $onlyTables);
        $collisionAudit = $collisionTables === null || $collisionTables === $onlyTables
            ? $overflowAudit
            : $this->auditPreMigration($connection, $collisionTables);

        if ($collisionAudit['collision_risks'] !== []) {
            $details = array_map(
                static fn (array $collision): string => sprintf(
                    "%s.%s -> '%s' (ID: [%s])",
                    $collision['source_table'],
                    $collision['source_column'],
                    $collision['truncated_key'],
                    implode(', ', array_map('strval', $collision['row_ids'])),
                ),
                $collisionAudit['collision_risks'],
            );

            Log::error("{$migrationContext} dihentikan karena risiko tabrakan kode setelah pemotongan.", $collisionAudit);

            throw new RuntimeException(
                "{$migrationContext} dihentikan sebelum perubahan skema karena risiko tabrakan kode setelah pemotongan: "
                .implode('; ', $details)
            );
        }

        if ($overflowAudit['overflow_count'] > 0) {
            Log::warning($overflowWarningMessage, $overflowAudit);
        }

        return $overflowAudit;
    }

    /**
     * Audit tabel `ref_*` SIMRS yang sudah ada (mis. pasca migrasi atau pada DB backup).
     *
     * @return array{
     *     connection: string,
     *     scope: 'simrs',
     *     checked_tables: array<int, string>,
     *     total_rows_checked: int,
     *     overflow_count: int,
     *     overflows: array<int, array{source_table: string, source_column: string, target_table: string, target_column: string, id: int|string, max_length: int, actual_length: int, excess_chars: int, is_soft_deleted: bool, value: string, truncated_value: string}>,
     *     collision_risks: array<int, array{source_table: string, source_column: string, truncated_key: string, row_ids: array<int, int|string>}>
     * }
     */
    public function auditSimrsTables(?string $connection = null): array
    {
        return (new SimrsSchemaLengthAudit)->run(self::SIMRS_TABLE_RULES, $connection, 'simrs');
    }

    /**
     * Format laporan terstruktur menjadi Markdown yang siap disimpan/ditinjau operator sebelum migrasi.
     *
     * @param  array{
     *     connection: string,
     *     scope: string,
     *     checked_tables: array<int, string>,
     *     total_rows_checked: int,
     *     overflow_count: int,
     *     overflows: array<int, array{source_table: string, source_column: string, target_table: string, target_column: string, id: int|string, max_length: int, actual_length: int, excess_chars: int, is_soft_deleted: bool, value: string, truncated_value: string}>,
     *     collision_risks: array<int, array{source_table: string, source_column: string, truncated_key: string, row_ids: array<int, int|string>}>
     * }  $report
     */
    public function toMarkdown(array $report): string
    {
        return (new SimrsSchemaLengthAudit)->toMarkdown(
            $report,
            'Laporan Audit Panjang Kolom Cluster Fasilitas SIMRS',
        );
    }
}
