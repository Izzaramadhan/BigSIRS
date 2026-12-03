<?php

namespace App\Support;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use stdClass;

/**
 * Penjaga migrasi Data Dasar & Wilayah (000005):
 * memeriksa benturan ID/unik/relasi sebelum penyalinan, menyalin tanpa insertOrIgnore,
 * serta memverifikasi paritas baris dan integritas relasi sebelum tabel sumber dihapus.
 */
final class BasicDataAndRegionMigrationSafeguard
{
    private const int READ_CHUNK_SIZE = 500;

    private const int INSERT_CHUNK_SIZE = 50;

    private const int MAX_SAMPLE_CONFLICTS = 10;

    /**
     * @var array<string, array<string, array<string, mixed>>>
     */
    private array $targetColumnMetaCache = [];

    /**
     * Definisi 13 pasangan tabel lama (bahasa Inggris) -> tabel SIMRS (`ref_*`),
     * diurutkan induk sebelum anak.
     *
     * @return list<array{
     *     source: string,
     *     target: string,
     *     pk_type: 'int'|'string',
     *     columns: array<string, 'string'|'nullable_string'|'int_status'|'enum_status'|'bool'|'nullable_int'|'fk_string'|'nullable_fk_string'|'deleted_at'>,
     *     relation?: array{source_fk: string, target_fk: string, parent_source: string, parent_target: string, nullable: bool, self_reference: bool}
     * }>
     */
    public static function tablePairs(): array
    {
        return [
            [
                'source' => 'educations',
                'target' => 'ref_pendidikan',
                'pk_type' => 'int',
                'columns' => [
                    'pendidikan' => 'string',
                    'status' => 'enum_status',
                    'deleted_at' => 'deleted_at',
                ],
            ],
            [
                'source' => 'occupations',
                'target' => 'ref_pekerjaan',
                'pk_type' => 'int',
                'columns' => [
                    'pekerjaan' => 'string',
                    'status' => 'enum_status',
                    'deleted_at' => 'deleted_at',
                ],
            ],
            [
                'source' => 'positions',
                'target' => 'ref_jabatan',
                'pk_type' => 'int',
                'columns' => [
                    'jabatan' => 'string',
                    'deskripsi' => 'nullable_string',
                    'status' => 'enum_status',
                    'deleted_at' => 'deleted_at',
                ],
            ],
            [
                'source' => 'service_types',
                'target' => 'ref_jenis_layanan',
                'pk_type' => 'int',
                'columns' => [
                    'nama' => 'nullable_string',
                    'status' => 'enum_status',
                    'deleted_at' => 'deleted_at',
                ],
            ],
            [
                'source' => 'diet_types',
                'target' => 'ref_jenis_diet',
                'pk_type' => 'int',
                'columns' => [
                    'nama' => 'string',
                    'deskripsi' => 'nullable_string',
                    'status' => 'enum_status',
                    'deleted_at' => 'deleted_at',
                ],
            ],
            [
                'source' => 'activity_types',
                'target' => 'ref_jenis_kegiatan',
                'pk_type' => 'int',
                'columns' => [
                    'parent_id' => 'nullable_int',
                    'nama' => 'string',
                    'status' => 'int_status',
                    'deleted_at' => 'deleted_at',
                ],
                'relation' => [
                    'source_fk' => 'parent_id',
                    'target_fk' => 'parent_id',
                    'parent_source' => 'activity_types',
                    'parent_target' => 'ref_jenis_kegiatan',
                    'nullable' => true,
                    'self_reference' => true,
                ],
            ],
            [
                'source' => 'letter_types',
                'target' => 'ref_jenis_surat',
                'pk_type' => 'int',
                'columns' => [
                    'nama' => 'string',
                    'deskripsi' => 'nullable_string',
                    'status' => 'enum_status',
                    'resource' => 'nullable_string',
                    'deleted_at' => 'deleted_at',
                ],
            ],
            [
                'source' => 'follow_up_handlings',
                'target' => 'ref_penanganan_lanjutan',
                'pk_type' => 'int',
                'columns' => [
                    'kode' => 'nullable_string',
                    'nama' => 'string',
                    'status' => 'int_status',
                    'deleted_at' => 'deleted_at',
                ],
            ],
            [
                'source' => 'guarantors',
                'target' => 'ref_jenis_asuransi',
                'pk_type' => 'int',
                'columns' => [
                    'jenis_asuransi' => 'string',
                    'pemerintah' => 'bool',
                    'status' => 'int_status',
                    'type' => 'nullable_string',
                    'id_inacbg' => 'string',
                    'kode' => 'nullable_string',
                    'deleted_at' => 'deleted_at',
                ],
            ],
            [
                'source' => 'provinces',
                'target' => 'ref_provinsi',
                'pk_type' => 'int',
                'columns' => [
                    'nama' => 'string',
                    'kode_provinsi' => 'string',
                    'status' => 'int_status',
                    'deleted_at' => 'deleted_at',
                ],
            ],
            [
                'source' => 'regencies',
                'target' => 'ref_kabupaten',
                'pk_type' => 'string',
                'columns' => [
                    'id_provinsi' => 'fk_string',
                    'nama' => 'string',
                    'kode_kabupaten' => 'string',
                    'status' => 'int_status',
                    'deleted_at' => 'deleted_at',
                ],
                'relation' => [
                    'source_fk' => 'province_id',
                    'target_fk' => 'id_provinsi',
                    'parent_source' => 'provinces',
                    'parent_target' => 'ref_provinsi',
                    'nullable' => false,
                    'self_reference' => false,
                ],
            ],
            [
                'source' => 'districts',
                'target' => 'ref_kecamatan',
                'pk_type' => 'string',
                'columns' => [
                    'id_kabupaten' => 'fk_string',
                    'nama' => 'string',
                    'kode_kecamatan' => 'string',
                    'status' => 'int_status',
                    'deleted_at' => 'deleted_at',
                ],
                'relation' => [
                    'source_fk' => 'regency_id',
                    'target_fk' => 'id_kabupaten',
                    'parent_source' => 'regencies',
                    'parent_target' => 'ref_kabupaten',
                    'nullable' => false,
                    'self_reference' => false,
                ],
            ],
            [
                'source' => 'villages',
                'target' => 'ref_kelurahan',
                'pk_type' => 'int',
                'columns' => [
                    'kode_kelurahan' => 'nullable_string',
                    'id_kecamatan' => 'nullable_fk_string',
                    'nama' => 'nullable_string',
                    'status' => 'int_status',
                    'deleted_at' => 'deleted_at',
                ],
                'relation' => [
                    'source_fk' => 'district_id',
                    'target_fk' => 'id_kecamatan',
                    'parent_source' => 'districts',
                    'parent_target' => 'ref_kecamatan',
                    'nullable' => true,
                    'self_reference' => false,
                ],
            ],
        ];
    }

