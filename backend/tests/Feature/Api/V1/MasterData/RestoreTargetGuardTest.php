<?php

namespace Tests\Feature\Api\V1\MasterData;

use App\Support\LegacyAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RestoreTargetGuardTest extends TestCase
{
    use RefreshDatabase;

    private string $backupSqlPath;

    protected function setUp(): void
    {
        parent::setUp();

        $this->backupSqlPath = base_path('../database/backup_db_simrs_masking-202609101406.sql');
    }

    protected function tearDown(): void
    {
        LegacyAccess::clearCache();
        parent::tearDown();
    }

    public function test_import_facilities_command_rejects_legacy_or_unknown_target_connections(): void
    {
        $this->artisan('simrs:import-facilities', [
            '--connection' => 'legacy',
            '--path' => $this->backupSqlPath,
        ])->assertExitCode(1);

        $this->artisan('simrs:import-facilities', [
            '--connection' => 'production_replica',
            '--path' => $this->backupSqlPath,
        ])->assertExitCode(1);
    }

    public function test_import_facilities_command_never_writes_to_legacy_even_when_legacy_schema_is_active(): void
    {
        if (! is_file($this->backupSqlPath)) {
            $this->markTestSkipped('File backup SQL lokal tidak ditemukan.');
        }

        Config::set('database.connections.legacy', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
        ]);
        DB::purge('legacy');
        LegacyAccess::clearCache();

        $legacy = DB::connection('legacy');
        foreach (['ref_gedung', 'ref_lantai', 'ref_bangsal', 'ref_kelas', 'ref_kamar', 'ref_bed'] as $table) {
            $legacy->statement("CREATE TABLE {$table} (id INTEGER PRIMARY KEY AUTOINCREMENT, nama VARCHAR(100) NULL)");
        }

        try {
            $this->artisan('simrs:import-facilities', ['--path' => $this->backupSqlPath])
                ->assertExitCode(0);

            $this->assertGreaterThan(0, DB::connection()->table('ref_kamar')->count());
            $this->assertSame(0, $legacy->table('ref_kamar')->count());
        } finally {
            foreach (['ref_bed', 'ref_kamar', 'ref_kelas', 'ref_bangsal', 'ref_lantai', 'ref_gedung'] as $table) {
                $legacy->statement("DROP TABLE IF EXISTS {$table}");
            }
            LegacyAccess::clearCache();
        }
    }
}
