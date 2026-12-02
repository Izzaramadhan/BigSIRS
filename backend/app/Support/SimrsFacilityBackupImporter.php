<?php

namespace App\Support;

use Generator;

/**
 * Mengimpor data fasilitas cluster rawat inap (`ref_gedung`, `ref_lantai`, `ref_bangsal`,
 * `ref_kelas`, `ref_kamar`, `ref_bed`) dari file backup SQL SIMRS secara idempoten.
 */
final class SimrsFacilityBackupImporter
{
    /**
     * Urutan impor mengikuti hierarki induk -> anak dan skema kolom kanonis SIMRS.
     *
     * @var array<string, array<int, string>>
     */
    public const array TABLE_COLUMNS = [
        'ref_gedung' => [
            'id',
            'nama',
            'deskripsi',
            'status',
            'created_at',
            'updated_at',
            'deleted_at',
            'id_user',
        ],
        'ref_lantai' => [
            'id',
            'id_gedung',
            'nama',
            'deskripsi',
            'status',
            'created_at',
            'updated_at',
            'deleted_at',
            'id_user',
        ],
        'ref_bangsal' => [
            'id',
            'id_lantai',
            'kode',
            'nama',
            'deskripsi',
            'status',
            'created_at',
            'updated_at',
            'deleted_at',
            'id_user',
        ],
        'ref_kelas' => [
            'id',
            'nama',
            'deskripsi',
            'harga',
            'status',
            'created_at',
            'updated_at',
            'deleted_at',
            'id_user',
            'kode_aplicares',
            'kode',
            'kode_sirs',
        ],
        'ref_kamar' => [
            'id',
            'kode',
            'id_bangsal',
            'id_kelas',
            'nama',
            'deskripsi',
            'status',
            'created_at',
            'updated_at',
            'deleted_at',
            'id_user',
            'status_update_aplicares',
            'total_bed',
            'total_bed_terpakai',
            'total_bed_kosong',
            'status_update_sirs',
        ],
        'ref_bed' => [
            'id',
            'id_kamar',
            'nama',
            'deskripsi',
            'tersedia',
            'status',
            'created_at',
            'updated_at',
            'deleted_at',
            'id_user',
        ],
    ];

    /**
     * @return array<string, int> Jumlah baris yang di-upsert per tabel `ref_*`.
     */
    public function importFromSqlFile(string $sqlPath, ?string $targetConnection = null): array
    {
        return $this->importer()->importFromSqlFile($sqlPath, $targetConnection);
    }

    /**
     * @return array<string, int> Jumlah baris yang disalin per tabel `ref_*` dari koneksi sumber.
     */
    public function importFromConnection(string $sourceConnection, ?string $targetConnection = null): array
    {
        return $this->importer()->importFromConnection($sourceConnection, $targetConnection);
    }

    /**
     * @return Generator<string, array<string, mixed>, mixed, void>
     */
    public function streamRowsFromSql(string $sqlPath): Generator
    {
        return $this->importer()->streamRowsFromSql($sqlPath);
    }

    /**
     * @return array<string, array<int, array<string, mixed>>>
     */
    public function extractRowsFromSql(string $sqlPath): array
    {
        return $this->importer()->extractRowsFromSql($sqlPath);
    }

    private function importer(): SimrsSqlBackupImporter
    {
        return new SimrsSqlBackupImporter(self::TABLE_COLUMNS, SimrsFacilityConnection::name());
    }
}