    /**
     * @return list<array{table: string, column: string, target_table: string, source_table: string}>
     */
    private static function downstreamReferences(): array
    {
        return [
            ['table' => 'employees', 'column' => 'education_id', 'target_table' => 'ref_pendidikan', 'source_table' => 'educations'],
            ['table' => 'employees', 'column' => 'occupation_id', 'target_table' => 'ref_pekerjaan', 'source_table' => 'occupations'],
            ['table' => 'employees', 'column' => 'position_id', 'target_table' => 'ref_jabatan', 'source_table' => 'positions'],
            ['table' => 'employees', 'column' => 'province_id', 'target_table' => 'ref_provinsi', 'source_table' => 'provinces'],
            ['table' => 'employees', 'column' => 'regency_id', 'target_table' => 'ref_kabupaten', 'source_table' => 'regencies'],
            ['table' => 'employees', 'column' => 'district_id', 'target_table' => 'ref_kecamatan', 'source_table' => 'districts'],
            ['table' => 'employees', 'column' => 'village_id', 'target_table' => 'ref_kelurahan', 'source_table' => 'villages'],
            ['table' => 'radiology_groups', 'column' => 'activity_type_id', 'target_table' => 'ref_jenis_kegiatan', 'source_table' => 'activity_types'],
        ];
    }

    /**
     * Periksa benturan ID, indeks unik, kompatibilitas skema target, dan integritas relasi
     * SEBELUM pembuatan tabel target maupun penyalinan baris dimulai.
     *
     * @throws RuntimeException
     */
    public function assertSafeToMigrate(): void
    {
        $issues = [];

        foreach (self::tablePairs() as $pair) {
            $source = $pair['source'];
            $target = $pair['target'];

            if (! Schema::hasTable($source)) {
                continue;
            }

            $sourcePkIssues = $this->detectSourcePrimaryKeyCollisions($pair);
            if ($sourcePkIssues !== null) {
                $issues[] = $sourcePkIssues;
            }

            if (Schema::hasTable($target)) {
                $collisionIssue = $this->detectSourceVsTargetCollisions($pair);
                if ($collisionIssue !== null) {
                    $issues[] = $collisionIssue;
                }

                $uniqueIssue = $this->detectSecondaryUniqueCollisions($pair);
                if ($uniqueIssue !== null) {
                    $issues[] = $uniqueIssue;
                }

                $compatIssue = $this->detectTargetSchemaIncompatibilities($pair);
                if ($compatIssue !== null) {
                    $issues[] = $compatIssue;
                }
            }

            $hierarchyIssue = $this->detectPreCopyHierarchyIssue($pair);
            if ($hierarchyIssue !== null) {
                $issues[] = $hierarchyIssue;
            }
        }

        foreach (self::downstreamReferences() as $ref) {
            $downstreamIssue = $this->detectPreCopyDownstreamIssue($ref);
            if ($downstreamIssue !== null) {
                $issues[] = $downstreamIssue;
            }
        }

        if ($issues !== []) {
            Log::error('Migrasi Data Dasar & Wilayah (000005) dibatalkan karena benturan data atau relasi sebelum penyalinan.', [
                'issues' => $issues,
            ]);

            throw new RuntimeException(
                'Migrasi Data Dasar & Wilayah dibatalkan sebelum penyalinan untuk mencegah kehilangan data: '
                .implode('; ', $issues)
            );
        }
    }

    /**
     * Salin seluruh baris dari 13 tabel lama ke tabel SIMRS `ref_*` tanpa `insertOrIgnore()`.
     * Baris yang sudah ada di tabel target hanya dilewati apabila seluruh nilai kolom terpetakannya
     * identik secara kanonik.
     *
     * @throws RuntimeException
     */
    public function copyAllTablesWithoutIgnoring(): void
    {
        foreach (self::tablePairs() as $pair) {
            $source = $pair['source'];
            $target = $pair['target'];

            if (! Schema::hasTable($source)) {
                continue;
            }

            if (! Schema::hasTable($target)) {
                throw new RuntimeException("Tabel target SIMRS [{$target}] belum tersedia untuk menyalin [{$source}].");
            }

            if ($source === 'activity_types') {
                $activityRows = DB::table($source)->orderBy('id')->get()->all();
                $ordered = $this->orderParentBeforeChild($activityRows);
                foreach (array_chunk($ordered, self::READ_CHUNK_SIZE) as $chunk) {
                    $this->copyChunk($pair, new Collection($chunk));
                }

                continue;
            }

            $this->eachTableChunk($source, self::READ_CHUNK_SIZE, ['*'], false, function (Collection $rows) use ($pair): void {
                $this->copyChunk($pair, $rows);
            });
        }
    }

