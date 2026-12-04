<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * Safeguard pra-migrasi dan verifikasi pasca-salin untuk konsolidasi
 * Poliklinik, Pegawai/Person, Spesialisasi, Dokter, dan Jadwal Dokter ke skema SIMRS.
 */
final class SdmAndPolyclinicMigrationSafeguard
{
    /**
     * @var array<string, string>
     */
    public const array DIRECT_TABLE_MAP = [
        'polyclinics' => 'ref_poliklinik',
        'employees' => 'ref_pegawai',
        'specializations' => 'ref_spesialisasi',
        'doctors' => 'ref_dokter',
        'doctor_schedules' => 'trx_jadwal_dokter',
    ];

    /**
     * @var array<int, array{table: string, column: string, max_length: int}>
     */
    private const array LENGTH_LIMITS = [
        ['table' => 'polyclinics', 'column' => 'code', 'max_length' => 50],
        ['table' => 'polyclinics', 'column' => 'name', 'max_length' => 100],
        ['table' => 'polyclinics', 'column' => 'kode_antrian', 'max_length' => 10],
        ['table' => 'employees', 'column' => 'code', 'max_length' => 50],
        ['table' => 'employees', 'column' => 'name', 'max_length' => 150],
        ['table' => 'employees', 'column' => 'national_id', 'max_length' => 32],
        ['table' => 'specializations', 'column' => 'code', 'max_length' => 50],
        ['table' => 'specializations', 'column' => 'name', 'max_length' => 100],
        ['table' => 'doctors', 'column' => 'str_number', 'max_length' => 50],
    ];

    public function assertPreCopySafe(): void
    {
        $this->assertNoIdCollisions();
        $this->assertWithinTargetLengths();
        $this->assertValidSourceRelations();
    }

    public function assertPostCopyIntegrity(): void
    {
        foreach (self::DIRECT_TABLE_MAP as $source => $target) {
            if (! Schema::hasTable($source) || ! Schema::hasTable($target)) {
                continue;
            }

            $sourceCount = (int) DB::table($source)->count();
            $targetCount = (int) DB::table($target)->count();
            if ($targetCount < $sourceCount) {
                throw new RuntimeException(
                    "Migrasi 000013 gagal: jumlah baris {$target} ({$targetCount}) lebih sedikit dari {$source} ({$sourceCount})."
                );
            }

            $missingIds = DB::table($source)
                ->leftJoin($target, "{$source}.id", '=', "{$target}.id")
                ->whereNull("{$target}.id")
                ->limit(10)
                ->pluck("{$source}.id")
                ->all();

            if ($missingIds !== []) {
                throw new RuntimeException(
                    "Migrasi 000013 gagal: ID sumber {$source} hilang di {$target}: [".implode(', ', $missingIds).'].'
                );
            }
        }

        if (Schema::hasTable('ref_pegawai') && Schema::hasTable('master_person_index')) {
            $missingMpi = DB::table('ref_pegawai')
                ->whereNotNull('id_mpi')
                ->leftJoin('master_person_index', 'ref_pegawai.id_mpi', '=', 'master_person_index.id')
                ->whereNull('master_person_index.id')
                ->count();

            if ($missingMpi > 0) {
                throw new RuntimeException(
                    "Migrasi 000013 gagal: terdapat {$missingMpi} baris ref_pegawai dengan id_mpi yatim."
                );
            }
        }

        if (Schema::hasTable('ref_dokter') && Schema::hasTable('master_person_index')) {
            $missingDocMpi = DB::table('ref_dokter')
                ->whereNotNull('id_mpi')
                ->leftJoin('master_person_index', 'ref_dokter.id_mpi', '=', 'master_person_index.id')
                ->whereNull('master_person_index.id')
                ->count();

            if ($missingDocMpi > 0) {
                throw new RuntimeException(
                    "Migrasi 000013 gagal: terdapat {$missingDocMpi} baris ref_dokter dengan id_mpi yatim."
                );
            }
        }

        if (Schema::hasTable('trx_jadwal_dokter') && Schema::hasTable('ref_dokter') && Schema::hasTable('ref_poliklinik')) {
            $orphanSchedules = DB::table('trx_jadwal_dokter')
                ->leftJoin('ref_dokter', 'trx_jadwal_dokter.id_dokter', '=', 'ref_dokter.id')
                ->leftJoin('ref_poliklinik', 'trx_jadwal_dokter.id_poliklinik', '=', 'ref_poliklinik.id')
                ->where(function ($query): void {
                    $query->whereNull('ref_dokter.id')->orWhereNull('ref_poliklinik.id');
                })
                ->count();

            if ($orphanSchedules > 0) {
                throw new RuntimeException(
                    "Migrasi 000013 gagal: terdapat {$orphanSchedules} baris trx_jadwal_dokter dengan relasi dokter/poliklinik tidak valid."
                );
            }
        }

        $this->assertCopiedSignaturesPreserved();
    }

    private function assertCopiedSignaturesPreserved(): void
    {
        if (Schema::hasTable('employees') && Schema::hasTable('ref_pegawai') && Schema::hasColumn('employees', 'signature_path')) {
            $this->assertColumnParity('employees', 'signature_path', 'ref_pegawai', 'ttd');
        }

        if (Schema::hasTable('doctors') && Schema::hasTable('ref_dokter')) {
            $sourceCol = Schema::hasColumn('doctors', 'signature_path')
                ? 'signature_path'
                : (Schema::hasColumn('doctors', 'signature') ? 'signature' : null);

            if ($sourceCol !== null) {
                $this->assertColumnParity('doctors', $sourceCol, 'ref_dokter', 'ttd');
            }
        }
    }

