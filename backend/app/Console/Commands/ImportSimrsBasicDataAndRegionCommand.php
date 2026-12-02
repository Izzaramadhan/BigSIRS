<?php

namespace App\Console\Commands;

use App\Support\SimrsBackupImportTargetGuard;
use App\Support\SimrsBasicDataAndRegionBackupImporter;
use Illuminate\Console\Command;

class ImportSimrsBasicDataAndRegionCommand extends Command
{
    protected $signature = 'simrs:import-basic-data-and-regions
        {--path= : Path file dump SQL backup SIMRS (default database/backup_db_simrs_masking-202609101406.sql)}
        {--from-legacy : Salin langsung dari koneksi DB legacy (`simrs_legacy`) ke koneksi aplikasi target}
        {--connection= : Nama koneksi database aplikasi target (dibatasi pada koneksi utama aplikasi)}
        {--only= : Daftar tabel ref_* dipisahkan koma (opsional)}';

    protected $description = 'Impor data Data Dasar & Wilayah SIMRS (`ref_*`) ke database aplikasi secara idempoten';

    public function handle(SimrsBasicDataAndRegionBackupImporter $importer): int
    {
        $resolvedTarget = SimrsBackupImportTargetGuard::resolve($this->option('connection'));

        if (! SimrsBackupImportTargetGuard::isAllowed($resolvedTarget)) {
            $this->error(
                "Tujuan impor ditolak: koneksi [{$resolvedTarget}] bukan koneksi utama aplikasi yang diizinkan."
            );

            return self::FAILURE;
        }

        $onlyOption = $this->option('only');
        $onlyTables = is_string($onlyOption) && trim($onlyOption) !== ''
            ? array_values(array_filter(array_map('trim', explode(',', $onlyOption))))
            : null;

        if ((bool) $this->option('from-legacy')) {
            $counts = $importer->importFromConnection('legacy', $resolvedTarget, $onlyTables);
        } else {
            $customPath = $this->option('path');
            $sqlPath = is_string($customPath) && $customPath !== ''
                ? $customPath
                : base_path('../database/backup_db_simrs_masking-202609101406.sql');

            $counts = $importer->importFromSqlFile($sqlPath, $resolvedTarget, $onlyTables);
        }

        $this->info("Impor Data Dasar & Wilayah SIMRS selesai ke koneksi [{$resolvedTarget}]:");

        foreach ($counts as $table => $count) {
            $this->line("- {$table}: {$count} baris");
        }

        return self::SUCCESS;
    }
}