    /**
     * Verifikasi paritas baris (seluruh 13 pasangan tabel) serta integritas seluruh relasi
     * hirarki dan referensi hilir SEBELUM tabel lama dihapus.
     *
     * @throws RuntimeException
     */
    public function verifyMigratedRowsAndRelations(): void
    {
        $failures = [];

        foreach (self::tablePairs() as $pair) {
            $source = $pair['source'];
            $target = $pair['target'];

            if (! Schema::hasTable($target)) {
                $failures[] = "Tabel target [{$target}] tidak ditemukan.";

                continue;
            }

            if (Schema::hasTable($source)) {
                $parityIssue = $this->verifyPairParity($pair);
                if ($parityIssue !== null) {
                    $failures[] = $parityIssue;
                }
            }

            $relationIssue = $this->verifyTargetHierarchyRelations($pair);
            if ($relationIssue !== null) {
                $failures[] = $relationIssue;
            }
        }

        foreach (self::downstreamReferences() as $ref) {
            $downstreamIssue = $this->verifyTargetDownstreamReference($ref);
            if ($downstreamIssue !== null) {
                $failures[] = $downstreamIssue;
            }
        }

        if ($failures !== []) {
            Log::error('Verifikasi pasca-salin Data Dasar & Wilayah gagal; penghapusan tabel sumber dibatalkan.', [
                'failures' => $failures,
            ]);

            throw new RuntimeException(
                'Verifikasi baris dan relasi Data Dasar & Wilayah gagal sebelum penghapusan tabel sumber: '
                .implode('; ', $failures)
            );
        }
    }

    /**
     * @param  array<int, stdClass>  $rows
     * @return list<stdClass>
     */
    public function orderParentBeforeChild(array $rows): array
    {
        $byId = [];
        foreach ($rows as $row) {
            $byId[(int) $row->id] = $row;
        }

        $ordered = [];
        $visited = [];

        $visit = static function (int $id) use (&$visit, &$ordered, &$visited, $byId): void {
            if (isset($visited[$id]) || ! isset($byId[$id])) {
                return;
            }

            $visited[$id] = true;
            $parentId = $byId[$id]->parent_id ?? null;
            if ($parentId !== null && isset($byId[(int) $parentId])) {
                $visit((int) $parentId);
            }

            $ordered[] = $byId[$id];
        };

        foreach ($rows as $row) {
            $visit((int) $row->id);
        }

        return $ordered;
    }

    /**
     * @param  array<string, mixed>  $pair
     * @return array<string, mixed>
     */
    public function mapSourceRowToTarget(array $pair, object $row): array
    {
        $deletedAt = $this->toDeletedMarker($row->deleted_at ?? null);
        $createdAt = $row->created_at ?? null;
        $updatedAt = $row->updated_at ?? null;

        return match ($pair['source']) {
            'educations' => [
                'id' => (int) $row->id,
                'pendidikan' => (string) $this->clip($row->name, 50),
                'status' => ($row->is_active ?? true) ? '1' : '0',
                'created_at' => $createdAt,
                'updated_at' => $updatedAt,
                'deleted_at' => $deletedAt,
                'id_user' => 0,
            ],
            'occupations' => [
                'id' => (int) $row->id,
                'pekerjaan' => (string) $this->clip($row->name, 50),
                'status' => ($row->is_active ?? true) ? '1' : '0',
                'created_at' => $createdAt,
                'updated_at' => $updatedAt,
                'deleted_at' => $deletedAt,
                'id_user' => 0,
            ],
            'positions' => [
                'id' => (int) $row->id,
                'jabatan' => (string) $this->clip($row->name, 50),
                'deskripsi' => $this->clip($row->description ?? null, 50),
                'status' => ($row->is_active ?? true) ? '1' : '0',
                'created_at' => $createdAt,
                'updated_at' => $updatedAt,
                'deleted_at' => $deletedAt,
                'id_user' => 0,
                'kode' => null,
            ],
            'service_types' => [
                'id' => (int) $row->id,
                'nama' => $this->clip($row->name, 45),
                'created_at' => $createdAt,
                'updated_at' => $updatedAt,
                'deleted_at' => $deletedAt,
                'id_user' => 0,
                'status' => ($row->is_active ?? true) ? '1' : '0',
                'tipe' => null,
            ],
            'diet_types' => [
                'id' => (int) $row->id,
                'nama' => (string) $this->clip($row->name, 50),
                'deskripsi' => $this->clip($row->description ?? null, 255),
                'status' => ($row->is_active ?? true) ? '1' : '0',
                'created_at' => $createdAt,
                'updated_at' => $updatedAt,
                'deleted_at' => $deletedAt,
                'id_user' => 0,
            ],
            'activity_types' => [
                'id' => (int) $row->id,
                'id_user' => 0,
                'parent_id' => $row->parent_id !== null ? (int) $row->parent_id : null,
                'nama' => (string) $this->clip($row->name, 100),
                'status' => ($row->is_active ?? true) ? 1 : 0,
                'created_at' => $createdAt,
                'updated_at' => $updatedAt,
                'deleted_at' => $deletedAt,
                'tipe' => null,
            ],
            'letter_types' => [
                'id' => (int) $row->id,
                'nama' => (string) $this->clip($row->name, 50),
                'deskripsi' => $this->clip($row->description ?? null, 255),
                'status' => ($row->is_active ?? true) ? '1' : '0',
                'created_at' => $createdAt,
                'updated_at' => $updatedAt,
                'deleted_at' => $deletedAt,
                'id_user' => 0,
                'resource' => $this->clip($row->legacy_resource ?? null, 255),
            ],
            'follow_up_handlings' => [
                'id' => (int) $row->id,
                'kode' => $this->clip($row->code ?? null, 10),
                'nama' => (string) $this->clip($row->name, 250),
                'status' => ($row->is_active ?? true) ? 1 : 0,
                'created_at' => $createdAt,
                'updated_at' => $updatedAt,
                'deleted_at' => $deletedAt,
                'id_user' => 0,
                'kode_inacbg' => null,
            ],
            'guarantors' => [
                'id' => (int) $row->id,
                'jenis_asuransi' => (string) $this->clip($row->name, 50),
                'pemerintah' => (bool) ($row->is_government ?? false),
                'status' => ($row->is_active ?? true) ? 1 : 0,
                'created_at' => $createdAt,
                'updated_at' => $updatedAt,
                'deleted_at' => $deletedAt,
                'id_user' => 0,
                'type' => $this->clip($row->type ?? null, 30),
                'id_inacbg' => (string) $this->clip($row->inacbg_id ?? '', 10),
                'kode' => $this->clip($row->code ?? null, 50),
            ],
            'provinces' => [
                'id' => (int) $row->id,
                'nama' => (string) $this->clip($row->name, 255),
                'kode_provinsi' => '',
                'created_at' => $createdAt,
                'updated_at' => $updatedAt,
                'deleted_at' => $deletedAt,
                'status' => 1,
                'id_user' => 0,
            ],
            'regencies' => [
                'id' => (string) $row->id,
                'id_provinsi' => (string) $row->province_id,
                'nama' => (string) $this->clip($row->name, 255),
                'kode_kabupaten' => (string) ($this->clip($row->code ?? '', 50) ?? ''),
                'created_at' => $createdAt,
                'updated_at' => $updatedAt,
                'deleted_at' => $deletedAt,
                'id_user' => 0,
                'status' => ($row->is_active ?? true) ? 1 : 0,
            ],
            'districts' => [
                'id' => (string) $row->id,
                'id_kabupaten' => (string) $row->regency_id,
                'nama' => (string) $this->clip($row->name, 255),
                'kode_kecamatan' => (string) ($this->clip($row->code ?? '', 50) ?? ''),
                'created_at' => $createdAt,
                'updated_at' => $updatedAt,
                'deleted_at' => $deletedAt,
                'id_user' => 0,
                'status' => ($row->is_active ?? true) ? 1 : 0,
            ],
            'villages' => [
                'id' => (int) $row->id,
                'kode_kelurahan' => $this->clip($row->code ?? null, 50),
                'id_kecamatan' => $row->district_id !== null ? (string) $row->district_id : null,
                'nama' => $this->clip($row->name, 255),
                'status' => ($row->is_active ?? true) ? 1 : 0,
                'created_at' => $createdAt,
                'updated_at' => $updatedAt,
                'deleted_at' => $deletedAt,
                'id_user' => 0,
            ],
            default => throw new RuntimeException("Pasangan tabel sumber [{$pair['source']}] tidak dikenal."),
        };
    }

