<?php

namespace Tests\Unit\Support;

use App\Support\FacilitySchemaLengthAudit;
use App\Support\SimrsSchemaLengthAudit;
use Illuminate\Database\SQLiteConnection;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use PDO;
use Tests\TestCase;

class SimrsSchemaLengthAuditTest extends TestCase
{
    public function test_mysql_driver_evaluates_collisions_via_target_column_collation_weight_string(): void
    {
        $capturedQueries = [];

        DB::extend('mysql_audit_sim', static function (array $config, string $name) use (&$capturedQueries): SQLiteConnection {
            $pdo = new PDO('sqlite::memory:');
            $pdo->exec('CREATE TABLE rooms (id INTEGER PRIMARY KEY, code VARCHAR(50), deleted_at DATETIME NULL)');
            $pdo->exec('CREATE TABLE ref_kamar (id INTEGER PRIMARY KEY, kode VARCHAR(10))');
            $pdo->exec("INSERT INTO rooms (id, code, deleted_at) VALUES (1, 'KMR-CAFE', NULL), (2, 'KMR-CAFÉ', NULL), (3, 'KMR-01', NULL), (4, 'KMR-01   ', NULL)");

            return new class($pdo, ':memory:', '', $config, $capturedQueries) extends SQLiteConnection
            {
                /** @var list<array{sql: string, bindings: array<int|string, mixed>}> */
                private array $log;

                /**
                 * @param  list<array{sql: string, bindings: array<int|string, mixed>}>  $log
                 */
                public function __construct(PDO $pdo, string $database, string $tablePrefix, array $config, array &$log)
                {
                    parent::__construct($pdo, $database, $tablePrefix, $config);
                    $this->log = &$log;
                }

                public function selectOne($query, $bindings = [], $useReadPdo = true): mixed
                {
                    $this->log[] = ['sql' => $query, 'bindings' => $bindings];

                    if (str_contains($query, 'information_schema.COLUMNS')) {
                        $configuredCollation = (string) config('database.connections.mysql_audit_sim.target_column_collation', 'utf8mb4_unicode_ci');

                        return (object) [
                            'charset_name' => 'utf8mb4',
                            'collation_name' => $configuredCollation,
                        ];
                    }

                    if (str_contains($query, 'is_pad_space')) {
                        $isPadSpace = ! str_contains($query, '_0900_') && ! str_contains($query, 'COLLATE binary');

                        return (object) ['is_pad_space' => $isPadSpace ? 1 : 0];
                    }

                    if (str_contains($query, '@@collation_connection')) {
                        return (object) [
                            'charset_name' => 'utf8mb4',
                            'collation_name' => 'utf8mb4_unicode_ci',
                        ];
                    }

                    return parent::selectOne($query, $bindings, $useReadPdo);
                }

                /**
                 * @return array<int, mixed>
                 */
                public function select($query, $bindings = [], $useReadPdo = true, array $fetchUsing = []): array
                {
                    $this->log[] = ['sql' => $query, 'bindings' => $bindings];

                    if (str_contains($query, 'WEIGHT_STRING(')) {
                        $isAccentSensitive = str_contains($query, '_as_');
                        $rows = [];
                        foreach ($bindings as $idx => $value) {
                            // Simulasikan WEIGHT_STRING MySQL 5.7/8.4 secara persis:
                            // WEIGHT_STRING tetap menyertakan spasi akhir sebagai bobot `0209` jika tidak dipangkas terlebih dahulu!
                            $str = (string) $value;
                            $trimmed = rtrim($str, ' ');
                            $trailingSpaces = strlen($str) - strlen($trimmed);
                            $folded = $isAccentSensitive ? $trimmed : str_replace(['É', 'é'], 'E', $trimmed);
                            $rows[] = (object) [
                                'idx' => $idx,
                                'weight_key' => bin2hex(strtolower($folded)).str_repeat('0209', $trailingSpaces),
                            ];
                        }

                        return $rows;
                    }

                    return parent::select($query, $bindings, $useReadPdo, $fetchUsing);
                }
            };
        });

        Config::set('database.connections.mysql_audit_sim', [
            'driver' => 'mysql',
            'charset' => 'utf8mb4',
            'collation' => 'utf8mb4_0900_as_cs',
            'target_column_collation' => 'utf8mb4_unicode_ci',
            'database' => ':memory:',
            'prefix' => '',
        ]);
        Config::set('database.connections.mysql.collation', 'utf8mb4_unicode_ci');

        $rules = [
            [
                'source_table' => 'rooms',
                'source_column' => 'code',
                'target_table' => 'ref_kamar',
                'target_column' => 'kode',
                'max_length' => 10,
                'check_collision' => true,
            ],
        ];

        try {
            $report = (new SimrsSchemaLengthAudit)->run($rules, 'mysql_audit_sim', 'pre_migration');

            $this->assertCount(2, $report['collision_risks']);
            $this->assertSame('kmr-cafe', $report['collision_risks'][0]['truncated_key']);
            $this->assertSame([1, 2], $report['collision_risks'][0]['row_ids']);
            $this->assertSame('kmr-01', $report['collision_risks'][1]['truncated_key']);
            $this->assertSame([3, 4], $report['collision_risks'][1]['row_ids']);

            $sqlStatements = array_column($capturedQueries, 'sql');
            $this->assertTrue(
                collect($sqlStatements)->contains(fn (string $sql): bool => str_contains($sql, 'information_schema.COLUMNS')),
                'Expected audit to inspect target column collation from information_schema.COLUMNS on MySQL.',
            );
            $this->assertTrue(
                collect($sqlStatements)->contains(fn (string $sql): bool => str_contains($sql, 'WEIGHT_STRING(CONVERT(? USING utf8mb4) COLLATE utf8mb4_unicode_ci)')),
                'Expected audit to evaluate collisions with WEIGHT_STRING using resolved target column collation (utf8mb4_unicode_ci overriding connection config utf8mb4_0900_as_cs).',
            );

            // Uji pula kolasi NO PAD (utf8mb4_0900_as_cs): spasi akhir dan aksen tidak dianggap bertabrakan.
            Config::set('database.connections.mysql_audit_sim.target_column_collation', 'utf8mb4_0900_as_cs');
            $noPadReport = (new SimrsSchemaLengthAudit)->run($rules, 'mysql_audit_sim', 'pre_migration');
            $this->assertSame([], $noPadReport['collision_risks']);
        } finally {
            DB::purge('mysql_audit_sim');
        }
    }

