<?php

namespace App\Console\Commands;

use App\Support\FacilitySchemaLengthAudit;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class AuditFacilityLengthsCommand extends Command
{
    protected $signature = 'simrs:audit-facility-lengths
        {--connection= : Nama koneksi database yang diaudit (default koneksi aplikasi)}
        {--simrs : Audit tabel ref_* SIMRS alih-alih tabel pra-migrasi}
        {--json : Keluarkan laporan lengkap dalam format JSON}
        {--output= : Simpan laporan ke path file (.json atau .md)}
        {--fail-on-overflow : Kembalikan kode keluar gagal (1) bila ada baris melebihi batas}';

    protected $description = 'Laporkan baris cluster fasilitas yang melebihi batas panjang kolom SIMRS sebelum migrasi';

    public function handle(FacilitySchemaLengthAudit $auditor): int
    {
        $requestedConnection = $this->option('connection');
        $connection = is_string($requestedConnection) && $requestedConnection !== ''
            ? $requestedConnection
            : null;

        $report = (bool) $this->option('simrs')
            ? $auditor->auditSimrsTables($connection)
            : $auditor->auditPreMigration($connection);

        $outputPath = $this->option('output');
        if (is_string($outputPath) && $outputPath !== '') {
            File::ensureDirectoryExists(dirname($outputPath));
            $content = str_ends_with(strtolower($outputPath), '.json')
                ? (string) json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)
                : $auditor->toMarkdown($report);
            File::put($outputPath, $content);
        }

        if ((bool) $this->option('json')) {
            $this->line((string) json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        } else {
            $this->renderConsoleSummary($report);
        }

        if ((bool) $this->option('fail-on-overflow') && ($report['overflow_count'] > 0 || $report['collision_risks'] !== [])) {
            return self::FAILURE;
        }

        return self::SUCCESS;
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
    private function renderConsoleSummary(array $report): void
    {
        $tables = $report['checked_tables'] !== [] ? implode(', ', $report['checked_tables']) : 'tidak ada';
        $this->info("Audit panjang kolom ({$report['scope']}) pada koneksi [{$report['connection']}]");
        $this->line("Tabel diperiksa: {$tables} | Total baris: {$report['total_rows_checked']} | Melebihi batas: {$report['overflow_count']}");

        if ($report['overflows'] !== []) {
            $this->table(
                ['Tabel', 'Kolom', 'Target SIMRS', 'ID', 'Panjang / Maks', 'Terhapus', 'Nilai Asli', 'Hasil Potong'],
                array_map(static fn (array $row): array => [
                    $row['source_table'],
                    $row['source_column'],
                    "{$row['target_table']}.{$row['target_column']}",
                    (string) $row['id'],
                    "{$row['actual_length']} / {$row['max_length']}",
                    $row['is_soft_deleted'] ? 'Ya' : 'Tidak',
                    $row['value'],
                    $row['truncated_value'],
                ], $report['overflows']),
            );
        }

        foreach ($report['collision_risks'] as $collision) {
            $ids = implode(', ', $collision['row_ids']);
            $this->warn(
                "Risiko tabrakan kode pada {$collision['source_table']}.{$collision['source_column']} "
                ."(potongan '{$collision['truncated_key']}') untuk ID: [{$ids}]"
            );
        }
    }
}