    /**
     * @param  array<string, mixed>  $pair
     */
    private function detectSourcePrimaryKeyCollisions(array $pair): ?string
    {
        $source = $pair['source'];
        $seen = [];
        $duplicates = [];

        $this->eachTableChunk($source, self::READ_CHUNK_SIZE, ['id'], false, function (Collection $rows) use ($pair, &$seen, &$duplicates): void {
            foreach ($rows as $row) {
                $key = $this->normalizePkForLookup($pair['pk_type'], $row->id);
                if (isset($seen[$key])) {
                    $duplicates[] = $key;
                }
                $seen[$key] = true;
            }
        });

        if ($duplicates === []) {
            return null;
        }

        $samples = implode(', ', array_slice(array_values(array_unique($duplicates)), 0, self::MAX_SAMPLE_CONFLICTS));

        return "{$source}: duplikasi primary key target [{$samples}]";
    }

    /**
     * @param  array<string, mixed>  $pair
     */
    private function detectSourceVsTargetCollisions(array $pair): ?string
    {
        $source = $pair['source'];
        $target = $pair['target'];
        $conflicts = [];

        $this->eachTableChunk($source, self::READ_CHUNK_SIZE, ['*'], false, function (Collection $rows) use ($pair, $target, &$conflicts): void {
            $mappedByKey = [];
            $lookupKeys = [];

            foreach ($rows as $row) {
                $mapped = $this->mapSourceRowToTarget($pair, $row);
                $pkKey = $this->normalizePkForLookup($pair['pk_type'], $mapped['id']);
                $mappedByKey[$pkKey] = $mapped;
                $lookupKeys[] = $mapped['id'];
            }

            if ($lookupKeys === []) {
                return;
            }

            $existingByKey = $this->fetchTargetRowsByKeys($target, $pair['pk_type'], $lookupKeys);
            foreach ($mappedByKey as $pkKey => $expected) {
                if (! isset($existingByKey[$pkKey])) {
                    continue;
                }

                $diffColumns = $this->diffMappedColumns($pair, $expected, $existingByKey[$pkKey]);
                if ($diffColumns !== []) {
                    $conflicts[] = $pkKey.' ('.implode('/', $diffColumns).')';
                }
            }
        });

        if ($conflicts === []) {
            return null;
        }

        $count = count($conflicts);
        $samples = implode(', ', array_slice($conflicts, 0, self::MAX_SAMPLE_CONFLICTS));

        return "{$source} -> {$target}: {$count} benturan ID [{$samples}]";
    }

    /**
     * @param  array<string, mixed>  $pair
     */
    private function detectSecondaryUniqueCollisions(array $pair): ?string
    {
        $source = $pair['source'];
        $target = $pair['target'];
        $uniqueIndexes = $this->getSecondaryUniqueIndexes($target);

        if ($uniqueIndexes === []) {
            return null;
        }

        $conflicts = [];
        foreach ($uniqueIndexes as $indexName => $columns) {
            $seenTuples = [];

            $this->eachTableChunk($source, self::READ_CHUNK_SIZE, ['*'], false, function (Collection $rows) use ($pair, $target, $indexName, $columns, &$seenTuples, &$conflicts): void {
                foreach ($rows as $row) {
                    $mapped = $this->mapSourceRowToTarget($pair, $row);
                    $pkKey = $this->normalizePkForLookup($pair['pk_type'], $mapped['id']);

                    $tupleValues = [];
                    $hasNull = false;
                    foreach ($columns as $col) {
                        $val = $mapped[$col] ?? null;
                        if ($val === null) {
                            $hasNull = true;
                            break;
                        }
                        $tupleValues[$col] = is_bool($val) ? ($val ? '1' : '0') : (string) $val;
                    }

                    if ($hasNull) {
                        continue;
                    }

                    $signature = json_encode($tupleValues, JSON_THROW_ON_ERROR);
                    if (isset($seenTuples[$signature]) && $seenTuples[$signature] !== $pkKey) {
                        $conflicts[] = "{$indexName} id={$pkKey} vs id={$seenTuples[$signature]}";

                        continue;
                    }
                    $seenTuples[$signature] = $pkKey;

                    $query = DB::table($target)->select(['id']);
                    foreach ($tupleValues as $col => $val) {
                        $query->where($col, $val);
                    }
                    $existing = $query->first();
                    if ($existing !== null) {
                        $existingPk = $this->normalizePkForLookup($pair['pk_type'], $existing->id);
                        if ($existingPk !== $pkKey) {
                            $conflicts[] = "{$indexName} id={$pkKey} bentrok dengan {$target}.id={$existingPk}";
                        }
                    }
                }
            });
        }

        if ($conflicts === []) {
            return null;
        }

        $samples = implode(', ', array_slice(array_values(array_unique($conflicts)), 0, self::MAX_SAMPLE_CONFLICTS));

        return "{$source} -> {$target}: benturan indeks unik [{$samples}]";
    }

