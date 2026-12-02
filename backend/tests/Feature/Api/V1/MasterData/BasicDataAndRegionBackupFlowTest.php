<?php

namespace Tests\Feature\Api\V1\MasterData;

use App\Models\User;
use App\Support\LegacyAccess;
use App\Support\SimrsBasicDataAndRegionBackupImporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class BasicDataAndRegionBackupFlowTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private string $backupSqlPath;

    private string $tempDir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->admin()->create([
            'username' => 'basic_data_admin',
        ]);
        $this->backupSqlPath = base_path('../database/backup_db_simrs_masking-202609101406.sql');
        $this->tempDir = storage_path('framework/testing/basic-data-backup-subset');
    }

    protected function tearDown(): void
    {
        if (File::isDirectory($this->tempDir)) {
            File::deleteDirectory($this->tempDir);
        }

        LegacyAccess::clearCache();
        parent::tearDown();
    }

    public function test_rejects_legacy_connection_as_import_target(): void
    {
        Config::set('database.connections.legacy', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
        ]);

        $this->artisan('simrs:import-basic-data-and-regions', [
            '--connection' => 'legacy',
        ])->assertExitCode(1);
    }

    public function test_imports_simrs_backup_data_idempotently_and_enforces_crud_lookups_and_delete_protection(): void
    {
        if (! is_file($this->backupSqlPath)) {
            $this->markTestSkipped('File backup SQL lokal tidak ditemukan di database/backup_db_simrs_masking-202609101406.sql.');
        }

        // Impor tabel Data Dasar dan Provinsi-Kabupaten-Kecamatan langsung dari backup lokal (idempoten).
        $nonVillageTables = 'ref_pendidikan,ref_pekerjaan,ref_jabatan,ref_jenis_layanan,ref_jenis_diet,ref_jenis_kegiatan,ref_jenis_surat,ref_penanganan_lanjutan,ref_jenis_asuransi,ref_provinsi,ref_kabupaten,ref_kecamatan';

        $this->artisan('simrs:import-basic-data-and-regions', [
            '--path' => $this->backupSqlPath,
            '--only' => $nonVillageTables,
        ])->assertExitCode(0);

        $this->artisan('simrs:import-basic-data-and-regions', [
            '--path' => $this->backupSqlPath,
            '--only' => $nonVillageTables,
        ])->assertExitCode(0);

        // Ekstrak sampel baris ref_kelurahan dari dump nyata lalu impor via Artisan command.
        $extractedVillages = app(SimrsBasicDataAndRegionBackupImporter::class)
            ->extractRowsFromSql($this->backupSqlPath, ['ref_kelurahan'])['ref_kelurahan'] ?? [];
        $this->assertNotEmpty($extractedVillages);

        File::ensureDirectoryExists($this->tempDir);
        $villageSubsetSql = $this->tempDir.'/villages_subset.sql';
        $sampleRows = array_slice(
            array_values(array_filter(
                $extractedVillages,
                static fn (array $row): bool => (string) ($row['id_kecamatan'] ?? '') === '1101010',
            )),
            0,
            3,
        );
        $this->assertNotEmpty($sampleRows);

        $tuples = array_map(
            static fn (array $r): string => sprintf(
                "(%d,'%s','%s','%s',%d,'2018-05-24 11:43:23','2018-05-24 11:43:23','0000-00-00 00:00:00',NULL)",
                (int) $r['id'],
                addslashes((string) ($r['kode_kelurahan'] ?? '')),
                addslashes((string) ($r['id_kecamatan'] ?? '')),
                addslashes((string) ($r['nama'] ?? '')),
                (int) ($r['status'] ?? 1),
            ),
            $sampleRows,
        );
        File::put($villageSubsetSql, 'INSERT INTO `ref_kelurahan` VALUES '.implode(',', $tuples).";\n");

        $this->artisan('simrs:import-basic-data-and-regions', [
            '--path' => $villageSubsetSql,
            '--only' => 'ref_kelurahan',
        ])->assertExitCode(0);

        // Pastikan data backup lama muncul di API master data dan lookups.
        $this->actingAs($this->user)
            ->getJson('/api/v1/master-data/educations?search=SMA')
            ->assertOk()
            ->assertJsonFragment(['name' => 'SMA']);

        $this->actingAs($this->user)
            ->getJson('/api/v1/lookups/guarantors?search=UMUM')
            ->assertOk()
            ->assertJsonFragment(['name' => 'UMUM', 'type' => 'self_pay']);

        $this->actingAs($this->user)
            ->getJson('/api/v1/lookups/villages?district_id=1101010')
            ->assertOk()
            ->assertJsonFragment(['district_id' => '1101010']);

        // Tambah Kabupaten & Kecamatan baru lalu pastikan kode PK string otomatis bekerja.
        $regencyCreate = $this->actingAs($this->user)
            ->postJson('/api/v1/master-data/regencies', [
                'province_id' => 11,
                'code' => '1199',
                'name' => 'KABUPATEN BARU SIMRS',
                'is_active' => true,
            ])
            ->assertCreated();
        $newRegencyId = (string) $regencyCreate->json('data.id');
        $this->assertNotSame('', $newRegencyId);

        $districtCreate = $this->actingAs($this->user)
            ->postJson('/api/v1/master-data/districts', [
                'regency_id' => $newRegencyId,
                'code' => '1199010',
                'name' => 'KECAMATAN BARU SIMRS',
                'is_active' => true,
            ])
            ->assertCreated();
        $newDistrictId = (string) $districtCreate->json('data.id');
        $this->assertSame($newRegencyId, (string) $districtCreate->json('data.regency_id'));

        $this->actingAs($this->user)
            ->postJson('/api/v1/master-data/villages', [
                'district_id' => $newDistrictId,
                'code' => '1199010001',
                'name' => 'DESA BARU SIMRS',
                'is_active' => true,
            ])
            ->assertCreated();

        // Penghapusan Kabupaten yang masih punya Kecamatan ditolak dengan 409.
        $this->actingAs($this->user)
            ->deleteJson("/api/v1/master-data/regencies/{$newRegencyId}")
            ->assertStatus(409);

        // Validasi panjang jenis asuransi mengikuti skema SIMRS ref_jenis_asuransi (maks 50).
        $this->actingAs($this->user)
            ->postJson('/api/v1/master-data/guarantors', [
                'code' => 'ASR-LIMIT',
                'name' => str_repeat('N', 51),
                'type' => 'private_insurance',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['name']);
    }
}
