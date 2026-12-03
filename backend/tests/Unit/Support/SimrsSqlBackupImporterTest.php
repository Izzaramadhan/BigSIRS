<?php

namespace Tests\Unit\Support;

use App\Support\DeletedMarker;
use App\Support\SimrsBasicDataAndRegionBackupImporter;
use App\Support\SimrsSqlBackupImporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use InvalidArgumentException;
use RuntimeException;
use Tests\TestCase;

class SimrsSqlBackupImporterTest extends TestCase
{
    use RefreshDatabase;

    private string $tempDir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tempDir = storage_path('framework/testing/sql-backup-importer-unit');
        File::ensureDirectoryExists($this->tempDir);
    }

    protected function tearDown(): void
    {
        if (File::isDirectory($this->tempDir)) {
            File::deleteDirectory($this->tempDir);
        }

        parent::tearDown();
    }

    public function test_streams_and_imports_across_64k_buffer_boundaries_without_dropping_rows(): void
    {
        $sqlPath = $this->tempDir.'/boundary_villages.sql';
        $tuples = [];
        $expectedSpecial = [];
        $totalRows = 1800; // > 160 KiB SQL statement, crossing multiple 64 KiB stream chunks

        for ($i = 1; $i <= $totalRows; $i++) {
            $districtId = $i <= 5 ? '1101010' : '1101020';
            $rawName = "DESA KE-{$i}; 'A\\B'\tLINE";
            if ($i % 500 === 0) {
                $rawName .= " 'QUOTED''END'";
            }
            $expectedSpecial[$i] = $rawName;

            $escaped = str_replace(['\\', "'", "\t"], ['\\\\', "\\'", '\t'], $rawName);
            $tuples[] = sprintf(
                "(%d,'%010d','%s','%s',1,'2018-05-24 11:43:23','2018-05-24 11:43:23','%s',NULL)",
                $i,
                $i,
                $districtId,
                $escaped,
                DeletedMarker::ACTIVE_DATETIME,
            );
        }

        // Put a single multi-line INSERT statement > 160 KiB.
        File::put($sqlPath, "INSERT INTO `ref_kelurahan` VALUES \n".implode(',', $tuples).";\n");
        $this->assertGreaterThan(131072, filesize($sqlPath));

        $importer = new SimrsSqlBackupImporter(SimrsBasicDataAndRegionBackupImporter::TABLE_COLUMNS);
        $counts = $importer->importFromSqlFile($sqlPath, null, ['ref_kelurahan']);

        $this->assertSame(['ref_kelurahan' => $totalRows], $counts);
        $this->assertSame($totalRows, DB::table('ref_kelurahan')->count());

        foreach ([1, 500, 720, 721, 1440, 1441, $totalRows] as $sampleId) {
            $this->assertSame(
                $expectedSpecial[$sampleId],
                DB::table('ref_kelurahan')->where('id', $sampleId)->value('nama'),
                "Row {$sampleId} across stream buffer boundary did not match expected decoded value.",
            );
        }

        // Verify lazy streaming generator can stop early cleanly.
        $streamedIds = [];
        foreach ($importer->streamRowsFromSql($sqlPath, ['ref_kelurahan']) as $table => $row) {
            $this->assertSame('ref_kelurahan', $table);
            $streamedIds[] = $row['id'];
            if (count($streamedIds) === 4) {
                break;
            }
        }
        $this->assertSame([1, 2, 3, 4], $streamedIds);
    }

    public function test_imports_in_parent_child_dependency_order_and_handles_out_of_order_self_referential_rows(): void
    {
        $sqlPath = $this->tempDir.'/ordered_import.sql';
        $activeDeleted = DeletedMarker::ACTIVE_DATETIME;

        // Deliberately write child tables BEFORE parent tables and child row BEFORE parent row!
        $sql = <<<SQL
-- Child region before parent region
INSERT INTO `ref_kecamatan` VALUES ('1101010','1101','TEUPAH SELATAN','1101010','2020-01-01 00:00:00',NULL,'{$activeDeleted}',0,1);
INSERT INTO `ref_kabupaten` VALUES ('1101','11','KABUPATEN SIMEULUE','1101','2020-01-01 00:00:00',NULL,'{$activeDeleted}',0,1);
INSERT INTO `ref_provinsi` VALUES (11,'ACEH','11','2020-01-01 00:00:00',NULL,'{$activeDeleted}',1,0);

-- Child activity before parent activity across chunk boundary (> 50 rows)
INSERT INTO `ref_jenis_kegiatan` VALUES
(1,1,100,'Anak Sebelum Induk',1,'2021-10-04 00:48:12',NULL,'{$activeDeleted}','RL1'),
(100,1,NULL,'Induk Utama',1,'2021-10-04 00:48:12',NULL,'{$activeDeleted}','RL0');

-- Explicit column list + multiline string containing semicolon at end of internal line
INSERT INTO `ref_pendidikan` (`id`, `pendidikan`, `status`, `created_at`, `updated_at`, `deleted_at`, `id_user`) VALUES
(1, 'S1;
Teknik', '1', '2020-01-01 00:00:00', NULL, '{$activeDeleted}', 1);
SQL;

        File::put($sqlPath, $sql."\n");

        $importer = new SimrsSqlBackupImporter(SimrsBasicDataAndRegionBackupImporter::TABLE_COLUMNS);
        $counts = $importer->importFromSqlFile($sqlPath, null, [
            'ref_pendidikan',
            'ref_jenis_kegiatan',
            'ref_provinsi',
            'ref_kabupaten',
            'ref_kecamatan',
        ]);

        $this->assertSame(1, $counts['ref_provinsi']);
        $this->assertSame(1, $counts['ref_kabupaten']);
        $this->assertSame(1, $counts['ref_kecamatan']);
        $this->assertSame(2, $counts['ref_jenis_kegiatan']);
        $this->assertSame(1, $counts['ref_pendidikan']);

        $this->assertDatabaseHas('ref_jenis_kegiatan', ['id' => 1, 'parent_id' => 100]);
        $this->assertDatabaseHas('ref_jenis_kegiatan', ['id' => 100, 'parent_id' => null]);
        $this->assertDatabaseHas('ref_kecamatan', ['id' => '1101010', 'id_kabupaten' => '1101']);
        $this->assertSame("S1;\nTeknik", DB::table('ref_pendidikan')->where('id', 1)->value('pendidikan'));
    }

    public function test_import_from_connection_chunks_and_preserves_self_referential_hierarchy(): void
    {
        Config::set('database.connections.legacy_chunk_test', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
            'foreign_key_constraints' => true,
        ]);
        DB::purge('legacy_chunk_test');

        $source = DB::connection('legacy_chunk_test');
        $source->statement('CREATE TABLE ref_jenis_kegiatan (id INTEGER PRIMARY KEY, id_user INTEGER, parent_id INTEGER NULL, nama VARCHAR(100), status VARCHAR(2), created_at DATETIME NULL, updated_at DATETIME NULL, deleted_at DATETIME NULL, tipe VARCHAR(10) NULL)');
        $source->statement('CREATE TABLE ref_kelurahan (id INTEGER PRIMARY KEY, kode_kelurahan VARCHAR(50), id_kecamatan VARCHAR(20), nama VARCHAR(255), status INTEGER, created_at DATETIME NULL, updated_at DATETIME NULL, deleted_at DATETIME NULL, id_user INTEGER NULL)');

        $source->table('ref_jenis_kegiatan')->insert([
            ['id' => 1, 'id_user' => 1, 'parent_id' => 50, 'nama' => 'Child', 'status' => '1', 'deleted_at' => DeletedMarker::ACTIVE_DATETIME, 'tipe' => null],
            ['id' => 50, 'id_user' => 1, 'parent_id' => null, 'nama' => 'Parent', 'status' => '1', 'deleted_at' => DeletedMarker::ACTIVE_DATETIME, 'tipe' => null],
        ]);

        $villageRows = [];
        for ($i = 1; $i <= 260; $i++) {
            $villageRows[] = [
                'id' => $i,
                'kode_kelurahan' => sprintf('3401%06d', $i),
                'id_kecamatan' => '3401010',
                'nama' => "DESA {$i}",
                'status' => 1,
                'deleted_at' => DeletedMarker::ACTIVE_DATETIME,
                'id_user' => 1,
            ];
        }
        $source->table('ref_kelurahan')->insert($villageRows);

        try {
            $importer = new SimrsSqlBackupImporter(SimrsBasicDataAndRegionBackupImporter::TABLE_COLUMNS);
            $counts = $importer->importFromConnection('legacy_chunk_test', null, ['ref_jenis_kegiatan', 'ref_kelurahan']);

            $this->assertSame(['ref_jenis_kegiatan' => 2, 'ref_kelurahan' => 260], $counts);
            $this->assertDatabaseHas('ref_jenis_kegiatan', ['id' => 1, 'parent_id' => 50]);
            $this->assertSame(260, DB::table('ref_kelurahan')->count());
        } finally {
            DB::purge('legacy_chunk_test');
        }
    }

    public function test_throws_immediately_when_stream_file_does_not_exist(): void
    {
        $importer = new SimrsSqlBackupImporter(SimrsBasicDataAndRegionBackupImporter::TABLE_COLUMNS);

        $this->expectException(InvalidArgumentException::class);
        $importer->streamRowsFromSql($this->tempDir.'/missing.sql', ['ref_kelurahan']);
    }

    public function test_rejects_truncated_dump_stopping_mid_last_value_and_persists_zero_rows(): void
    {
        $activeDeleted = DeletedMarker::ACTIVE_DATETIME;
        $importer = new SimrsSqlBackupImporter(SimrsBasicDataAndRegionBackupImporter::TABLE_COLUMNS);

        $truncatedScalarSql = $this->tempDir.'/truncated_mid_scalar.sql';
        File::put(
            $truncatedScalarSql,
            "INSERT INTO `ref_pendidikan` VALUES \n"
            ."(1,'SD','1','2020-01-01 00:00:00',NULL,'{$activeDeleted}',1),\n"
            ."(2,'SMP','1','2020-01-01 00:00:00',NULL,'{$activeDeleted}',99"
        );

        try {
            $importer->importFromSqlFile($truncatedScalarSql, null, ['ref_pendidikan']);
            $this->fail('Importer seharusnya menolak dump yang berhenti di tengah nilai skalar terakhir.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('ref_pendidikan', $exception->getMessage());
        }

        $this->assertSame(0, DB::table('ref_pendidikan')->count());

        $truncatedStringSql = $this->tempDir.'/truncated_mid_string.sql';
        File::put(
            $truncatedStringSql,
            "INSERT INTO `ref_pekerjaan` VALUES \n"
            ."(1,'PNS','1','2020-01-01 00:00:00',NULL,'{$activeDeleted}',1),\n"
            ."(2,'DOKT"
        );

        try {
            $importer->importFromSqlFile($truncatedStringSql, null, ['ref_pekerjaan']);
            $this->fail('Importer seharusnya menolak dump yang berhenti di tengah string terakhir.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('ref_pekerjaan', $exception->getMessage());
        }

        $this->assertSame(0, DB::table('ref_pekerjaan')->count());

        // Jalur streaming/extract juga wajib menolak dump yang belum selesai sebelum mengembalikan baris parsial.
        try {
            $importer->extractRowsFromSql($truncatedScalarSql, ['ref_pendidikan']);
            $this->fail('extractRowsFromSql seharusnya menolak statement terpotong.');
        } catch (RuntimeException) {
            $this->assertTrue(true);
        }

        $truncatedAfterTupleSql = $this->tempDir.'/truncated_missing_semicolon.sql';
        File::put(
            $truncatedAfterTupleSql,
            "INSERT INTO `ref_pendidikan` VALUES (1,'SD','1','2020-01-01 00:00:00',NULL,'{$activeDeleted}',1)"
        );

        try {
            $importer->importFromSqlFile($truncatedAfterTupleSql, null, ['ref_pendidikan']);
            $this->fail('Importer seharusnya menolak statement tanpa penutup semicolon.');
        } catch (RuntimeException) {
            $this->assertSame(0, DB::table('ref_pendidikan')->count());
        }
    }

    public function test_rolls_back_all_tables_and_flushed_chunks_when_later_tuple_is_incomplete(): void
    {
        $activeDeleted = DeletedMarker::ACTIVE_DATETIME;
        $sqlPath = $this->tempDir.'/partial_rollback.sql';

        $tuples = [];
        for ($i = 1; $i <= 61; $i++) {
            $tuples[] = sprintf(
                "(%d,'%010d','3401010','DESA %d',1,'2020-01-01 00:00:00','2020-01-01 00:00:00','%s',NULL)",
                $i,
                $i,
                $i,
                $activeDeleted,
            );
        }
        // Tuple ke-62 berhenti sebelum semua kolom & ')' selesai, lalu diakhiri ';' seperti korup di tengah dump.
        $tuples[] = "(62,'0000000062','3401010','DESA TIDAK LENGKAP',1";

        $sql = "INSERT INTO `ref_pendidikan` VALUES (1,'SMA','1','2020-01-01 00:00:00',NULL,'{$activeDeleted}',1);\n"
            ."INSERT INTO `ref_kelurahan` VALUES \n".implode(",\n", $tuples).";\n";

        File::put($sqlPath, $sql);

        $importer = new SimrsSqlBackupImporter(SimrsBasicDataAndRegionBackupImporter::TABLE_COLUMNS);

        try {
            $importer->importFromSqlFile($sqlPath, null, ['ref_pendidikan', 'ref_kelurahan']);
            $this->fail('Importer seharusnya menolak tuple tidak lengkap dan me-rollback seluruh batch sebelumnya.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('ref_kelurahan', $exception->getMessage());
        }

        // Tabel pertama & 50 baris chunk pertama ref_kelurahan harus bersih di-rollback.
        $this->assertSame(0, DB::table('ref_pendidikan')->count());
        $this->assertSame(0, DB::table('ref_kelurahan')->count());

        // Kasus tuple ditutup ')' dengan jumlah kolom tidak lengkap juga wajib me-rollback seluruh tabel.
        $shortColumnTuples = array_slice($tuples, 0, 55);
        $shortColumnTuples[] = "(56,'0000000056','3401010','DESA KURANG KOLOM')";
        File::put(
            $sqlPath,
            "INSERT INTO `ref_pendidikan` VALUES (1,'SMA','1','2020-01-01 00:00:00',NULL,'{$activeDeleted}',1);\n"
            ."INSERT INTO `ref_kelurahan` VALUES \n".implode(",\n", $shortColumnTuples).";\n",
        );

        try {
            $importer->importFromSqlFile($sqlPath, null, ['ref_pendidikan', 'ref_kelurahan']);
            $this->fail('Importer seharusnya menolak tuple dengan jumlah kolom kurang.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('Jumlah kolom', $exception->getMessage());
        }

        $this->assertSame(0, DB::table('ref_pendidikan')->count());
        $this->assertSame(0, DB::table('ref_kelurahan')->count());
    }

    public function test_full_import_rejects_dump_missing_requested_tables_before_writing_first_table(): void
    {
        $activeDeleted = DeletedMarker::ACTIVE_DATETIME;
        $sqlPath = $this->tempDir.'/missing_next_table.sql';

        // File berhenti bersih setelah INSERT tabel pertama selesai; tabel berikutnya tidak ada di dump.
        File::put(
            $sqlPath,
            "INSERT INTO `ref_pendidikan` VALUES (1,'D3','1','2020-01-01 00:00:00',NULL,'{$activeDeleted}',1);\n"
        );

        $subsetColumns = array_intersect_key(
            SimrsBasicDataAndRegionBackupImporter::TABLE_COLUMNS,
            array_flip(['ref_pendidikan', 'ref_pekerjaan', 'ref_jabatan']),
        );
        $importer = new SimrsSqlBackupImporter($subsetColumns);

        try {
            $importer->importFromSqlFile($sqlPath);
            $this->fail('Impor penuh seharusnya menolak dump saat tabel target berikutnya tidak ada.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('ref_pekerjaan', $exception->getMessage());
            $this->assertStringContainsString('ref_jabatan', $exception->getMessage());
        }

        // Data tabel pertama tidak boleh ikut tersimpan saat validasi kelengkapan gagal.
        $this->assertSame(0, DB::table('ref_pendidikan')->count());

        // Dump tanpa tabel target sama sekali juga ditolak pada mode impor penuh.
        $emptySql = $this->tempDir.'/no_tables.sql';
        File::put($emptySql, "-- Dump kosong tanpa tabel\n");
        try {
            $importer->importFromSqlFile($emptySql);
            $this->fail('Impor penuh seharusnya menolak dump yang tidak memiliki satu pun tabel target.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('ref_pendidikan', $exception->getMessage());
        }

        // Mode impor terfilter (--only) untuk tabel tunggal yang memang ada di dump tetap diperbolehkan.
        $filteredCounts = $importer->importFromSqlFile($sqlPath, null, ['ref_pendidikan']);
        $this->assertSame(['ref_pendidikan' => 1], $filteredCounts);
        $this->assertSame(1, DB::table('ref_pendidikan')->count());
    }

    public function test_full_import_accepts_genuinely_empty_tables_declared_in_dump_and_rejects_truncated_ddl(): void
    {
        $activeDeleted = DeletedMarker::ACTIVE_DATETIME;
        $sqlPath = $this->tempDir.'/valid_with_empty_tables.sql';

        $sql = <<<SQL
CREATE TABLE `ref_pendidikan` (
  `id` int NOT NULL
);
INSERT INTO `ref_pendidikan` VALUES (1,'S1','1','2020-01-01 00:00:00',NULL,'{$activeDeleted}',1);

CREATE TABLE `ref_pekerjaan` (
  `id` int NOT NULL
);
LOCK TABLES `ref_pekerjaan` WRITE;
/*!40000 ALTER TABLE `ref_pekerjaan` DISABLE KEYS */;
/*!40000 ALTER TABLE `ref_pekerjaan` ENABLE KEYS */;
UNLOCK TABLES;

LOCK TABLES `ref_jabatan` WRITE;
UNLOCK TABLES;
SQL;
        File::put($sqlPath, $sql."\n");

        $subsetColumns = array_intersect_key(
            SimrsBasicDataAndRegionBackupImporter::TABLE_COLUMNS,
            array_flip(['ref_pendidikan', 'ref_pekerjaan', 'ref_jabatan']),
        );
        $importer = new SimrsSqlBackupImporter($subsetColumns);

        $counts = $importer->importFromSqlFile($sqlPath);
        $this->assertSame([
            'ref_pendidikan' => 1,
            'ref_pekerjaan' => 0,
            'ref_jabatan' => 0,
        ], $counts);
        $this->assertSame(1, DB::table('ref_pendidikan')->count());

        // Deklarasi CREATE TABLE yang terpotong sebelum ';' juga ditolak tanpa menyimpan data tabel pertama.
        DB::table('ref_pendidikan')->delete();
        $truncatedDdlSql = $this->tempDir.'/truncated_ddl.sql';
        File::put(
            $truncatedDdlSql,
            "INSERT INTO `ref_pendidikan` VALUES (1,'S2','1','2020-01-01 00:00:00',NULL,'{$activeDeleted}',1);\n"
            ."CREATE TABLE `ref_pekerjaan` (\n  `id` int NOT NULL"
        );

        try {
            $importer->importFromSqlFile($truncatedDdlSql);
            $this->fail('Impor penuh seharusnya menolak statement CREATE TABLE yang terpotong.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('ref_pekerjaan', $exception->getMessage());
        }

        $this->assertSame(0, DB::table('ref_pendidikan')->count());
    }

    public function test_rejects_dump_truncated_after_opening_lock_tables_without_closing_unlock_tables(): void
    {
        $activeDeleted = DeletedMarker::ACTIVE_DATETIME;
        $importer = new SimrsSqlBackupImporter(SimrsBasicDataAndRegionBackupImporter::TABLE_COLUMNS);

        $subsetColumns = array_intersect_key(
            SimrsBasicDataAndRegionBackupImporter::TABLE_COLUMNS,
            array_flip(['ref_pendidikan', 'ref_pekerjaan']),
        );
        $subsetImporter = new SimrsSqlBackupImporter($subsetColumns);

        // Kasus 1: Tabel 1 lengkap dengan UNLOCK TABLES, lalu file berhenti tepat setelah membuka LOCK TABLES tabel 2.
        $truncatedAfterLockSql = $this->tempDir.'/truncated_after_lock_tables.sql';
        File::put(
            $truncatedAfterLockSql,
            "LOCK TABLES `ref_pendidikan` WRITE;\n"
            ."INSERT INTO `ref_pendidikan` VALUES (1,'S1','1','2020-01-01 00:00:00',NULL,'{$activeDeleted}',1);\n"
            ."UNLOCK TABLES;\n\n"
            ."LOCK TABLES `ref_pekerjaan` WRITE;\n"
        );

        try {
            $subsetImporter->importFromSqlFile($truncatedAfterLockSql);
            $this->fail('Impor penuh seharusnya menolak dump yang putus tepat setelah LOCK TABLES tanpa UNLOCK TABLES.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('ref_pekerjaan', $exception->getMessage());
            $this->assertStringContainsString('UNLOCK TABLES', $exception->getMessage());
        }
        $this->assertSame(0, DB::table('ref_pendidikan')->count());

        // Jalur streaming/extract juga wajib menolak dump dengan blok LOCK TABLES yang belum ditutup.
        try {
            $subsetImporter->extractRowsFromSql($truncatedAfterLockSql);
            $this->fail('extractRowsFromSql seharusnya menolak blok LOCK TABLES tanpa UNLOCK TABLES.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('UNLOCK TABLES', $exception->getMessage());
        }

        // Kasus 2: Tabel 2 sempat CREATE TABLE lalu berhenti tepat setelah LOCK TABLES + DISABLE KEYS tanpa UNLOCK TABLES.
        $truncatedAfterCreateAndLockSql = $this->tempDir.'/truncated_after_create_and_lock.sql';
        File::put(
            $truncatedAfterCreateAndLockSql,
            "CREATE TABLE `ref_pendidikan` (`id` int NOT NULL);\n"
            ."LOCK TABLES `ref_pendidikan` WRITE;\n"
            ."INSERT INTO `ref_pendidikan` VALUES (1,'D4','1','2020-01-01 00:00:00',NULL,'{$activeDeleted}',1);\n"
            ."UNLOCK TABLES;\n\n"
            ."CREATE TABLE `ref_pekerjaan` (`id` int NOT NULL);\n"
            ."LOCK TABLES `ref_pekerjaan` WRITE;\n"
            ."/*!40000 ALTER TABLE `ref_pekerjaan` DISABLE KEYS */;\n"
        );

        try {
            $subsetImporter->importFromSqlFile($truncatedAfterCreateAndLockSql);
            $this->fail('Impor penuh seharusnya menolak dump yang berhenti di dalam blok LOCK TABLES meski CREATE TABLE sudah selesai.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('ref_pekerjaan', $exception->getMessage());
        }
        $this->assertSame(0, DB::table('ref_pendidikan')->count());

        // Kasus 3: INSERT selesai di dalam blok LOCK TABLES, tetapi file berhenti sebelum UNLOCK TABLES.
        $truncatedBeforeUnlockAfterInsertSql = $this->tempDir.'/truncated_before_unlock_after_insert.sql';
        File::put(
            $truncatedBeforeUnlockAfterInsertSql,
            "LOCK TABLES `ref_pendidikan` WRITE;\n"
            ."INSERT INTO `ref_pendidikan` VALUES (1,'S1','1','2020-01-01 00:00:00',NULL,'{$activeDeleted}',1);\n"
            ."UNLOCK TABLES;\n\n"
            ."LOCK TABLES `ref_pekerjaan` WRITE;\n"
            ."INSERT INTO `ref_pekerjaan` VALUES (1,'PNS','1','2020-01-01 00:00:00',NULL,'{$activeDeleted}',1);\n"
        );

        try {
            $subsetImporter->importFromSqlFile($truncatedBeforeUnlockAfterInsertSql);
            $this->fail('Impor penuh seharusnya menolak blok LOCK TABLES yang berhenti sebelum UNLOCK TABLES.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('ref_pekerjaan', $exception->getMessage());
        }
        $this->assertSame(0, DB::table('ref_pendidikan')->count());
        $this->assertSame(0, DB::table('ref_pekerjaan')->count());

        // Kasus 4: Statement UNLOCK TABLES terpotong sebelum tanda ';' juga harus ditolak.
        $truncatedUnlockStatementSql = $this->tempDir.'/truncated_unlock_statement.sql';
        File::put(
            $truncatedUnlockStatementSql,
            "LOCK TABLES `ref_pendidikan` WRITE;\n"
            ."INSERT INTO `ref_pendidikan` VALUES (1,'S1','1','2020-01-01 00:00:00',NULL,'{$activeDeleted}',1);\n"
            ."UNLOCK TABLES;\n\n"
            ."LOCK TABLES `ref_pekerjaan` WRITE;\n"
            .'UNLOCK TABLES'
        );

        try {
            $subsetImporter->importFromSqlFile($truncatedUnlockStatementSql);
            $this->fail('Importer seharusnya menolak UNLOCK TABLES yang terpotong sebelum titik koma.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('UNLOCK TABLES', $exception->getMessage());
        }
        $this->assertSame(0, DB::table('ref_pendidikan')->count());

        // Kasus 5: Statement LOCK TABLES pada satu baris dengan UNLOCK TABLES yang lengkap tetap diterima,
        // begitu pula komentar blok `/* LOCK TABLES ... */` tidak memicu false positive.
        $validCompactLocksSql = $this->tempDir.'/valid_compact_locks.sql';
        File::put(
            $validCompactLocksSql,
            "/*\nLOCK TABLES `ref_pekerjaan` WRITE;\n*/\n"
            ."LOCK TABLES `ref_pendidikan` WRITE;\n"
            ."INSERT INTO `ref_pendidikan` VALUES (1,'S3','1','2020-01-01 00:00:00',NULL,'{$activeDeleted}',1);\n"
            ."UNLOCK TABLES;\n"
            ."LOCK TABLES `ref_pekerjaan` WRITE; UNLOCK TABLES;\n"
        );

        $counts = $subsetImporter->importFromSqlFile($validCompactLocksSql);
        $this->assertSame([
            'ref_pendidikan' => 1,
            'ref_pekerjaan' => 0,
        ], $counts);
        $this->assertSame(1, DB::table('ref_pendidikan')->count());

        // Kasus 6: Dua blok LOCK TABLES berturut-turut tanpa penutup UNLOCK TABLES di antaranya ditolak.
        DB::table('ref_pendidikan')->delete();
        $missingBetweenLocksSql = $this->tempDir.'/missing_unlock_between_tables.sql';
        File::put(
            $missingBetweenLocksSql,
            "LOCK TABLES `ref_pendidikan` WRITE;\n"
            ."INSERT INTO `ref_pendidikan` VALUES (1,'S1','1','2020-01-01 00:00:00',NULL,'{$activeDeleted}',1);\n\n"
            ."LOCK TABLES `ref_pekerjaan` WRITE;\n"
            ."UNLOCK TABLES;\n"
        );

        try {
            $subsetImporter->importFromSqlFile($missingBetweenLocksSql);
            $this->fail('Importer seharusnya menolak LOCK TABLES baru saat blok LOCK TABLES sebelumnya belum ditutup UNLOCK TABLES.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('ref_pendidikan', $exception->getMessage());
            $this->assertStringContainsString('UNLOCK TABLES', $exception->getMessage());
        }
        $this->assertSame(0, DB::table('ref_pendidikan')->count());

        // Kasus 7: Impor penuh pada instance penuh ($importer) juga menolak LOCK TABLES sebelum UNLOCK TABLES.
        $this->expectException(RuntimeException::class);
        $importer->importFromSqlFile($truncatedAfterLockSql);
    }
}
