<?php

namespace App\Console\Commands;

use App\Support\SimrsBackupImportTargetGuard;
use App\Support\SimrsFacilityBackupImporter;
use Illuminate\Console\Command;

class ImportSimrsFacilitiesCommand extends Command
{
    protected $signature = 'simrs:import-facilities
        {--path= : Path file dump SQL backup SIMRS (default database/backup_db_simrs_masking-202609101406.sql)}
        {--from-legacy : Salin langsung dari koneksi DB legacy (`simrs_legacy`) ke koneksi aplikasi default}
        {--connection= : Nama koneksi database aplikasi target (dibatasi pada koneksi utama aplikasi)}';

    protected $description = 'Impor data cluster Gedung, Lantai, Bangsal, Kelas, Kamar, dan Bed ke database aplikasi secara idempoten';

    public function handle(SimrsFacilityBackupImporter $importer): int
    {
        $resolvedTarget = SimrsBackupImportTargetGuard::resolve($this->option('connection'));

        if (! SimrsBackupImportTargetGuard::isAllowed($resolvedTarget)) {
            $this->error(
                "Tujuan impor ditolak: koneksi [{$resolvedTarget}] bukan koneksi utama aplikasi yang diizinkan."
            );

            return self::FAILURE;
        }

        if ((bool) $this->option('from-legacy')) {
            $counts = $importer->importFromConnection('legacy', $resolvedTarget);
        } else {
            $customPath = $this->option('path');
            $sqlPath = is_string($customPath) && $customPath !== ''
                ? $customPath
                : base_path('../database/backup_db_simrs_masking-202609101406.sql');

            $counts = $importer->importFromSqlFile($sqlPath, $resolvedTarget);
        }

        $this->info("Impor cluster fasilitas SIMRS selesai ke koneksi [{$resolvedTarget}]:");

        foreach ($counts as $table => $count) {
            $this->line("- {$table}: {$count} baris");
        }

        return self::SUCCESS;
    }
}