    /**
     * Periksa kompatibilitas tipe panjang kolom kunci/FK dan ENUM pada tabel target yang sudah ada.
     *
     * @param  array<string, mixed>  $pair
     */
    private function detectTargetSchemaIncompatibilities(array $pair): ?string
    {
        $source = $pair['source'];
        $target = $pair['target'];
        $columnsMeta = $this->getTargetColumnMeta($target);

        $stringKeyMaxLengths = [];
        foreach (['id', 'id_provinsi', 'id_kabupaten', 'id_kecamatan'] as $keyCol) {
            if (! isset($columnsMeta[$keyCol])) {
                continue;
            }
            $maxLen = $this->extractMaxCharLength($columnsMeta[$keyCol]['type'] ?? '');
            if ($maxLen !== null) {
                $stringKeyMaxLengths[$keyCol] = $maxLen;
            }
        }

        $enumConstraints = [];
        foreach ($columnsMeta as $colName => $meta) {
            $enumValues = $this->extractEnumValues($meta['type'] ?? '');
            if ($enumValues !== null && array_key_exists($colName, $pair['columns'])) {
                $enumConstraints[$colName] = $enumValues;
            }
        }

        if ($stringKeyMaxLengths === [] && $enumConstraints === []) {
            return null;
        }

        $issues = [];
        $this->eachTableChunk($source, self::READ_CHUNK_SIZE, ['*'], false, function (Collection $rows) use ($pair, $stringKeyMaxLengths, $enumConstraints, &$issues): void {
            foreach ($rows as $row) {
                $mapped = $this->mapSourceRowToTarget($pair, $row);
                $pkKey = $this->normalizePkForLookup($pair['pk_type'], $mapped['id']);

                foreach ($stringKeyMaxLengths as $col => $maxLen) {
                    if (! array_key_exists($col, $mapped) || $mapped[$col] === null) {
                        continue;
                    }
                    if (mb_strlen((string) $mapped[$col]) > $maxLen) {
                        $issues[] = "{$col}='{$mapped[$col]}' (> {$maxLen} karakter) pada id={$pkKey}";
                    }
                }

                foreach ($enumConstraints as $col => $allowed) {
                    $val = $mapped[$col] ?? null;
                    if ($val === null) {
                        continue;
                    }
                    if (! in_array((string) $val, $allowed, true)) {
                        $issues[] = "nilai ENUM {$col}='{$val}' tidak didukung target pada id={$pkKey}";
                    }
                }
            }
        });

        if ($issues === []) {
            return null;
        }

        $samples = implode(', ', array_slice($issues, 0, self::MAX_SAMPLE_CONFLICTS));

        return "{$source} -> {$target}: ketidakcocokan skema target [{$samples}]";
    }

    /**
     * @param  array<string, mixed>  $pair
     */
    private function detectPreCopyHierarchyIssue(array $pair): ?string
    {
        if (! isset($pair['relation'])) {
            return null;
        }

        $source = $pair['source'];
        $rel = $pair['relation'];
        $sourceFk = $rel['source_fk'];

        $validParentIds = $this->collectCombinedKeySet($rel['parent_source'], $rel['parent_target']);
        $broken = [];

        $this->eachTableChunk($source, self::READ_CHUNK_SIZE, ['id', $sourceFk], false, function (Collection $rows) use ($sourceFk, $rel, $validParentIds, &$broken): void {
            foreach ($rows as $row) {
                $fkVal = $row->{$sourceFk} ?? null;
                if ($fkVal === null) {
                    if (! $rel['nullable']) {
                        $broken[] = (string) $row->id;
                    }

                    continue;
                }

                $fkKey = (string) $fkVal;
                if ($rel['self_reference'] && $fkKey === (string) $row->id) {
                    $broken[] = "{$row->id}->self";

                    continue;
                }

                if (! isset($validParentIds[$fkKey])) {
                    $broken[] = "{$row->id}->{$fkKey}";
                }
            }
        });

        if ($rel['self_reference'] && Schema::hasTable($source)) {
            $cycleId = $this->findCycleInSelfReferencingTable($source, 'parent_id');
            if ($cycleId !== null) {
                $broken[] = "siklus parent_id pada id={$cycleId}";
            }
        }

        if ($broken === []) {
            return null;
        }

        $samples = implode(', ', array_slice($broken, 0, self::MAX_SAMPLE_CONFLICTS));

        return "{$source}.{$sourceFk} -> {$rel['parent_target']}: referensi induk hilang/siklus [{$samples}]";
    }

