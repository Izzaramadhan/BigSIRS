<?php

namespace App\Console\Commands;

use App\Support\BasicDataAndRegionSchemaLengthAudit;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;

class AuditBasicDataLengthsCommand extends Command
{
    protected $signature = 'simrs:audit-basic-data-lengths
        {--scope=auto : Cakupan audit: auto|pre_migration|simrs}
        {--connection= : Nama koneksi database target (default: database.default)}
        {--output= : Opsional path file Markdown untuk menyimpan laporan}
        {--fail-on-overflow : Kembalikan kode keluar gagal jika ditemukan baris melebihi batas atau risiko tabrakan}';

    protected $description = 'Laporkan baris Data Dasar & Wilayah yang melebihi batas panjang kolom SIMRS atau berisiko bertabrakan';

    public function handle(BasicDataAndRegionSchemaLengthAudit $audit): int
    {
        $connectionOption = $this->option('connection');
        $connection = is_string($connectionOption) && $connectionOption !== ''
            ? $connectionOption
            : (string) config('database.default');

        $scopeOption = (string) $this->option('scope');
        $scope = $scopeOption === 'auto'
            ? $this->detectScope($connection)
            : $scopeOption;

        if (! in_array($scope, ['pre_migration', 'simrs'], true)) {
            $this->error("Cakupan audit tidak dikenal [{$scope}]. Gunakan auto, pre_migration, atau simrs.");

            return self::FAILURE;
        }

        $report = $scope === 'pre_migration'
            ? $audit->auditPreMigration($connection)
            : $audit->auditSimrsTables($connection);

        $markdown = $audit->toMarkdown($report);
        $this->line($markdown);

        $outputOption = $this->option('output');
        if (is_string($outputOption) && $outputOption !== '') {
            File::ensureDirectoryExists(dirname($outputOption));
            File::put($outputOption, $markdown);
            $this->info("Laporan disimpan ke: {$outputOption}");
        }

        if ((bool) $this->option('fail-on-overflow') && ($report['overflow_count'] > 0 || $report['collision_risks'] !== [])) {
            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    private function detectScope(string $connection): string
    {
        $schema = Schema::connection($connection);
        foreach (['educations', 'guarantors', 'provinces', 'regencies', 'districts', 'villages'] as $legacyTable) {
            if ($schema->hasTable($legacyTable)) {
                return 'pre_migration';
            }
        }

        return 'simrs';
    }
}
