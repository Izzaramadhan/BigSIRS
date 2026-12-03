<?php

namespace App\Console\Commands;

use App\Support\LegacyUserPermissionMapper;
use Illuminate\Console\Command;
use InvalidArgumentException;

/**
 * Memetakan role dan izin Master Data akun lama secara massal dari data user/grup SIMRS.
 */
class MapLegacyUserPermissionsCommand extends Command
{
    protected $signature = 'simrs:map-legacy-permissions
        {--dry-run : Simulasikan pemetaan tanpa mengubah tabel users}
        {--force : Timpa kolom permissions walau sebelumnya sudah terisi}
        {--approve-local=* : Verifikasi username berstatus needs_review sebagai akun lokal sah (user_role)}
        {--revoke-review=* : Cabut hak akses username berstatus needs_review sebagai akun SIMRS nonaktif/terhapus}
        {--fail-on-review : Kembalikan kode keluar gagal (1) bila masih ada akun berstatus needs_review}';

    protected $description = 'Petakan akun lama (role alias SIMRS atau tbl_user_group) ke role kanonik dan permissions eksplisit';

    public function handle(LegacyUserPermissionMapper $mapper): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $force = (bool) $this->option('force');
        $failOnReview = (bool) $this->option('fail-on-review');
        /** @var list<string> $approveLocal */
        $approveLocal = array_values(array_filter((array) $this->option('approve-local'), 'is_string'));
        /** @var list<string> $revokeReview */
        $revokeReview = array_values(array_filter((array) $this->option('revoke-review'), 'is_string'));

        if ($approveLocal !== [] || $revokeReview !== []) {
            try {
                $resolved = $mapper->resolveNeedsReviewAccounts($approveLocal, $revokeReview, $dryRun);
            } catch (InvalidArgumentException $exception) {
                $this->error($exception->getMessage());

                return self::FAILURE;
            }

            $prefix = $dryRun ? 'DRY-RUN' : 'APPLIED';
            if ($resolved['approved'] !== []) {
                $approvedNames = implode(', ', array_column($resolved['approved'], 'username'));
                $this->info("[{$prefix}] Diverifikasi sebagai akun lokal sah (user_role): {$approvedNames}");
            }
            if ($resolved['revoked'] !== []) {
                $revokedNames = implode(', ', array_column($resolved['revoked'], 'username'));
                $this->info("[{$prefix}] Dicabut dari status needs_review (simrs_revoked): {$revokedNames}");
            }
        }

        $summary = $mapper->syncAll($dryRun, $force);

        $this->info(sprintf(
            '[%s] scanned=%d updated=%d revoked=%d unchanged=%d skipped=%d unmapped=%d needs_review=%d',
            $dryRun ? 'DRY-RUN' : 'APPLIED',
            $summary['scanned'],
            $summary['updated'],
            $summary['revoked'],
            $summary['unchanged'],
            $summary['skipped'],
            $summary['unmapped'],
            $summary['needs_review']
        ));

        $rows = array_values(array_filter(
            $summary['details'],
            static fn (array $row): bool => in_array($row['status'], ['updated', 'revoked', 'needs_review'], true)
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

        if ($summary['needs_review'] > 0) {
            $this->warn(
                "Terdapat {$summary['needs_review']} akun bersumber izin ambigu (`needs_review`) tanpa padanan SIMRS; "
                .'akses modul dan lookup ditahan (403) sampai diverifikasi dengan --approve-local=<username> atau --revoke-review=<username>.'
            );

            if ($failOnReview) {
                $this->error('Verifikasi akun `needs_review` wajib diselesaikan sebelum rollout.');

                return self::FAILURE;
            }
        }

        return self::SUCCESS;
    }
}