    /**
     * @param  array{table: string, column: string, target_table: string, source_table: string}  $ref
     */
    private function detectPreCopyDownstreamIssue(array $ref): ?string
    {
        $table = $ref['table'];
        $column = $ref['column'];
        $targetTable = $ref['target_table'];
        $sourceTable = $ref['source_table'];

        if (! Schema::hasTable($table) || ! Schema::hasColumn($table, $column)) {
            return null;
        }

        if (! Schema::hasTable($sourceTable) && ! Schema::hasTable($targetTable)) {
            return null;
        }

        $distinctValues = DB::table($table)
            ->whereNotNull($column)
            ->distinct()
            ->pluck($column)
            ->map(static fn (mixed $value): string => (string) $value)
            ->all();

        if ($distinctValues === []) {
            return null;
        }

        $missing = $this->findMissingValuesAcrossTables($distinctValues, [$sourceTable, $targetTable]);
        if ($missing === []) {
            return null;
        }

        $samples = implode(', ', array_slice($missing, 0, self::MAX_SAMPLE_CONFLICTS));

        return "relasi {$table}.{$column} tidak ditemukan di {$sourceTable}/{$targetTable}: [{$samples}]";
    }

    /**
     * @param  array<string, mixed>  $pair
     * @param  Collection<int, stdClass>  $sourceRows
     */
    private function copyChunk(array $pair, Collection $sourceRows): void
    {
        if ($sourceRows->isEmpty()) {
            return;
        }

        $target = $pair['target'];
        $pkType = $pair['pk_type'];
        $mappedRows = [];
        $lookupKeys = [];

        foreach ($sourceRows as $row) {
            $mapped = $this->applyTargetColumnFallbacks($target, $this->mapSourceRowToTarget($pair, $row));
            $mappedRows[] = $mapped;
            $lookupKeys[] = $mapped['id'];
        }

        $existingByKey = $this->fetchTargetRowsByKeys($target, $pkType, $lookupKeys);
        $toInsert = [];

        foreach ($mappedRows as $mapped) {
            $pkKey = $this->normalizePkForLookup($pkType, $mapped['id']);
            if (isset($existingByKey[$pkKey])) {
                $diffColumns = $this->diffMappedColumns($pair, $mapped, $existingByKey[$pkKey]);
                if ($diffColumns !== []) {
                    throw new RuntimeException(
                        "Benturan ID terdeteksi saat menyalin {$pair['source']} -> {$target} pada id={$pkKey} ("
                        .implode(', ', $diffColumns)
                        .'); proses penyalinan dihentikan.'
                    );
                }

                continue;
            }

            $toInsert[] = $mapped;
        }

        foreach (array_chunk($toInsert, self::INSERT_CHUNK_SIZE) as $batch) {
            DB::table($target)->insert($batch);
        }
    }

    /**
     * @param  array<string, mixed>  $pair
     */
    private function verifyPairParity(array $pair): ?string
    {
        $source = $pair['source'];
        $target = $pair['target'];
        $pkType = $pair['pk_type'];

        $sourceCount = DB::table($source)->count();
        $targetCount = DB::table($target)->count();
        if ($targetCount < $sourceCount) {
            return "{$source} -> {$target}: jumlah baris target ({$targetCount}) lebih sedikit dari sumber ({$sourceCount})";
        }

        $mismatches = [];

        $this->eachTableChunk($source, self::READ_CHUNK_SIZE, ['*'], false, function (Collection $rows) use ($pair, $target, $pkType, &$mismatches): void {
            $mappedByKey = [];
            $lookupKeys = [];

            foreach ($rows as $row) {
                $mapped = $this->mapSourceRowToTarget($pair, $row);
                $pkKey = $this->normalizePkForLookup($pkType, $mapped['id']);
                $mappedByKey[$pkKey] = $mapped;
                $lookupKeys[] = $mapped['id'];
            }

            $existingByKey = $this->fetchTargetRowsByKeys($target, $pkType, $lookupKeys);
            foreach ($mappedByKey as $pkKey => $expected) {
                if (! isset($existingByKey[$pkKey])) {
                    $mismatches[] = "{$pkKey} (hilang di {$target})";

                    continue;
                }

                $diffColumns = $this->diffMappedColumns($pair, $expected, $existingByKey[$pkKey]);
                if ($diffColumns !== []) {
                    $mismatches[] = "{$pkKey} (tidak cocok: ".implode('/', $diffColumns).')';
                }
            }
        });

        if ($mismatches === []) {
            return null;
        }

        $samples = implode(', ', array_slice($mismatches, 0, self::MAX_SAMPLE_CONFLICTS));

        return "{$source} -> {$target}: gagal verifikasi paritas baris [{$samples}]";
    }

    /**
     * @param  array<string, mixed>  $pair
     */
    private function verifyTargetHierarchyRelations(array $pair): ?string
    {
        if (! isset($pair['relation'])) {
            return null;
        }

        $target = $pair['target'];
        $rel = $pair['relation'];
        $targetFk = $rel['target_fk'];
        $parentTarget = $rel['parent_target'];

        if (! Schema::hasTable($parentTarget)) {
            return "Tabel induk [{$parentTarget}] tidak ditemukan untuk relasi {$target}.{$targetFk}";
        }

        $parentKeySet = $this->collectTableKeySet($parentTarget);
        $broken = [];
        $isStringPk = $pair['pk_type'] === 'string';

        $this->eachTableChunk($target, self::READ_CHUNK_SIZE, ['id', $targetFk], $isStringPk, function (Collection $rows) use ($targetFk, $rel, $parentKeySet, &$broken): void {
            foreach ($rows as $row) {
                $fkVal = $row->{$targetFk} ?? null;
                if ($fkVal === null) {
                    if (! $rel['nullable']) {
                        $broken[] = "{$row->id}->NULL";
                    }

                    continue;
                }

                $fkKey = (string) $fkVal;
                if ($rel['self_reference'] && $fkKey === (string) $row->id) {
                    $broken[] = "{$row->id}->self";

                    continue;
                }

                if (! isset($parentKeySet[$fkKey])) {
                    $broken[] = "{$row->id}->{$fkKey}";
                }
            }
        });

        if ($broken === []) {
            return null;
        }

        $samples = implode(', ', array_slice($broken, 0, self::MAX_SAMPLE_CONFLICTS));

        return "Relasi target {$target}.{$targetFk} -> {$parentTarget}.id rusak [{$samples}]";
    }