    public function test_accent_and_german_sharp_s_and_nfd_combining_accents_collide_under_utf8mb4_unicode_ci(): void
    {
        Config::set('database.connections.sqlite_audit_test', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
        ]);
        DB::purge('sqlite_audit_test');
        DB::connection('sqlite_audit_test')->statement('CREATE TABLE rooms (id INTEGER PRIMARY KEY, code VARCHAR(50), deleted_at DATETIME NULL)');
        DB::connection('sqlite_audit_test')->table('rooms')->insert([
            ['id' => 1, 'code' => 'KMR-STRAß', 'deleted_at' => null],
            ['id' => 2, 'code' => 'KMR-STRASS', 'deleted_at' => null],
            ['id' => 3, 'code' => "KMR-CAF\u{0065}\u{0301}", 'deleted_at' => null], // NFD e + combining acute
            ['id' => 4, 'code' => 'KMR-CAFE', 'deleted_at' => null],
        ]);

        try {
            Config::set('database.connections.mysql.collation', 'utf8mb4_unicode_ci');
            $report = (new FacilitySchemaLengthAudit)->auditPreMigration('sqlite_audit_test', ['rooms']);

            $this->assertCount(2, $report['collision_risks']);
            $this->assertSame('kmr-strass', $report['collision_risks'][0]['truncated_key']);
            $this->assertSame([1, 2], $report['collision_risks'][0]['row_ids']);
            $this->assertSame('kmr-cafe', $report['collision_risks'][1]['truncated_key']);
            $this->assertSame([3, 4], $report['collision_risks'][1]['row_ids']);
        } finally {
            DB::purge('sqlite_audit_test');
        }
    }
}