    private function assertColumnParity(string $sourceTable, string $sourceColumn, string $targetTable, string $targetColumn): void
    {
        if (! Schema::hasColumn($targetTable, $targetColumn)) {
            return;
        }

        $mismatches = [];
        $rows = DB::table($sourceTable)
            ->join($targetTable, "{$sourceTable}.id", '=', "{$targetTable}.id")
            ->select([
                "{$sourceTable}.id as record_id",
                "{$sourceTable}.{$sourceColumn} as source_value",
                "{$targetTable}.{$targetColumn} as target_value",
            ])
            ->get();

        foreach ($rows as $row) {
            $sourceVal = $this->normalizeOptionalText($row->source_value);
            $targetVal = $this->normalizeOptionalText($row->target_value);

            if ($sourceVal !== $targetVal) {
                $mismatches[] = (int) $row->record_id;
                if (count($mismatches) >= 10) {
                    break;
                }
            }
        }

        if ($mismatches !== []) {
            throw new RuntimeException(
                "Migrasi 000013 gagal: nilai {$sourceTable}.{$sourceColumn} tidak tersalin utuh ke {$targetTable}.{$targetColumn} pada ID: [".implode(', ', $mismatches).'].'
            );
        }
    }

    private function normalizeOptionalText(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $text = (string) $value;

        return $text === '' ? null : $text;
    }

    private function assertNoIdCollisions(): void
    {
        foreach (self::DIRECT_TABLE_MAP as $source => $target) {
            if (! Schema::hasTable($source) || ! Schema::hasTable($target)) {
                continue;
            }

            $collisions = DB::table($source)
                ->join($target, "{$source}.id", '=', "{$target}.id")
                ->limit(10)
                ->pluck("{$source}.id")
                ->all();

            if ($collisions !== []) {
                throw new RuntimeException(
                    "Migrasi 000013 dihentikan: benturan ID antara {$source} dan {$target}: [".implode(', ', $collisions).'].'
                );
            }
        }
    }

    private function assertWithinTargetLengths(): void
    {
        foreach (self::LENGTH_LIMITS as $rule) {
            $table = $rule['table'];
            $column = $rule['column'];
            $maxLength = $rule['max_length'];

            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, $column)) {
                continue;
            }

            $overflow = [];
            foreach (DB::table($table)->whereNotNull($column)->get(['id', $column]) as $row) {
                $value = (string) $row->{$column};
                if (mb_strlen($value) > $maxLength) {
                    $overflow[] = "#{$row->id} (".mb_strlen($value).'>'.$maxLength.')';
                    if (count($overflow) >= 5) {
                        break;
                    }
                }
            }

            if ($overflow !== []) {
                throw new RuntimeException(
                    "Migrasi 000013 dihentikan: kolom {$table}.{$column} melebihi batas {$maxLength} karakter pada baris: ".implode(', ', $overflow).'.'
                );
            }
        }
    }

    private function assertValidSourceRelations(): void
    {
        if (Schema::hasTable('polyclinics') && Schema::hasColumn('polyclinics', 'parent_id')) {
            $orphans = DB::table('polyclinics as child')
                ->whereNotNull('child.parent_id')
                ->leftJoin('polyclinics as parent', 'child.parent_id', '=', 'parent.id')
                ->whereNull('parent.id')
                ->count();

            if ($orphans > 0) {
                throw new RuntimeException(
                    "Migrasi 000013 dihentikan: terdapat {$orphans} baris polyclinics.parent_id tanpa induk."
                );
            }
        }

        if (Schema::hasTable('doctors') && Schema::hasTable('employees')) {
            $orphanEmployees = DB::table('doctors')
                ->whereNotNull('doctors.employee_id')
                ->leftJoin('employees', 'doctors.employee_id', '=', 'employees.id')
                ->whereNull('employees.id')
                ->count();

            if ($orphanEmployees > 0) {
                throw new RuntimeException(
                    "Migrasi 000013 dihentikan: terdapat {$orphanEmployees} baris doctors.employee_id tanpa pegawai."
                );
            }
        }

        if (Schema::hasTable('doctors') && Schema::hasTable('specializations')) {
            $orphanSpecs = DB::table('doctors')
                ->whereNotNull('doctors.specialization_id')
                ->leftJoin('specializations', 'doctors.specialization_id', '=', 'specializations.id')
                ->whereNull('specializations.id')
                ->count();

            if ($orphanSpecs > 0) {
                throw new RuntimeException(
                    "Migrasi 000013 dihentikan: terdapat {$orphanSpecs} baris doctors.specialization_id tanpa spesialisasi."
                );
            }
        }

        if (Schema::hasTable('doctor_schedules') && Schema::hasTable('doctors') && Schema::hasTable('polyclinics')) {
            $orphans = DB::table('doctor_schedules')
                ->leftJoin('doctors', 'doctor_schedules.doctor_id', '=', 'doctors.id')
                ->leftJoin('polyclinics', 'doctor_schedules.polyclinic_id', '=', 'polyclinics.id')
                ->where(function ($query): void {
                    $query->whereNull('doctors.id')->orWhereNull('polyclinics.id');
                })
                ->count();

            if ($orphans > 0) {
                throw new RuntimeException(
                    "Migrasi 000013 dihentikan: terdapat {$orphans} baris doctor_schedules dengan referensi dokter atau poliklinik hilang."
                );
            }
        }
    }
}
