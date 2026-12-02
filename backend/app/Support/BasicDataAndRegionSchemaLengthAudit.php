<?php

namespace App\Support;

/**
 * Mengaudit kolom Data Dasar & Wilayah terhadap batas panjang kolom tabel SIMRS `ref_*`
 * sebelum maupun sesudah migrasi skema `000005`.
 */
final class BasicDataAndRegionSchemaLengthAudit
{
    /**
     * @var array<int, array{source_table: string, source_column: string, target_table: string, target_column: string, max_length: int, check_collision?: bool}>
     */
    public const array PRE_MIGRATION_RULES = [
        [
            'source_table' => 'educations',
            'source_column' => 'name',
            'target_table' => 'ref_pendidikan',
            'target_column' => 'pendidikan',
            'max_length' => 50,
            'check_collision' => true,
        ],
        [
            'source_table' => 'occupations',
            'source_column' => 'name',
            'target_table' => 'ref_pekerjaan',
            'target_column' => 'pekerjaan',
            'max_length' => 50,
            'check_collision' => true,
        ],
        [
            'source_table' => 'positions',
            'source_column' => 'name',
            'target_table' => 'ref_jabatan',
            'target_column' => 'jabatan',
            'max_length' => 50,
        ],
        [
            'source_table' => 'positions',
            'source_column' => 'description',
            'target_table' => 'ref_jabatan',
            'target_column' => 'deskripsi',
            'max_length' => 50,
        ],
        [
            'source_table' => 'service_types',
            'source_column' => 'name',
            'target_table' => 'ref_jenis_layanan',
            'target_column' => 'nama',
            'max_length' => 45,
        ],
        [
            'source_table' => 'diet_types',
            'source_column' => 'name',
            'target_table' => 'ref_jenis_diet',
            'target_column' => 'nama',
            'max_length' => 50,
            'check_collision' => true,
        ],
        [
            'source_table' => 'diet_types',
            'source_column' => 'description',
            'target_table' => 'ref_jenis_diet',
            'target_column' => 'deskripsi',
            'max_length' => 255,
        ],
        [
            'source_table' => 'activity_types',
            'source_column' => 'name',
            'target_table' => 'ref_jenis_kegiatan',
            'target_column' => 'nama',
            'max_length' => 100,
        ],
        [
            'source_table' => 'letter_types',
            'source_column' => 'name',
            'target_table' => 'ref_jenis_surat',
            'target_column' => 'nama',
            'max_length' => 50,
        ],
        [
            'source_table' => 'letter_types',
            'source_column' => 'description',
            'target_table' => 'ref_jenis_surat',
            'target_column' => 'deskripsi',
            'max_length' => 255,
        ],
        [
            'source_table' => 'letter_types',
            'source_column' => 'legacy_resource',
            'target_table' => 'ref_jenis_surat',
            'target_column' => 'resource',
            'max_length' => 255,
        ],
        [
            'source_table' => 'follow_up_handlings',
            'source_column' => 'code',
            'target_table' => 'ref_penanganan_lanjutan',
            'target_column' => 'kode',
            'max_length' => 10,
        ],
        [
            'source_table' => 'follow_up_handlings',
            'source_column' => 'name',
            'target_table' => 'ref_penanganan_lanjutan',
            'target_column' => 'nama',
            'max_length' => 250,
        ],
        [
            'source_table' => 'guarantors',
            'source_column' => 'name',
            'target_table' => 'ref_jenis_asuransi',
            'target_column' => 'jenis_asuransi',
            'max_length' => 50,
        ],
        [
            'source_table' => 'guarantors',
            'source_column' => 'code',
            'target_table' => 'ref_jenis_asuransi',
            'target_column' => 'kode',
            'max_length' => 50,
            'check_collision' => true,
        ],
        [
            'source_table' => 'guarantors',
            'source_column' => 'inacbg_id',
            'target_table' => 'ref_jenis_asuransi',
            'target_column' => 'id_inacbg',
            'max_length' => 10,
        ],
        [
            'source_table' => 'provinces',
            'source_column' => 'name',
            'target_table' => 'ref_provinsi',
            'target_column' => 'nama',
            'max_length' => 255,
        ],
        [
            'source_table' => 'regencies',
            'source_column' => 'code',
            'target_table' => 'ref_kabupaten',
            'target_column' => 'kode_kabupaten',
            'max_length' => 50,
            'check_collision' => true,
        ],
        [
            'source_table' => 'regencies',
            'source_column' => 'name',
            'target_table' => 'ref_kabupaten',
            'target_column' => 'nama',
            'max_length' => 255,
        ],
        [
            'source_table' => 'districts',
            'source_column' => 'code',
            'target_table' => 'ref_kecamatan',
            'target_column' => 'kode_kecamatan',
            'max_length' => 50,
        ],
        [
            'source_table' => 'districts',
            'source_column' => 'name',
            'target_table' => 'ref_kecamatan',
            'target_column' => 'nama',
            'max_length' => 255,
        ],
        [
            'source_table' => 'villages',
            'source_column' => 'code',
            'target_table' => 'ref_kelurahan',
            'target_column' => 'kode_kelurahan',
            'max_length' => 50,
            'check_collision' => true,
        ],
        [
            'source_table' => 'villages',
            'source_column' => 'name',
            'target_table' => 'ref_kelurahan',
            'target_column' => 'nama',
            'max_length' => 255,
        ],
    ];

