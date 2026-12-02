<?php

namespace App\Console\Commands;

use App\Support\LegacyUserPermissionMapper;
use Illuminate\Console\Command;

/**
 * Memetakan role dan izin Master Data akun lama secara massal dari data user/grup SIMRS.
 */
class MapLegacyUserPermissionsCommand extends Command
{
    protected $signature = 'simrs:map-legacy-permissions
        {--dry-run : Simulasikan pemetaan tanpa mengubah tabel users}
        {--force : Timpa kolom permissions walau sebelumnya sudah terisi}';

    protected $description = 'Petakan akun lama (role alias SIMRS atau tbl_user_group) ke role kanonik dan permissions eksplisit';

    public function handle(LegacyUserPermissionMapper $mapper): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $force = (bool) $this->option('force');

        $summary = $mapper->syncAll($dryRun, $force);

        $this->info(sprintf(
            '[%s] scanned=%d updated=%d revoked=%d unchanged=%d skipped=%d unmapped=%d',
            $dryRun ? 'DRY-RUN' : 'APPLIED',
            $summary['scanned'],
            $summary['updated'],
            $summary['revoked'],
            $summary['unchanged'],
            $summary['skipped'],
            $summary['unmapped']
        ));

        $rows = array_values(array_filter(
            $summary['details'],
            static fn (array $row): bool => in_array($row['status'], ['updated', 'revoked'], true)
        ));

        if ($rows !== []) {
            $this->table(
                ['User ID', 'Username', 'Status', 'Role Lama', 'Role Baru', 'Sumber', 'Grup'],
                array_map(static fn (array $r): array => [
                    $r['user_id'],
                    $r['username'],
                    $r['status'],
                    $r['old_role'] ?? '-',
                    $r['new_role'] ?? '-',
                    $r['source'] ?? '-',
                    $r['group_name'] ?? '-',
                ], $rows)
            );
        }

        return self::SUCCESS;
    }
}
