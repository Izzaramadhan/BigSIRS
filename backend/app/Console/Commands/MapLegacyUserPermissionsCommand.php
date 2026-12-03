<?php

namespace App\Console\Commands;

use App\Exceptions\LegacyConnectionUnavailableException;
use App\Models\User;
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
        {--grant-permissions=* : Daftar izin eksplisit hasil tinjauan operator (mis. master-data.export) saat menyetujui akun --approve-local tanpa daftar izin terverifikasi}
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
        /** @var list<string> $grantPermissions */
        $grantPermissions = array_values(array_filter((array) $this->option('grant-permissions'), 'is_string'));
        /** @var list<string> $revokeReview */
        $revokeReview = array_values(array_filter((array) $this->option('revoke-review'), 'is_string'));

        $prefix = $dryRun ? 'DRY-RUN' : 'APPLIED';

        try {
            ['resolved' => $resolved, 'summary' => $summary] = $mapper->resolveNeedsReviewAndSync(
                approveLocalUsernames: $approveLocal,
                revokeUsernames: $revokeReview,
                dryRun: $dryRun,
                force: $force,
                grantedPermissions: $grantPermissions,
            );
        } catch (InvalidArgumentException|LegacyConnectionUnavailableException $exception) {
            foreach (explode("\n", $exception->getMessage()) as $messageLine) {
                $this->error($messageLine);
            }

            return self::FAILURE;
        }

        /** @var array<int, array<string, mixed>> $detailsByUserId */
        $detailsByUserId = [];
        foreach ($summary['details'] as $detail) {
            $detailsByUserId[(int) $detail['user_id']] = $detail;
        }

        $resolvedUserIds = [];
        $hasPostSyncMismatch = false;

        foreach ($resolved['approved'] as $approvedItem) {
            $userId = $approvedItem['user_id'];
            $resolvedUserIds[$userId] = true;
            if (! $this->reportResolvedOutcome(
                flag: '--approve-local',
                resolvedItem: $approvedItem,
                finalDetail: $detailsByUserId[$userId] ?? null,
                expectedSource: LegacyUserPermissionMapper::SOURCE_USER_ROLE,
                expectedRole: null,
                prefix: $prefix,
                dryRun: $dryRun,
            )) {
                $hasPostSyncMismatch = true;
            }
        }

        foreach ($resolved['revoked'] as $revokedItem) {
            $userId = $revokedItem['user_id'];
            $resolvedUserIds[$userId] = true;
            if (! $this->reportResolvedOutcome(
                flag: '--revoke-review',
                resolvedItem: $revokedItem,
                finalDetail: $detailsByUserId[$userId] ?? null,
                expectedSource: LegacyUserPermissionMapper::SOURCE_SIMRS_REVOKED,
                expectedRole: User::ROLE_USER,
                prefix: $prefix,
                dryRun: $dryRun,
            )) {
                $hasPostSyncMismatch = true;
            }
        }

        $this->info(sprintf(
            '[%s] scanned=%d updated=%d revoked=%d unchanged=%d skipped=%d unmapped=%d needs_review=%d',
            $prefix,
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
                || isset($resolvedUserIds[(int) $row['user_id']])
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

        if ($hasPostSyncMismatch) {
            return self::FAILURE;
        }

        if ($summary['needs_review'] > 0) {
            $emptyPermReviewUsers = User::query()
                ->where('permission_source', LegacyUserPermissionMapper::SOURCE_NEEDS_REVIEW)
                ->get(['username', 'permissions'])
                ->filter(static fn (User $u): bool => ! is_array($u->permissions) || $u->permissions === [])
                ->pluck('username')
                ->all();

            $this->warn(
                "Terdapat {$summary['needs_review']} akun bersumber izin ambigu (`needs_review`) tanpa padanan SIMRS; "
                .'akses modul dan lookup ditahan (403) sampai diverifikasi dengan --approve-local=<username> atau --revoke-review=<username>.'
            );

            if ($emptyPermReviewUsers !== []) {
                $this->warn(
                    'Akun tanpa daftar izin terverifikasi (perlu tinjauan izin via --grant-permissions=<izin>): '
                    .implode(', ', $emptyPermReviewUsers)
                );
            }

            if ($failOnReview) {
                $this->error('Verifikasi akun `needs_review` wajib diselesaikan sebelum rollout.');

                return self::FAILURE;
            }
        }

        return self::SUCCESS;
    }

    /**
     * Laporkan dan verifikasi status akhir pasca-sinkronisasi untuk akun hasil resolusi `needs_review`.
     *
     * @param  array{user_id: int, username: string, role: string, source: string, permissions: ?list<string>}  $resolvedItem
     * @param  array<string, mixed>|null  $finalDetail
     */
    private function reportResolvedOutcome(
        string $flag,
        array $resolvedItem,
        ?array $finalDetail,
        string $expectedSource,
        ?string $expectedRole,
        string $prefix,
        bool $dryRun,
    ): bool {
        $finalSource = is_array($finalDetail) && is_string($finalDetail['source'] ?? null)
            ? $finalDetail['source']
            : null;
        $finalRole = is_array($finalDetail) && is_string($finalDetail['new_role'] ?? null)
            ? $finalDetail['new_role']
            : null;
        $finalSyncStatus = is_array($finalDetail) && is_string($finalDetail['status'] ?? null)
            ? $finalDetail['status']
            : '-';
        $finalGroup = is_array($finalDetail) && is_string($finalDetail['group_name'] ?? null)
            ? $finalDetail['group_name']
            : '-';

        if ($dryRun) {
            $this->info(sprintf(
                '[%s] Pratinjau `%s` `%s`: target_role=%s target_source=%s (status DB saat ini: sync=%s role=%s source=%s)',
                $prefix,
                $flag,
                $resolvedItem['username'],
                $resolvedItem['role'],
                $resolvedItem['source'],
                $finalSyncStatus,
                $finalRole ?? '-',
                $finalSource ?? 'null',
            ));

            return true;
        }

        if ($finalSource !== $expectedSource || ($expectedRole !== null && $finalRole !== $expectedRole)) {
            $this->error(sprintf(
                '[%s] Resolusi `%s` `%s` gagal bertahan pasca-sinkronisasi: status akhir sync=%s role=%s source=%s group=%s',
                $prefix,
                $flag,
                $resolvedItem['username'],
                $finalSyncStatus,
                $finalRole ?? '-',
                $finalSource ?? 'null',
                $finalGroup,
            ));

            return false;
        }

        $this->info(sprintf(
            '[%s] Status akhir akun `%s` pasca `%s`: sync=%s role=%s source=%s',
            $prefix,
            $resolvedItem['username'],
            $flag,
            $finalSyncStatus,
            $finalRole ?? '-',
            $finalSource,
        ));

        return true;
    }
}