    /**
     * @param  array{table: string, column: string, target_table: string, source_table: string}  $ref
     */
    private function verifyTargetDownstreamReference(array $ref): ?string
    {
        $table = $ref['table'];
        $column = $ref['column'];
        $targetTable = $ref['target_table'];

        if (! Schema::hasTable($table) || ! Schema::hasColumn($table, $column)) {
            return null;
        }

        $distinctValues = DB::table($table)
            ->whereNotNull($column)
            ->distinct()
            ->pluck($column)
            ->map(static fn (mixed $value): string => (string) $value)
            ->all();

        if ($distinctValues === []) {
            return null;
        }

        $missing = $this->findMissingValuesAcrossTables($distinctValues, [$targetTable]);
        if ($missing === []) {
            return null;
        }

        $samples = implode(', ', array_slice($missing, 0, self::MAX_SAMPLE_CONFLICTS));

        return "Relasi {$table}.{$column} -> {$targetTable}.id tidak valid untuk ID [{$samples}]";
    }

    /**
     * @param  array<string, mixed>  $pair
     * @param  array<string, mixed>  $expected
     * @return list<string>
     */
    private function diffMappedColumns(array $pair, array $expected, object $actual): array
    {
        $diffs = [];

        foreach ($pair['columns'] as $column => $type) {
            $expectedVal = $expected[$column] ?? null;
            $actualVal = $actual->{$column} ?? null;

            if (! $this->valuesMatchForType($type, $expectedVal, $actualVal)) {
                $diffs[] = $column;
            }
        }

        return $diffs;
    }

    private function valuesMatchForType(string $type, mixed $expected, mixed $actual): bool
    {
        return match ($type) {
            'string', 'fk_string' => (string) ($expected ?? '') === (string) ($actual ?? '') && (($expected === null) === ($actual === null)),
            'nullable_string', 'nullable_fk_string' => $expected === null
                ? $actual === null
                : ($actual !== null && (string) $expected === (string) $actual),
            'enum_status' => $this->normalizeEnumStatus($expected) === $this->normalizeEnumStatus($actual),
            'int_status' => is_numeric($actual) && (int) $expected === (int) $actual,
            'bool' => $this->normalizeBool($expected) === $this->normalizeBool($actual),
            'nullable_int' => $expected === null
                ? $actual === null
                : ($actual !== null && is_numeric($actual) && (int) $expected === (int) $actual),
            'deleted_at' => $this->deletedMarkersMatch($expected, $actual),
            default => $expected === $actual,
        };
    }

    private function normalizeEnumStatus(mixed $value): ?string
    {
        if ($value === '1' || $value === 1 || $value === true) {
            return '1';
        }
        if ($value === '0' || $value === 0 || $value === false) {
            return '0';
        }

        return is_string($value) ? $value : null;
    }

    private function normalizeBool(mixed $value): ?bool
    {
        if (is_bool($value)) {
            return $value;
        }
        if ($value === 1 || $value === '1') {
            return true;
        }
        if ($value === 0 || $value === '0') {
            return false;
        }

        return null;
    }

    private function deletedMarkersMatch(mixed $expected, mixed $actual): bool
    {
        $expectedDeleted = DeletedMarker::isMarkedDeleted($expected);
        $actualDeleted = DeletedMarker::isMarkedDeleted($actual);

        if ($expectedDeleted !== $actualDeleted) {
            return false;
        }

        if (! $expectedDeleted) {
            return true;
        }

        $expectedStr = trim((string) $expected);
        $actualStr = trim((string) $actual);
        if ($expectedStr === $actualStr) {
            return true;
        }

        $expectedTs = strtotime($expectedStr);
        $actualTs = strtotime($actualStr);

        return $expectedTs !== false && $actualTs !== false && $expectedTs === $actualTs;
    }

    /**
     * @param  array<string, mixed>  $mapped
     * @return array<string, mixed>
     */
    private function applyTargetColumnFallbacks(string $target, array $mapped): array
    {
        $meta = $this->getTargetColumnMeta($target);
        $nowString = Carbon::now()->format('Y-m-d H:i:s');

        foreach (['created_at', 'updated_at'] as $timestampCol) {
            if (! isset($meta[$timestampCol])) {
                continue;
            }
            $nullable = (bool) ($meta[$timestampCol]['nullable'] ?? true);
            if (! $nullable && ($mapped[$timestampCol] ?? null) === null) {
                $mapped[$timestampCol] = $timestampCol === 'updated_at'
                    ? ($mapped['created_at'] ?? $nowString)
                    : $nowString;
            }
        }

        return $mapped;
    }

    /**
     * @param  list<int|string>  $lookupKeys
     * @return array<string, object>
     */
    private function fetchTargetRowsByKeys(string $target, string $pkType, array $lookupKeys): array
    {
        if ($lookupKeys === []) {
            return [];
        }

        $queryKeys = $pkType === 'string'
            ? array_values(array_unique(array_map(static fn (int|string $k): string => (string) $k, $lookupKeys)))
            : array_values(array_unique(array_map(static fn (int|string $k): int => (int) $k, $lookupKeys)));

        $result = [];
        foreach (DB::table($target)->whereIn('id', $queryKeys)->get() as $targetRow) {
            $result[$this->normalizePkForLookup($pkType, $targetRow->id)] = $targetRow;
        }

        return $result;
    }

    /**
     * @return array<string, true>
     */
    private function collectCombinedKeySet(string $sourceTable, string $targetTable): array
    {
        $set = [];
        if (Schema::hasTable($sourceTable)) {
            $set = $this->collectTableKeySet($sourceTable);
        }
        if (Schema::hasTable($targetTable)) {
            foreach ($this->collectTableKeySet($targetTable) as $key => $true) {
                $set[$key] = $true;
            }
        }

        return $set;
    }