    /**
     * @var array<int, array{source_table: string, source_column: string, target_table: string, target_column: string, max_length: int}>
     */
    public const array SIMRS_TABLE_RULES = [
        ['source_table' => 'ref_pendidikan', 'source_column' => 'pendidikan', 'target_table' => 'ref_pendidikan', 'target_column' => 'pendidikan', 'max_length' => 50],
        ['source_table' => 'ref_pekerjaan', 'source_column' => 'pekerjaan', 'target_table' => 'ref_pekerjaan', 'target_column' => 'pekerjaan', 'max_length' => 50],
        ['source_table' => 'ref_jabatan', 'source_column' => 'jabatan', 'target_table' => 'ref_jabatan', 'target_column' => 'jabatan', 'max_length' => 50],
        ['source_table' => 'ref_jabatan', 'source_column' => 'deskripsi', 'target_table' => 'ref_jabatan', 'target_column' => 'deskripsi', 'max_length' => 50],
        ['source_table' => 'ref_jabatan', 'source_column' => 'kode', 'target_table' => 'ref_jabatan', 'target_column' => 'kode', 'max_length' => 20],
        ['source_table' => 'ref_jenis_layanan', 'source_column' => 'nama', 'target_table' => 'ref_jenis_layanan', 'target_column' => 'nama', 'max_length' => 45],
        ['source_table' => 'ref_jenis_layanan', 'source_column' => 'tipe', 'target_table' => 'ref_jenis_layanan', 'target_column' => 'tipe', 'max_length' => 10],
        ['source_table' => 'ref_jenis_diet', 'source_column' => 'nama', 'target_table' => 'ref_jenis_diet', 'target_column' => 'nama', 'max_length' => 50],
        ['source_table' => 'ref_jenis_diet', 'source_column' => 'deskripsi', 'target_table' => 'ref_jenis_diet', 'target_column' => 'deskripsi', 'max_length' => 255],
        ['source_table' => 'ref_jenis_kegiatan', 'source_column' => 'nama', 'target_table' => 'ref_jenis_kegiatan', 'target_column' => 'nama', 'max_length' => 100],
        ['source_table' => 'ref_jenis_kegiatan', 'source_column' => 'tipe', 'target_table' => 'ref_jenis_kegiatan', 'target_column' => 'tipe', 'max_length' => 255],
        ['source_table' => 'ref_jenis_surat', 'source_column' => 'nama', 'target_table' => 'ref_jenis_surat', 'target_column' => 'nama', 'max_length' => 50],
        ['source_table' => 'ref_jenis_surat', 'source_column' => 'deskripsi', 'target_table' => 'ref_jenis_surat', 'target_column' => 'deskripsi', 'max_length' => 255],
        ['source_table' => 'ref_jenis_surat', 'source_column' => 'resource', 'target_table' => 'ref_jenis_surat', 'target_column' => 'resource', 'max_length' => 255],
        ['source_table' => 'ref_penanganan_lanjutan', 'source_column' => 'kode', 'target_table' => 'ref_penanganan_lanjutan', 'target_column' => 'kode', 'max_length' => 10],
        ['source_table' => 'ref_penanganan_lanjutan', 'source_column' => 'nama', 'target_table' => 'ref_penanganan_lanjutan', 'target_column' => 'nama', 'max_length' => 250],
        ['source_table' => 'ref_jenis_asuransi', 'source_column' => 'jenis_asuransi', 'target_table' => 'ref_jenis_asuransi', 'target_column' => 'jenis_asuransi', 'max_length' => 50],
        ['source_table' => 'ref_jenis_asuransi', 'source_column' => 'kode', 'target_table' => 'ref_jenis_asuransi', 'target_column' => 'kode', 'max_length' => 50],
        ['source_table' => 'ref_jenis_asuransi', 'source_column' => 'id_inacbg', 'target_table' => 'ref_jenis_asuransi', 'target_column' => 'id_inacbg', 'max_length' => 10],
        ['source_table' => 'ref_jenis_asuransi', 'source_column' => 'type', 'target_table' => 'ref_jenis_asuransi', 'target_column' => 'type', 'max_length' => 30],
        ['source_table' => 'ref_provinsi', 'source_column' => 'nama', 'target_table' => 'ref_provinsi', 'target_column' => 'nama', 'max_length' => 255],
        ['source_table' => 'ref_provinsi', 'source_column' => 'kode_provinsi', 'target_table' => 'ref_provinsi', 'target_column' => 'kode_provinsi', 'max_length' => 50],
        ['source_table' => 'ref_kabupaten', 'source_column' => 'nama', 'target_table' => 'ref_kabupaten', 'target_column' => 'nama', 'max_length' => 255],
        ['source_table' => 'ref_kabupaten', 'source_column' => 'kode_kabupaten', 'target_table' => 'ref_kabupaten', 'target_column' => 'kode_kabupaten', 'max_length' => 50],
        ['source_table' => 'ref_kecamatan', 'source_column' => 'nama', 'target_table' => 'ref_kecamatan', 'target_column' => 'nama', 'max_length' => 255],
        ['source_table' => 'ref_kecamatan', 'source_column' => 'kode_kecamatan', 'target_table' => 'ref_kecamatan', 'target_column' => 'kode_kecamatan', 'max_length' => 50],
        ['source_table' => 'ref_kelurahan', 'source_column' => 'nama', 'target_table' => 'ref_kelurahan', 'target_column' => 'nama', 'max_length' => 255],
        ['source_table' => 'ref_kelurahan', 'source_column' => 'kode_kelurahan', 'target_table' => 'ref_kelurahan', 'target_column' => 'kode_kelurahan', 'max_length' => 50],
    ];

    /**
     * Audit tabel Data Dasar & Wilayah lama (sebelum migrasi `000005`) terhadap batas panjang SIMRS.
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
     * Audit tabel `ref_*` Data Dasar & Wilayah SIMRS yang sudah ada.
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
            'Laporan Audit Panjang Kolom Data Dasar & Wilayah SIMRS',
        );
    }
}
