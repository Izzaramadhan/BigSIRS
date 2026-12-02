<?php

namespace App\Support;

use Generator;

/**
 * Mengimpor data Data Dasar & Wilayah SIMRS (`ref_*`) secara idempoten dari file backup SQL
 * atau koneksi legacy ke koneksi utama aplikasi.
 */
final class SimrsBasicDataAndRegionBackupImporter
{
    /**
     * Urutan kolom persis sesuai `CREATE TABLE` pada dump backup SIMRS.
     *
     * @var array<string, list<string>>
     */
    public const array TABLE_COLUMNS = [
        'ref_pendidikan' => ['id', 'pendidikan', 'status', 'created_at', 'updated_at', 'deleted_at', 'id_user'],
        'ref_pekerjaan' => ['id', 'pekerjaan', 'status', 'created_at', 'updated_at', 'deleted_at', 'id_user'],
        'ref_jabatan' => ['id', 'jabatan', 'deskripsi', 'status', 'created_at', 'updated_at', 'deleted_at', 'id_user', 'kode'],
        'ref_jenis_layanan' => ['id', 'nama', 'created_at', 'updated_at', 'deleted_at', 'id_user', 'status', 'tipe'],
        'ref_jenis_diet' => ['id', 'nama', 'deskripsi', 'status', 'created_at', 'updated_at', 'deleted_at', 'id_user'],
        'ref_jenis_kegiatan' => ['id', 'id_user', 'parent_id', 'nama', 'status', 'created_at', 'updated_at', 'deleted_at', 'tipe'],
        'ref_jenis_surat' => ['id', 'nama', 'deskripsi', 'status', 'created_at', 'updated_at', 'deleted_at', 'id_user', 'resource'],
        'ref_penanganan_lanjutan' => ['id', 'kode', 'nama', 'status', 'created_at', 'updated_at', 'deleted_at', 'id_user', 'kode_inacbg'],
        'ref_jenis_asuransi' => ['id', 'jenis_asuransi', 'pemerintah', 'status', 'created_at', 'updated_at', 'deleted_at', 'id_user', 'type', 'id_inacbg', 'kode'],
        'ref_provinsi' => ['id', 'nama', 'kode_provinsi', 'created_at', 'updated_at', 'deleted_at', 'status', 'id_user'],
        'ref_kabupaten' => ['id', 'id_provinsi', 'nama', 'kode_kabupaten', 'created_at', 'updated_at', 'deleted_at', 'id_user', 'status'],
        'ref_kecamatan' => ['id', 'id_kabupaten', 'nama', 'kode_kecamatan', 'created_at', 'updated_at', 'deleted_at', 'id_user', 'status'],
        'ref_kelurahan' => ['id', 'kode_kelurahan', 'id_kecamatan', 'nama', 'status', 'created_at', 'updated_at', 'deleted_at', 'id_user'],
    ];

    /**
     * @param  list<string>|null  $onlyTables
     * @return array<string, int>
     */
    public function importFromSqlFile(string $sqlPath, ?string $targetConnection = null, ?array $onlyTables = null): array
    {
        return $this->importer($onlyTables)->importFromSqlFile($sqlPath, $targetConnection, $onlyTables);
    }

    /**
     * @param  list<string>|null  $onlyTables
     * @return array<string, int>
     */
    public function importFromConnection(string $sourceConnection, ?string $targetConnection = null, ?array $onlyTables = null): array
    {
        return $this->importer($onlyTables)->importFromConnection($sourceConnection, $targetConnection, $onlyTables);
    }

    /**
     * @param  list<string>|null  $onlyTables
     * @return Generator<string, array<string, mixed>, mixed, void>
     */
    public function streamRowsFromSql(string $sqlPath, ?array $onlyTables = null): Generator
    {
        return $this->importer($onlyTables)->streamRowsFromSql($sqlPath, $onlyTables);
    }

    /**
     * @param  list<string>|null  $onlyTables
     * @return array<string, array<int, array<string, mixed>>>
     */
    public function extractRowsFromSql(string $sqlPath, ?array $onlyTables = null): array
    {
        return $this->importer($onlyTables)->extractRowsFromSql($sqlPath, $onlyTables);
    }

    /**
     * @param  list<string>|null  $onlyTables
     */
    private function importer(?array $onlyTables = null): SimrsSqlBackupImporter
    {
        $defaultConnection = SimrsBasicDataConnection::name();
        if ($onlyTables !== null && $onlyTables !== []) {
            $firstRegion = array_intersect($onlyTables, ['ref_provinsi', 'ref_kabupaten', 'ref_kecamatan', 'ref_kelurahan']);
            $firstBasic = array_intersect($onlyTables, [
                'ref_pendidikan', 'ref_pekerjaan', 'ref_jabatan', 'ref_jenis_layanan',
                'ref_jenis_diet', 'ref_jenis_kegiatan', 'ref_jenis_surat',
                'ref_penanganan_lanjutan', 'ref_jenis_asuransi',
            ]);
            if ($firstRegion !== [] && $firstBasic === []) {
                $defaultConnection = SimrsRegionConnection::name();
            }
        }

        return new SimrsSqlBackupImporter(self::TABLE_COLUMNS, $defaultConnection);
    }
}