    /**
     * @return array<string, true>
     */
    private function collectTableKeySet(string $table): array
    {
        $set = [];
        $meta = $this->getTargetColumnMeta($table);
        $idType = strtolower((string) ($meta['id']['type_name'] ?? ''));
        $isStringPk = ! str_contains($idType, 'int');

        $this->eachTableChunk($table, self::READ_CHUNK_SIZE, ['id'], $isStringPk, function (Collection $rows) use (&$set): void {
            foreach ($rows as $row) {
                $set[(string) $row->id] = true;
            }
        });

        return $set;
    }

    /**
     * @param  list<string>  $values
     * @param  list<string>  $candidateTables
     * @return list<string>
     */
    private function findMissingValuesAcrossTables(array $values, array $candidateTables): array
    {
        $found = [];
        $activeTables = array_values(array_filter(
            $candidateTables,
            static fn (string $table): bool => Schema::hasTable($table),
        ));

        foreach ($activeTables as $table) {
            $meta = $this->getTargetColumnMeta($table);
            $idType = strtolower((string) ($meta['id']['type_name'] ?? ''));
            $isIntPk = str_contains($idType, 'int');

            foreach (array_chunk($values, self::READ_CHUNK_SIZE) as $chunk) {
                $queryKeys = $isIntPk
                    ? array_values(array_filter($chunk, static fn (string $v): bool => ctype_digit(ltrim($v, '-'))))
                    : $chunk;

                if ($queryKeys === []) {
                    continue;
                }

                $typedKeys = $isIntPk
                    ? array_map(static fn (string $v): int => (int) $v, $queryKeys)
                    : $queryKeys;

                foreach (DB::table($table)->whereIn('id', $typedKeys)->pluck('id') as $matchedId) {
                    $found[(string) $matchedId] = true;
                }
            }
        }

        $missing = [];
        foreach ($values as $value) {
            if (! isset($found[$value])) {
                $missing[] = $value;
            }
        }

        return $missing;
    }

    private function findCycleInSelfReferencingTable(string $table, string $parentColumn): ?int
    {
        $parents = [];
        foreach (DB::table($table)->select(['id', $parentColumn])->get() as $row) {
            $parents[(int) $row->id] = $row->{$parentColumn} !== null ? (int) $row->{$parentColumn} : null;
        }

        $state = []; // 1 = visiting, 2 = visited
        foreach (array_keys($parents) as $startId) {
            if (($state[$startId] ?? 0) === 2) {
                continue;
            }

            $chain = [];
            $cursor = $startId;
            while (array_key_exists($cursor, $parents)) {
                if (($state[$cursor] ?? 0) === 2) {
                    break;
                }
                if (($state[$cursor] ?? 0) === 1) {
                    return $cursor;
                }
                $state[$cursor] = 1;
                $chain[] = $cursor;
                $nextCursor = $parents[$cursor];
                if ($nextCursor === null) {
                    break;
                }
                $cursor = $nextCursor;
            }

            foreach ($chain as $node) {
                $state[$node] = 2;
            }
        }

        return null;
    }

    /**
     * @param  list<string>  $columns
     * @param  callable(Collection<int, stdClass>): void  $callback
     */
    private function eachTableChunk(string $table, int $chunkSize, array $columns, bool $isStringPk, callable $callback): void
    {
        $lastId = null;

        while (true) {
            $query = DB::table($table)->select($columns)->orderBy('id')->limit($chunkSize);
            if ($lastId !== null) {
                $query->where('id', '>', $lastId);
            }

            $rows = $query->get();
            $lastRow = $rows->last();
            if ($lastRow === null) {
                break;
            }

            $lastId = $isStringPk ? (string) $lastRow->id : (int) $lastRow->id;

            $callback($rows);

            if ($rows->count() < $chunkSize) {
                break;
            }
        }
    }

    private function normalizePkForLookup(string $pkType, mixed $id): string
    {
        return $pkType === 'string' ? (string) $id : (string) ((int) $id);
    }

    /**
     * @return array<string, list<string>>
     */
    private function getSecondaryUniqueIndexes(string $table): array
    {
        $unique = [];
        foreach (Schema::getIndexes($table) as $index) {
            $isUnique = $index['unique'];
            $isPrimary = $index['primary'];
            $cols = $index['columns'];

            if (! $isUnique || $isPrimary || $cols === []) {
                continue;
            }

            $unique[$index['name']] = $cols;
        }

        return $unique;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function getTargetColumnMeta(string $table): array
    {
        if (isset($this->targetColumnMetaCache[$table])) {
            return $this->targetColumnMetaCache[$table];
        }

        $indexed = [];
        foreach (Schema::getColumns($table) as $col) {
            $name = $col['name'];
            if ($name !== '') {
                $indexed[$name] = $col;
            }
        }

        return $this->targetColumnMetaCache[$table] = $indexed;
    }

    private function extractMaxCharLength(string $columnType): ?int
    {
        if (preg_match('/^(?:var)?char\((\d+)\)$/i', trim($columnType), $matches) === 1) {
            return (int) $matches[1];
        }

        return null;
    }

    /**
     * @return list<string>|null
     */
    private function extractEnumValues(string $columnType): ?array
    {
        if (preg_match('/^enum\((.+)\)$/i', trim($columnType), $matches) !== 1) {
            return null;
        }

        if (preg_match_all("/'((?:[^'\\\\]|\\\\.|'')*)'/", $matches[1], $valMatches) < 1) {
            return null;
        }

        return array_map(
            static fn (string $raw): string => str_replace(["''", "\\'"], "'", $raw),
            $valMatches[1],
        );
    }

    private function clip(mixed $value, int $maxLength): ?string
    {
        if ($value === null) {
            return null;
        }

        return mb_substr((string) $value, 0, $maxLength);
    }

    private function toDeletedMarker(mixed $deletedAt): string
    {
        if ($deletedAt === null || $deletedAt === '' || $deletedAt === DeletedMarker::ACTIVE_DATETIME) {
            return DeletedMarker::ACTIVE_DATETIME;
        }

        return (string) $deletedAt;
    }
}
