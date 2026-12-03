<?php

namespace App\Support;

use App\Models\MasterDataAuditLog;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use Throwable;

/**
 * Memetakan akun lama (`role = 'user'` atau role alias SIMRS dengan `permissions = null`)
 * ke role kanonik + izin eksplisit Master Data secara fail-closed, termasuk pencabutan
 * otomatis saat hak/grup di SIMRS dinonaktifkan atau diubah.
 */
class LegacyUserPermissionMapper
{
    public const string SOURCE_SIMRS_USER_GROUP = 'simrs_user_group';

    public const string SOURCE_SIMRS_REVOKED = 'simrs_revoked';

    public const string SOURCE_USER_ROLE = 'user_role';

    public const string SOURCE_LEGACY_ROLE_ALIAS = 'legacy_role_alias';

    public const string SOURCE_NEEDS_REVIEW = 'needs_review';

    /**
     * Peta grup `tbl_user_group` SIMRS berdasarkan ID dan nama grup ke role kanonik.
     * Grup non-klinis/administratif lain (Laporan, KEPEGAWAIAN, Direktur, dll.) sengaja tidak dipromosikan otomatis.
     */
    private const GROUP_ROLE_BY_ID = [
        1 => User::ROLE_ADMIN,
        2 => 'registration',
        3 => User::ROLE_CLINICAL,
        4 => 'billing',
        5 => 'doctor',
        6 => 'nurse',
        7 => 'midwife',
        9 => 'doctor',
        10 => 'medical_records',
        15 => 'lab',
        16 => 'coas',
        17 => 'nurse',
        19 => 'billing',
        20 => 'pharmacist',
        21 => 'radiographer',
        22 => 'assistant_pharmacist',
        23 => 'assistant_pharmacist',
        28 => 'nurse',
        29 => 'nurse',
    ];

    /**
     * Petakan target role & permissions untuk satu akun, atau `null` bila tidak ada sumber valid.
     *
     * @return array{role: string, permissions: list<string>, source: string, group_name: ?string}|null
     */
    public function resolveForUser(User $user, bool $force = false): ?array
    {
        return $this->resolveWithSimrsState($user, $this->isSimrsManagedAccount($user), $force);
    }

    /**
     * Terapkan pemetaan bila akun masih belum dipetakan (`permissions === null`).
     */
    public function syncIfUnmapped(User $user): bool
    {
        if (is_array($user->permissions)) {
            return false;
        }

        $result = $this->syncUser($user, dryRun: false, force: false);

        return in_array($result['status'], ['updated', 'revoked'], true);
    }

    /**
     * Sinkronkan role & izin saat login, termasuk mencabut hak bila grup atau akun SIMRS dinonaktifkan/dihapus.
     */
    public function syncOnLogin(User $user): bool
    {
        $result = $this->syncUser($user, dryRun: false, force: false);

        return in_array($result['status'], ['updated', 'revoked'], true);
    }

    /**
     * Sinkronkan akun yang dikelola SIMRS pada sesi aktif tanpa menunggu login ulang atau CLI.
     */
    public function syncActiveSession(User $user): bool
    {
        if (! $user->exists) {
            return false;
        }

        $isSimrsManaged = $this->isSimrsManagedAccount($user);
        if (! $isSimrsManaged) {
            return false;
        }

        $result = $this->syncWithSimrsState($user, dryRun: false, force: false, isSimrsManaged: true);

        return in_array($result['status'], ['updated', 'revoked'], true);
    }

    /**
     * @return array{
     *     status: 'updated'|'revoked'|'unchanged'|'skipped'|'unmapped'|'needs_review',
     *     user_id: int,
     *     username: string,
     *     old_role: ?string,
     *     new_role: ?string,
     *     source: ?string,
     *     group_name: ?string
     * }
     */
    public function syncUser(User $user, bool $dryRun = false, bool $force = false): array
    {
        return $this->syncWithSimrsState(
            $user,
            $dryRun,
            $force,
            $this->isSimrsManagedAccount($user),
        );
    }

    /**
     * @return array{role: string, permissions: list<string>, source: string, group_name: ?string}|null
     */
    private function resolveWithSimrsState(User $user, bool $isSimrsManaged, bool $force): ?array
    {
        if ($isSimrsManaged) {
            $simrsResolved = $this->resolveFromSimrsPrivileges($user);
            if ($simrsResolved !== null) {
                return $simrsResolved;
            }

            if ($this->hasPreviouslyGrantedAccess($user) || $this->isSimrsTrackedSource($user)) {
                return [
                    'role' => User::ROLE_USER,
                    'permissions' => [],
                    'source' => self::SOURCE_SIMRS_REVOKED,
                    'group_name' => null,
                ];
            }

            return null;
        }

        if ($user->permission_source === self::SOURCE_NEEDS_REVIEW) {
            return null;
        }

        if (! $force && is_array($user->permissions)) {
            return null;
        }

        $canonicalFromExisting = User::normalizeRoleName($user->role);
        $rawNormalized = strtolower(trim((string) preg_replace('/\s+/', ' ', (string) $user->role)));

        if ($canonicalFromExisting === User::ROLE_ADMIN) {
            return [
                'role' => User::ROLE_ADMIN,
                'permissions' => User::MASTER_DATA_PERMISSIONS,
                'source' => self::SOURCE_USER_ROLE,
                'group_name' => $user->role,
            ];
        }

        if (in_array($canonicalFromExisting, User::CLINICAL_ROLES, true)) {
            return [
                'role' => $canonicalFromExisting,
                'permissions' => [User::PERMISSION_MASTER_DATA_OPTIONS],
                'source' => array_key_exists($rawNormalized, User::ROLE_ALIASES)
                    ? self::SOURCE_LEGACY_ROLE_ALIAS
                    : self::SOURCE_USER_ROLE,
                'group_name' => $user->role,
            ];
        }

        if ($canonicalFromExisting !== User::ROLE_USER) {
            return null;
        }

        return $this->resolveFromSimrsPrivileges($user);
    }

    /**
     * @return array{
     *     status: 'updated'|'revoked'|'unchanged'|'skipped'|'unmapped'|'needs_review',
     *     user_id: int,
     *     username: string,
     *     old_role: ?string,
     *     new_role: ?string,
     *     source: ?string,
     *     group_name: ?string
     * }
     */
    private function syncWithSimrsState(User $user, bool $dryRun, bool $force, bool $isSimrsManaged): array
    {
        if (! $isSimrsManaged && $user->permission_source === self::SOURCE_NEEDS_REVIEW) {
            return [
                'status' => 'needs_review',
                'user_id' => (int) $user->id,
                'username' => (string) $user->username,
                'old_role' => $user->role,
                'new_role' => $user->role,
                'source' => $user->permission_source,
                'group_name' => null,
            ];
        }

        if (! $force && ! $isSimrsManaged && is_array($user->permissions)) {
            return [
                'status' => 'skipped',
                'user_id' => (int) $user->id,
                'username' => (string) $user->username,
                'old_role' => $user->role,
                'new_role' => $user->role,
                'source' => $user->permission_source,
                'group_name' => null,
            ];
        }

        $resolved = $this->resolveWithSimrsState($user, $isSimrsManaged, $force);
        if ($resolved === null) {
            return [
                'status' => 'unmapped',
                'user_id' => (int) $user->id,
                'username' => (string) $user->username,
                'old_role' => $user->role,
                'new_role' => $user->role,
                'source' => $user->permission_source,
                'group_name' => null,
            ];
        }

        $currentPermissions = is_array($user->permissions) ? $user->permissions : null;
        if ($user->role === $resolved['role'] && $currentPermissions === $resolved['permissions']) {
            if (! $dryRun && $user->permission_source !== $resolved['source']) {
                $user->permission_source = $resolved['source'];
                $user->save();
            }

            return [
                'status' => 'unchanged',
                'user_id' => (int) $user->id,
                'username' => (string) $user->username,
                'old_role' => $user->role,
                'new_role' => $resolved['role'],
                'source' => $resolved['source'],
                'group_name' => $resolved['group_name'],
            ];
        }

        $oldRole = $user->role;
        if (! $dryRun) {
            $user->role = $resolved['role'];
            $user->permissions = $resolved['permissions'];
            $user->permission_source = $resolved['source'];
            $user->save();
        }

        return [
            'status' => $resolved['source'] === self::SOURCE_SIMRS_REVOKED ? 'revoked' : 'updated',
            'user_id' => (int) $user->id,
            'username' => (string) $user->username,
            'old_role' => $oldRole,
            'new_role' => $resolved['role'],
            'source' => $resolved['source'],
            'group_name' => $resolved['group_name'],
        ];
    }

    /**
     * Petakan semua akun pada tabel `users`.
     *
     * @return array{
     *     scanned: int,
     *     updated: int,
     *     revoked: int,
     *     unchanged: int,
     *     skipped: int,
     *     unmapped: int,
     *     needs_review: int,
     *     details: list<array<string, mixed>>
     * }
     */
    public function syncAll(bool $dryRun = false, bool $force = false): array
    {
        $summary = [
            'scanned' => 0,
            'updated' => 0,
            'revoked' => 0,
            'unchanged' => 0,
            'skipped' => 0,
            'unmapped' => 0,
            'needs_review' => 0,
            'details' => [],
        ];

        User::query()->orderBy('id')->cursor()->each(function (User $user) use (&$summary, $dryRun, $force): void {
            $summary['scanned']++;
            $item = $this->syncUser($user, $dryRun, $force);
            $summary[$item['status']]++;
            $summary['details'][] = $item;
        });

        return $summary;
    }

    public function hasEvaluableSimrsPrivileges(): bool
    {
        return $this->canEvaluateSimrsPrivileges();
    }

    /**
     * Isi ulang `permission_source` bagi akun pra-migrasi 000006 maupun penanda
     * `simrs_user_group` / `simrs_revoked` / `needs_review` hasil klasifikasi lama.
     */
    public function backfillPermissionSources(): int
    {
        $adminPermissionSet = User::MASTER_DATA_PERMISSIONS;
        sort($adminPermissionSet);

        $devAdminUsername = strtolower(trim((string) config('auth.dev_admin_username', '')));
        $legacyUserTableAvailable = $this->canInspectLegacyTable('tbl_user');
        $masterDataAuditAvailable = Schema::hasTable('master_data_audit_logs');
        $legacyLogUserAvailable = $this->canInspectLegacyTable('log_user');
        $updated = 0;

        DB::table('users')
            ->whereNotNull('permissions')
            ->where(function ($query): void {
                $query->whereNull('permission_source')
                    ->orWhereIn('permission_source', [
                        self::SOURCE_SIMRS_USER_GROUP,
                        self::SOURCE_SIMRS_REVOKED,
                        self::SOURCE_NEEDS_REVIEW,
                        self::SOURCE_USER_ROLE,
                    ]);
            })
            ->orderBy('id')
            ->chunkById(100, function (Collection $rows) use (
                $adminPermissionSet,
                $devAdminUsername,
                $legacyUserTableAvailable,
                $masterDataAuditAvailable,
                $legacyLogUserAvailable,
                &$updated,
            ): void {
                foreach ($rows as $row) {
                    $source = $this->inferBackfillPermissionSource(
                        $row,
                        $adminPermissionSet,
                        $devAdminUsername,
                        $legacyUserTableAvailable,
                    );

                    $currentSource = property_exists($row, 'permission_source') && is_string($row->permission_source)
                        ? $row->permission_source
                        : null;

                    if ($source === null && $currentSource === self::SOURCE_SIMRS_REVOKED) {
                        $recovered = $this->recoverRevokedLocalProfileFromRow(
                            $row,
                            $devAdminUsername,
                            $legacyUserTableAvailable,
                            $masterDataAuditAvailable,
                            $legacyLogUserAvailable,
                        );

                        if ($recovered !== null) {
                            DB::table('users')
                                ->where('id', $row->id)
                                ->update([
                                    'role' => $recovered['role'],
                                    'permissions' => json_encode($recovered['permissions'], JSON_THROW_ON_ERROR),
                                    'permission_source' => $recovered['source'],
                                ]);

                            $updated++;
                        }

                        continue;
                    }

                    if (
                        $currentSource === self::SOURCE_NEEDS_REVIEW
                        && $source !== self::SOURCE_SIMRS_USER_GROUP
                        && $source !== self::SOURCE_SIMRS_REVOKED
                    ) {
                        $reconciled = $this->reconcileNeedsReviewFromVerifiableHistory(
                            $row,
                            $devAdminUsername,
                            $legacyUserTableAvailable,
                            $masterDataAuditAvailable,
                            $legacyLogUserAvailable,
                        );

                        if ($reconciled !== null) {
                            DB::table('users')
                                ->where('id', $row->id)
                                ->update([
                                    'role' => $reconciled['role'],
                                    'permissions' => json_encode($reconciled['permissions'], JSON_THROW_ON_ERROR),
                                    'permission_source' => $reconciled['source'],
                                ]);

                            $updated++;
                        }

                        continue;
                    }

                    if (
                        $currentSource === self::SOURCE_USER_ROLE
                        && $source !== self::SOURCE_SIMRS_USER_GROUP
                        && $source !== self::SOURCE_SIMRS_REVOKED
                    ) {
                        $reconciled = $this->reconcileExistingUserRoleFromHistory(
                            row: $row,
                            adminPermissionSet: $adminPermissionSet,
                            devAdminUsername: $devAdminUsername,
                            legacyUserTableAvailable: $legacyUserTableAvailable,
                            masterDataAuditAvailable: $masterDataAuditAvailable,
                            legacyLogUserAvailable: $legacyLogUserAvailable,
                        );

                        if ($reconciled !== null) {
                            DB::table('users')
                                ->where('id', $row->id)
                                ->update([
                                    'role' => $reconciled['role'],
                                    'permissions' => json_encode($reconciled['permissions'], JSON_THROW_ON_ERROR),
                                    'permission_source' => $reconciled['source'],
                                ]);

                            $updated++;
                        }

                        continue;
                    }

                    if ($source === null || $source === $currentSource) {
                        continue;
                    }

                    DB::table('users')
                        ->where('id', $row->id)
                        ->update(['permission_source' => $source]);

                    $updated++;
                }
            });

        return $updated;
    }

    private function canEvaluateSimrsPrivileges(): bool
    {
        return LegacyAccess::isAvailable('tbl_user')
            && LegacyAccess::isAvailable('tbl_user_privileges')
            && LegacyAccess::isAvailable('tbl_user_group');
    }

    private function canInspectLegacyTable(string $table): bool
    {
        if (! LegacyAccess::isEnabled()) {
            return false;
        }

        try {
            return Schema::connection('legacy')->hasTable($table);
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * @param  list<string>  $adminPermissionSet
     */
    private function inferBackfillPermissionSource(
        object $row,
        array $adminPermissionSet,
        string $devAdminUsername,
        bool $legacyUserTableAvailable,
    ): ?string {
        $rawPermissions = json_decode((string) ($row->permissions ?? ''), true);
        if (! is_array($rawPermissions)) {
            return null;
        }

        $sortedPerms = array_values(array_unique(array_filter($rawPermissions, 'is_string')));
        sort($sortedPerms);

        $username = strtolower(trim((string) ($row->username ?? '')));
        $email = strtolower(trim((string) ($row->email ?? '')));
        $rawRole = trim((string) ($row->role ?? ''));
        $canonicalRole = User::normalizeRoleName($rawRole);

        if ($legacyUserTableAvailable && $username !== '' && $this->legacyUserRowExists($username)) {
            return ($canonicalRole === User::ROLE_USER && $sortedPerms === [])
                ? self::SOURCE_SIMRS_REVOKED
                : self::SOURCE_SIMRS_USER_GROUP;
        }

        if ($sortedPerms === []) {
            return null;
        }

        if ($canonicalRole === User::ROLE_ADMIN) {
            $isSeededLocalAdmin = strtolower($rawRole) === User::ROLE_ADMIN
                && $sortedPerms === $adminPermissionSet
                && ($username === 'admin' || ($devAdminUsername !== '' && $username === $devAdminUsername))
                && $email === 'admin@example.com';

            // Admin non-seeder tanpa padanan `tbl_user` bersifat ambigu (bisa admin lokal
            // tambahan atau bekas admin SIMRS yang terhapus); tandai `needs_review` agar
            // konfigurasi tersimpan terjaga sementara akses tetap ditahan hingga verifikasi rollout.
            return $isSeededLocalAdmin ? self::SOURCE_USER_ROLE : self::SOURCE_NEEDS_REVIEW;
        }

        if (in_array($canonicalRole, User::CLINICAL_ROLES, true)) {
            // Akun klinis berizin tersimpan (termasuk role alias) tanpa padanan `tbl_user`
            // ditandai `needs_review`; konfigurasi terjaga namun akses ditahan hingga verifikasi rollout.
            return self::SOURCE_NEEDS_REVIEW;
        }

        return null;
    }

    /**
     * Selesaikan verifikasi akun berstatus `needs_review` menjadi akun lokal sah (`user_role`)
     * atau dicabut (`simrs_revoked`) dalam satu transaksi atomik.
     *
     * @param  list<string>  $approveLocalUsernames
     * @param  list<string>  $revokeUsernames
     * @param  list<string>  $grantedPermissions
     * @return array{
     *     approved: list<array{user_id: int, username: string, role: string, source: string, permissions: ?list<string>}>,
     *     revoked: list<array{user_id: int, username: string, role: string, source: string, permissions: list<string>}>
     * }
     */
    public function resolveNeedsReviewAccounts(
        array $approveLocalUsernames,
        array $revokeUsernames,
        bool $dryRun = false,
        array $grantedPermissions = [],
    ): array {
        if ($dryRun) {
            return $this->executeNeedsReviewResolution($approveLocalUsernames, $revokeUsernames, true, $grantedPermissions);
        }

        return DB::transaction(
            fn (): array => $this->executeNeedsReviewResolution($approveLocalUsernames, $revokeUsernames, false, $grantedPermissions)
        );
    }

    /**
     * Satukan penyimpanan keputusan peninjauan, sinkronisasi penuh, dan verifikasi status akhir
     * dalam satu batas transaksi agar kegagalan pada tahap mana pun membatalkan seluruh perubahan.
     *
     * @param  list<string>  $approveLocalUsernames
     * @param  list<string>  $revokeUsernames
     * @param  list<string>  $grantedPermissions
     * @return array{
     *     resolved: array{
     *         approved: list<array{user_id: int, username: string, role: string, source: string, permissions: ?list<string>}>,
     *         revoked: list<array{user_id: int, username: string, role: string, source: string, permissions: list<string>}>
     *     },
     *     summary: array{
     *         scanned: int,
     *         updated: int,
     *         revoked: int,
     *         unchanged: int,
     *         skipped: int,
     *         unmapped: int,
     *         needs_review: int,
     *         details: list<array<string, mixed>>
     *     }
     * }
     */
    public function resolveNeedsReviewAndSync(
        array $approveLocalUsernames,
        array $revokeUsernames,
        bool $dryRun = false,
        bool $force = false,
        array $grantedPermissions = [],
    ): array {
        $hasDecisions = $approveLocalUsernames !== [] || $revokeUsernames !== [] || $grantedPermissions !== [];

        $execute = function () use ($hasDecisions, $approveLocalUsernames, $revokeUsernames, $dryRun, $force, $grantedPermissions): array {
            $resolved = $hasDecisions
                ? $this->executeNeedsReviewResolution($approveLocalUsernames, $revokeUsernames, $dryRun, $grantedPermissions)
                : ['approved' => [], 'revoked' => []];

            $summary = $this->syncAll($dryRun, $force);

            if (! $dryRun) {
                $verificationErrors = $this->verifyResolvedOutcomes($resolved, $summary);
                if ($verificationErrors !== []) {
                    throw new InvalidArgumentException(implode("\n", $verificationErrors));
                }
            }

            return [
                'resolved' => $resolved,
                'summary' => $summary,
            ];
        };

        return $dryRun ? $execute() : DB::transaction($execute);
    }

    /**
     * @param  list<string>  $approveLocalUsernames
     * @param  list<string>  $revokeUsernames
     * @param  list<string>  $grantedPermissions
     * @return array{
     *     approved: list<array{user_id: int, username: string, role: string, source: string, permissions: ?list<string>}>,
     *     revoked: list<array{user_id: int, username: string, role: string, source: string, permissions: list<string>}>
     * }
     */
    private function executeNeedsReviewResolution(
        array $approveLocalUsernames,
        array $revokeUsernames,
        bool $dryRun,
        array $grantedPermissions,
    ): array {
        $normalize = static fn (array $names): array => array_values(array_unique(array_filter(
            array_map(static fn (string $name): string => strtolower(trim($name)), $names),
            static fn (string $name): bool => $name !== '',
        )));

        $approveList = $normalize($approveLocalUsernames);
        $revokeList = $normalize($revokeUsernames);
        $normalizedGrants = $this->parseValidatedGrantPermissions($grantedPermissions);

        if ($normalizedGrants !== [] && $approveList === []) {
            throw new InvalidArgumentException(
                'Opsi --grant-permissions hanya dapat digunakan bersama --approve-local=<username>.'
            );
        }

        if ($normalizedGrants !== [] && count($approveList) > 1) {
            throw new InvalidArgumentException(
                'Opsi --grant-permissions hanya dapat diterapkan untuk satu akun --approve-local dalam satu eksekusi agar daftar izin tidak tertukar.'
            );
        }

        $overlap = array_values(array_intersect($approveList, $revokeList));
        if ($overlap !== []) {
            throw new InvalidArgumentException(
                'Username tidak boleh berada di daftar --approve-local dan --revoke-review sekaligus: '.implode(', ', $overlap)
            );
        }

        /** @var list<array{user: User, canonical_role: string, permissions: ?list<string>, explicit_grant: bool}> $validatedApprovals */
        $validatedApprovals = [];
        $legacyUserTableAvailable = $this->canInspectLegacyTable('tbl_user');
        $masterDataAuditAvailable = Schema::hasTable('master_data_audit_logs');
        $legacyLogUserAvailable = $this->canInspectLegacyTable('log_user');
        $devAdminUsername = strtolower(trim((string) config('auth.dev_admin_username', '')));

        foreach ($approveList as $username) {
            $user = $this->findUserByNormalizedUsernameOrFail($username);
            $normalizedUsername = strtolower(trim((string) $user->username));
            $currentSource = $user->permission_source ?? 'null';

            if (
                $this->hasSimrsAccountRecord($user)
                || ($legacyUserTableAvailable && $normalizedUsername !== '' && $this->legacyUserRowExists($normalizedUsername))
            ) {
                throw new InvalidArgumentException(
                    "Penolakan --approve-local untuk `{$user->username}`: masih terdaftar di `tbl_user` SIMRS.\n"
                    ."Status akhir akun tetap `{$currentSource}` (role=`{$user->role}`)."
                );
            }

            if ($user->permission_source === self::SOURCE_SIMRS_REVOKED) {
                $recovered = $this->resolveVerifiableLocalProfile(
                    userId: (int) $user->id,
                    username: $normalizedUsername,
                    email: strtolower(trim((string) $user->email)),
                    devAdminUsername: $devAdminUsername,
                    masterDataAuditAvailable: $masterDataAuditAvailable,
                    legacyLogUserAvailable: $legacyLogUserAvailable,
                );

                if ($recovered === null) {
                    throw new InvalidArgumentException(
                        "Penolakan --approve-local untuk `{$user->username}`: akun berstatus `simrs_revoked` dengan izin kosong dan tidak memiliki catatan terverifikasi untuk pemulihan.\n"
                        ."Status akhir akun tetap `{$currentSource}` (role=`{$user->role}`)."
                    );
                }

                $targetPermissions = $normalizedGrants !== []
                    ? $normalizedGrants
                    : ($recovered['permissions_verified'] ? $recovered['permissions'] : []);

                if ($targetPermissions === []) {
                    throw new InvalidArgumentException(
                        "Penolakan --approve-local untuk `{$user->username}`: catatan audit lama hanya memuat role (`{$recovered['role']}`) tanpa daftar izin terverifikasi.\n"
                        ."Tinjau daftar izin lalu jalankan ulang dengan --grant-permissions=<izin> (atau --revoke-review). Status akhir akun tetap `{$currentSource}` (role=`{$user->role}`)."
                    );
                }

                $validatedApprovals[] = [
                    'user' => $user,
                    'canonical_role' => $recovered['role'],
                    'permissions' => $targetPermissions,
                    'explicit_grant' => $normalizedGrants !== [],
                ];

                continue;
            }

            if ($user->permission_source !== self::SOURCE_NEEDS_REVIEW && $user->permission_source !== self::SOURCE_USER_ROLE) {
                throw new InvalidArgumentException(
                    "Akun `{$user->username}` tidak berstatus `needs_review` (status saat ini: {$currentSource}, role=`{$user->role}`)."
                );
            }

            $existingPermissions = is_array($user->permissions)
                ? array_values(array_filter($user->permissions, 'is_string'))
                : [];
            $canonicalRole = User::normalizeRoleName($user->role);
            $targetPermissions = null;

            if ($normalizedGrants !== []) {
                $targetPermissions = $normalizedGrants;
            } else {
                $recovered = $this->resolveVerifiableLocalProfile(
                    userId: (int) $user->id,
                    username: $normalizedUsername,
                    email: strtolower(trim((string) $user->email)),
                    devAdminUsername: $devAdminUsername,
                    masterDataAuditAvailable: $masterDataAuditAvailable,
                    legacyLogUserAvailable: $legacyLogUserAvailable,
                );

                if ($recovered !== null) {
                    $canonicalRole = $recovered['role'];
                    if ($recovered['permissions_verified'] && $recovered['permissions'] !== []) {
                        if ($user->permission_source === self::SOURCE_NEEDS_REVIEW) {
                            $extraSnapshotPermissions = $this->findPermissionsOutsideBaseline(
                                candidatePermissions: $recovered['permissions'],
                                baselinePermissions: $existingPermissions,
                            );
                            if ($extraSnapshotPermissions !== []) {
                                throw new InvalidArgumentException(
                                    "Penolakan --approve-local untuk `{$user->username}`: riwayat snapshot memuat izin tambahan di luar daftar izin tersimpan ("
                                    .implode(', ', $extraSnapshotPermissions).").\n"
                                    ."Konfirmasikan izin secara eksplisit dengan --grant-permissions=<izin> (atau --revoke-review). Status akhir akun tetap `{$currentSource}` (role=`{$user->role}`)."
                                );
                            }
                        }

                        $targetPermissions = $recovered['permissions'];
                    } else {
                        throw new InvalidArgumentException(
                            "Penolakan --approve-local untuk `{$user->username}`: catatan audit lama hanya memuat role (`{$recovered['role']}`) tanpa daftar izin terverifikasi.\n"
                            ."Tinjau daftar izin lalu konfirmasikan dengan --grant-permissions=<izin> (atau --revoke-review). Status akhir akun tetap `{$currentSource}` (role=`{$user->role}`)."
                        );
                    }
                } elseif ($existingPermissions === []) {
                    throw new InvalidArgumentException(
                        "Penolakan --approve-local untuk `{$user->username}`: catatan lama hanya memuat role (`{$user->role}`) tanpa daftar izin terverifikasi (`permissions` kosong).\n"
                        ."Tinjau daftar izin lalu konfirmasikan dengan --grant-permissions=<izin> (atau --revoke-review). Status akhir akun tetap `{$currentSource}` (role=`{$user->role}`)."
                    );
                }
            }

            $validatedApprovals[] = [
                'user' => $user,
                'canonical_role' => $canonicalRole,
                'permissions' => $targetPermissions,
                'explicit_grant' => $normalizedGrants !== [],
            ];
        }

        /** @var list<User> $validatedRevocations */
        $validatedRevocations = [];
        foreach ($revokeList as $username) {
            $user = $this->findUserByNormalizedUsernameOrFail($username);
            $normalizedUsername = strtolower(trim((string) $user->username));
            $currentSource = $user->permission_source ?? 'null';

            if (
                $legacyUserTableAvailable
                && $normalizedUsername !== ''
                && $this->legacyUserRowExists($normalizedUsername)
                && ! $this->canEvaluateSimrsPrivileges()
            ) {
                throw new InvalidArgumentException(
                    "Penolakan --revoke-review untuk `{$user->username}`: tabel otorisasi SIMRS tidak lengkap untuk akun di `tbl_user`.\n"
                    ."Status akhir akun tetap `{$currentSource}` (role=`{$user->role}`)."
                );
            }

            $activeSimrsPrivilege = $this->resolveFromSimrsPrivileges($user);
            if ($activeSimrsPrivilege !== null) {
                $groupLabel = $activeSimrsPrivilege['group_name'] !== ''
                    ? $activeSimrsPrivilege['group_name']
                    : $activeSimrsPrivilege['role'];

                throw new InvalidArgumentException(
                    "Penolakan --revoke-review untuk `{$user->username}`: masih memiliki grup aktif di SIMRS ({$groupLabel}).\n"
                    ."Status akhir akun tetap `{$currentSource}` (role=`{$user->role}`)."
                );
            }

            if ($user->permission_source !== self::SOURCE_NEEDS_REVIEW && $user->permission_source !== self::SOURCE_SIMRS_REVOKED) {
                throw new InvalidArgumentException(
                    "Akun `{$user->username}` tidak berstatus `needs_review` (status saat ini: {$currentSource}, role=`{$user->role}`)."
                );
            }

            $validatedRevocations[] = $user;
        }

        $approved = [];
        $revoked = [];

        foreach ($validatedApprovals as $entry) {
            $user = $entry['user'];
            $canonicalRole = $entry['canonical_role'];
            $expectedPermissions = $entry['permissions']
                ?? (is_array($user->permissions) ? array_values($user->permissions) : null);

            if (! $dryRun) {
                $user->role = $canonicalRole;
                if ($entry['permissions'] !== null) {
                    $user->permissions = $entry['permissions'];
                }
                $user->permission_source = self::SOURCE_USER_ROLE;
                $user->save();

                if ($masterDataAuditAvailable) {
                    MasterDataAuditLog::create([
                        'user_id' => $user->id,
                        'legacy_user_id' => null,
                        'username' => $user->username,
                        'user_role' => $canonicalRole,
                        'action' => 'approve_local',
                        'method' => 'CLI',
                        'path' => 'simrs:map-legacy-permissions',
                        'route_name' => null,
                        'status_code' => 200,
                        'metadata' => [
                            'permissions' => is_array($user->permissions) ? array_values($user->permissions) : [],
                            'approved_via' => 'simrs:map-legacy-permissions',
                            'explicit_grant' => $entry['explicit_grant'],
                        ],
                        'created_at' => now(),
                    ]);
                }
            }

            $approved[] = [
                'user_id' => (int) $user->id,
                'username' => (string) $user->username,
                'role' => $canonicalRole,
                'source' => self::SOURCE_USER_ROLE,
                'permissions' => $expectedPermissions,
            ];
        }

        foreach ($validatedRevocations as $user) {
            if (! $dryRun) {
                $user->role = User::ROLE_USER;
                $user->permissions = [];
                $user->permission_source = self::SOURCE_SIMRS_REVOKED;
                $user->save();
            }

            $revoked[] = [
                'user_id' => (int) $user->id,
                'username' => (string) $user->username,
                'role' => User::ROLE_USER,
                'source' => self::SOURCE_SIMRS_REVOKED,
                'permissions' => [],
            ];
        }

        return [
            'approved' => $approved,
            'revoked' => $revoked,
        ];
    }

    /**
     * Verifikasi pasca-sinkronisasi di dalam transaksi bahwa seluruh keputusan resolusi
     * bertahan di hasil sinkronisasi maupun baris tabel `users`.
     *
     * @param  array{
     *     approved: list<array{user_id: int, username: string, role: string, source: string, permissions: ?list<string>}>,
     *     revoked: list<array{user_id: int, username: string, role: string, source: string, permissions: list<string>}>
     * }  $resolved
     * @param  array{details: list<array<string, mixed>>}  $summary
     * @return list<string>
     */
    private function verifyResolvedOutcomes(array $resolved, array $summary): array
    {
        if ($resolved['approved'] === [] && $resolved['revoked'] === []) {
            return [];
        }

        /** @var array<int, array<string, mixed>> $detailsByUserId */
        $detailsByUserId = [];
        foreach ($summary['details'] as $detail) {
            $detailsByUserId[(int) $detail['user_id']] = $detail;
        }

        $targetIds = array_values(array_unique(array_merge(
            array_column($resolved['approved'], 'user_id'),
            array_column($resolved['revoked'], 'user_id'),
        )));

        $freshUsersById = User::query()
            ->whereIn('id', $targetIds)
            ->get()
            ->keyBy('id');

        $errors = [];

        foreach ($resolved['approved'] as $approvedItem) {
            $error = $this->verifySingleResolvedOutcome(
                flag: '--approve-local',
                resolvedItem: $approvedItem,
                finalDetail: $detailsByUserId[$approvedItem['user_id']] ?? null,
                freshUser: $freshUsersById->get($approvedItem['user_id']),
                expectedSource: self::SOURCE_USER_ROLE,
                expectedRole: $approvedItem['role'],
                expectedPermissions: $approvedItem['permissions'],
            );
            if ($error !== null) {
                $errors[] = $error;
            }
        }

        foreach ($resolved['revoked'] as $revokedItem) {
            $error = $this->verifySingleResolvedOutcome(
                flag: '--revoke-review',
                resolvedItem: $revokedItem,
                finalDetail: $detailsByUserId[$revokedItem['user_id']] ?? null,
                freshUser: $freshUsersById->get($revokedItem['user_id']),
                expectedSource: self::SOURCE_SIMRS_REVOKED,
                expectedRole: User::ROLE_USER,
                expectedPermissions: [],
            );
            if ($error !== null) {
                $errors[] = $error;
            }
        }

        return $errors;
    }

    /**
     * @param  array{user_id: int, username: string, role: string, source: string, permissions: ?list<string>}  $resolvedItem
     * @param  array<string, mixed>|null  $finalDetail
     * @param  list<string>|null  $expectedPermissions
     */
    private function verifySingleResolvedOutcome(
        string $flag,
        array $resolvedItem,
        ?array $finalDetail,
        mixed $freshUser,
        string $expectedSource,
        string $expectedRole,
        ?array $expectedPermissions,
    ): ?string {
        $detailSource = is_array($finalDetail) && is_string($finalDetail['source'] ?? null)
            ? $finalDetail['source']
            : null;
        $detailRole = is_array($finalDetail) && is_string($finalDetail['new_role'] ?? null)
            ? $finalDetail['new_role']
            : null;
        $syncStatus = is_array($finalDetail) && is_string($finalDetail['status'] ?? null)
            ? $finalDetail['status']
            : '-';
        $groupName = is_array($finalDetail) && is_string($finalDetail['group_name'] ?? null)
            ? $finalDetail['group_name']
            : '-';

        $persistedSource = $freshUser instanceof User
            ? $freshUser->permission_source
            : null;
        $persistedRole = $freshUser instanceof User
            ? $freshUser->role
            : null;
        $persistedPermissions = $freshUser instanceof User && is_array($freshUser->permissions)
            ? array_values($freshUser->permissions)
            : null;

        $permissionsMatch = $expectedPermissions === null || $persistedPermissions === $expectedPermissions;

        if (
            $finalDetail === null
            || $detailSource !== $expectedSource
            || $detailRole !== $expectedRole
            || $persistedSource !== $expectedSource
            || $persistedRole !== $expectedRole
            || ! $permissionsMatch
        ) {
            return sprintf(
                '[APPLIED] Resolusi `%s` `%s` gagal bertahan pasca-sinkronisasi (perubahan dibatalkan): status akhir sync=%s role=%s source=%s group=%s',
                $flag,
                $resolvedItem['username'],
                $syncStatus,
                $persistedRole ?? $detailRole ?? '-',
                $persistedSource ?? $detailSource ?? 'null',
                $groupName,
            );
        }

        return null;
    }

    private function findUserByNormalizedUsernameOrFail(string $normalizedUsername): User
    {
        $user = User::query()
            ->whereRaw('LOWER(TRIM(username)) = ?', [$normalizedUsername])
            ->first();

        if (! $user instanceof User) {
            throw new InvalidArgumentException("Akun pengguna dengan username `{$normalizedUsername}` tidak ditemukan.");
        }

        return $user;
    }

    /**
     * @return array{role: string, permissions: list<string>, source: string, permissions_verified: bool}|null
     */
    private function recoverRevokedLocalProfileFromRow(
        object $row,
        string $devAdminUsername,
        bool $legacyUserTableAvailable,
        bool $masterDataAuditAvailable,
        bool $legacyLogUserAvailable,
    ): ?array {
        $username = strtolower(trim((string) ($row->username ?? '')));
        if ($legacyUserTableAvailable && $username !== '' && $this->legacyUserRowExists($username)) {
            return null;
        }

        $rawPermissions = json_decode((string) ($row->permissions ?? ''), true);
        if (! is_array($rawPermissions) || $rawPermissions !== []) {
            return null;
        }

        $canonicalRole = User::normalizeRoleName(trim((string) ($row->role ?? '')));
        if ($canonicalRole !== User::ROLE_USER) {
            return null;
        }

        $email = strtolower(trim((string) ($row->email ?? '')));
        $userId = property_exists($row, 'id') && is_numeric($row->id) ? (int) $row->id : 0;

        return $this->resolveVerifiableLocalProfile(
            userId: $userId,
            username: $username,
            email: $email,
            devAdminUsername: $devAdminUsername,
            masterDataAuditAvailable: $masterDataAuditAvailable,
            legacyLogUserAvailable: $legacyLogUserAvailable,
        );
    }

    /**
     * Rekonsiliasi akun `needs_review` yang mungkin membawa daftar izin sintetis dari migrasi lama
     * berdasarkan catatan audit/seeder lokal yang benar-benar terverifikasi.
     *
     * @return array{role: string, permissions: list<string>, source: string}|null
     */
    private function reconcileNeedsReviewFromVerifiableHistory(
        object $row,
        string $devAdminUsername,
        bool $legacyUserTableAvailable,
        bool $masterDataAuditAvailable,
        bool $legacyLogUserAvailable,
    ): ?array {
        $username = strtolower(trim((string) ($row->username ?? '')));
        if ($legacyUserTableAvailable && $username !== '' && $this->legacyUserRowExists($username)) {
            return null;
        }

        $rawPermissions = json_decode((string) ($row->permissions ?? ''), true);
        if (! is_array($rawPermissions)) {
            return null;
        }

        $currentPermissions = array_values(array_unique(array_filter($rawPermissions, 'is_string')));
        sort($currentPermissions);

        $email = strtolower(trim((string) ($row->email ?? '')));
        $userId = property_exists($row, 'id') && is_numeric($row->id) ? (int) $row->id : 0;

        $recovered = $this->resolveVerifiableLocalProfile(
            userId: $userId,
            username: $username,
            email: $email,
            devAdminUsername: $devAdminUsername,
            masterDataAuditAvailable: $masterDataAuditAvailable,
            legacyLogUserAvailable: $legacyLogUserAvailable,
        );
        if ($recovered === null) {
            return null;
        }

        $expectedPermissions = $recovered['permissions_verified'] ? $recovered['permissions'] : [];
        sort($expectedPermissions);

        if ($recovered['permissions_verified']) {
            if ($currentPermissions === []) {
                return null;
            }

            if ($this->findPermissionsOutsideBaseline($expectedPermissions, $currentPermissions) !== []) {
                // Snapshot audit lebih luas dari izin tersimpan saat ini: jangan otomatis memperluas daftar izin.
                return null;
            }
        }

        $currentRole = User::normalizeRoleName(trim((string) ($row->role ?? '')));
        $expectedRole = $recovered['role'];
        $expectedSource = $recovered['source'];

        if (
            $currentPermissions === $expectedPermissions
            && $currentRole === $expectedRole
            && $expectedSource === self::SOURCE_NEEDS_REVIEW
        ) {
            return null;
        }

        return [
            'role' => $expectedRole,
            'permissions' => $expectedPermissions,
            'source' => $expectedSource,
        ];
    }

    /**
     * Tinjau ulang akun berstatus `user_role` dari pemulihan lama: pertahankan yang memiliki bukti
     * persetujuan CLI (`approve_local`) atau snapshot terverifikasi yang mencakup izin tersimpan,
     * dan kembalikan pemulihan penuh berbasis role-only ke `needs_review` tanpa izin.
     *
     * @param  list<string>  $adminPermissionSet
     * @return array{role: string, permissions: list<string>, source: string}|null
     */
    private function reconcileExistingUserRoleFromHistory(
        object $row,
        array $adminPermissionSet,
        string $devAdminUsername,
        bool $legacyUserTableAvailable,
        bool $masterDataAuditAvailable,
        bool $legacyLogUserAvailable,
    ): ?array {
        $username = strtolower(trim((string) ($row->username ?? '')));
        if ($legacyUserTableAvailable && $username !== '' && $this->legacyUserRowExists($username)) {
            return null;
        }

        $currentPermissions = $this->extractSortedPermissions($row->permissions ?? null);
        if ($currentPermissions === null || $currentPermissions === []) {
            return null;
        }

        $email = strtolower(trim((string) ($row->email ?? '')));
        $userId = property_exists($row, 'id') && is_numeric($row->id) ? (int) $row->id : 0;
        $currentRole = User::normalizeRoleName(trim((string) ($row->role ?? '')));

        $hasRoleOnlyHistory = false;
        $latestVerifiedSnapshot = null;

        if ($masterDataAuditAvailable && ($userId > 0 || $username !== '')) {
            $auditEntries = $this->masterDataAuditQuery($userId, $username)
                ->whereNull('legacy_user_id')
                ->whereBetween('status_code', [200, 299])
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->get(['action', 'user_role', 'metadata']);

            foreach ($auditEntries as $entry) {
                $decodedMeta = is_string($entry->metadata ?? null)
                    ? json_decode($entry->metadata, true)
                    : ($entry->metadata ?? null);

                if (
                    ($entry->action ?? null) === 'approve_local'
                    && is_array($decodedMeta)
                    && ($decodedMeta['approved_via'] ?? null) === 'simrs:map-legacy-permissions'
                    && is_array($decodedMeta['permissions'] ?? null)
                ) {
                    $approvedPerms = $this->normalizeRecognizedPermissions($decodedMeta['permissions']);
                    if ($this->findPermissionsOutsideBaseline($currentPermissions, $approvedPerms) === []) {
                        return null;
                    }
                }
            }

            foreach ($auditEntries as $entry) {
                $profile = $this->mapAuditEntryToProfile(
                    rawRole: (string) ($entry->user_role ?? ''),
                    rawMetadata: $entry->metadata ?? null,
                );
                if ($profile === null) {
                    continue;
                }

                if ($profile['permissions_verified']) {
                    $latestVerifiedSnapshot = $profile;
                    break;
                }

                $hasRoleOnlyHistory = true;
            }
        }

        if ($latestVerifiedSnapshot !== null) {
            if ($this->findPermissionsOutsideBaseline($currentPermissions, $latestVerifiedSnapshot['permissions']) === []) {
                return null;
            }

            $snapshotRole = $currentRole !== User::ROLE_USER ? $currentRole : $latestVerifiedSnapshot['role'];

            return [
                'role' => $snapshotRole,
                'permissions' => $latestVerifiedSnapshot['permissions'],
                'source' => self::SOURCE_NEEDS_REVIEW,
            ];
        }

        if (! $hasRoleOnlyHistory && $legacyLogUserAvailable && $username !== '') {
            $hasRoleOnlyHistory = $this->hasMatchingLegacyRoleOnlyLog($username);
        }

        if (! $hasRoleOnlyHistory) {
            return null;
        }

        $isBuiltInAdminAccount = ($username === 'admin' || ($devAdminUsername !== '' && $username === $devAdminUsername))
            && $email === 'admin@example.com';

        if (! $isBuiltInAdminAccount && ! $this->containsElevatedWriteOrWildcardPermissions($currentPermissions, $adminPermissionSet)) {
            return null;
        }

        return [
            'role' => $currentRole !== User::ROLE_USER ? $currentRole : User::ROLE_ADMIN,
            'permissions' => [],
            'source' => self::SOURCE_NEEDS_REVIEW,
        ];
    }

    /**
     * @return list<string>|null
     */
    private function extractSortedPermissions(mixed $rawJsonPermissions): ?array
    {
        if (! is_string($rawJsonPermissions)) {
            return null;
        }

        $decoded = json_decode($rawJsonPermissions, true);
        if (! is_array($decoded)) {
            return null;
        }

        $sorted = array_values(array_unique(array_filter($decoded, 'is_string')));
        sort($sorted);

        return $sorted;
    }

    /**
     * @param  list<string>  $candidatePermissions
     * @param  list<string>  $baselinePermissions
     * @return list<string>
     */
    private function findPermissionsOutsideBaseline(array $candidatePermissions, array $baselinePermissions): array
    {
        if (in_array('*', $baselinePermissions, true)) {
            return [];
        }

        $hasMasterDataWildcard = in_array('master-data.*', $baselinePermissions, true);
        $outside = [];

        foreach ($candidatePermissions as $permission) {
            if (in_array($permission, $baselinePermissions, true)) {
                continue;
            }

            if ($hasMasterDataWildcard && str_starts_with($permission, 'master-data.')) {
                continue;
            }

            $outside[] = $permission;
        }

        return array_values(array_unique($outside));
    }

    /**
     * @param  list<string>  $permissions
     * @param  list<string>  $adminPermissionSet
     */
    private function containsElevatedWriteOrWildcardPermissions(array $permissions, array $adminPermissionSet): bool
    {
        $sorted = $permissions;
        sort($sorted);

        if ($sorted === $adminPermissionSet) {
            return true;
        }

        foreach ($permissions as $permission) {
            if (in_array($permission, [
                User::PERMISSION_MASTER_DATA_WRITE,
                User::PERMISSION_MASTER_DATA_STATUS,
                'master-data.*',
                '*',
            ], true)) {
                return true;
            }
        }

        return false;
    }

    private function hasMatchingLegacyRoleOnlyLog(string $username): bool
    {
        try {
            $legacyEntries = DB::connection('legacy')
                ->table('log_user')
                ->whereRaw('LOWER(TRIM(user)) = ?', [$username])
                ->whereIn('status', [1, '1'])
                ->where(function ($query): void {
                    $query->whereNull('deleted_at')
                        ->orWhere('deleted_at', '0000-00-00 00:00:00')
                        ->orWhere('deleted_at', '0000-00-00');
                })
                ->orderByDesc('waktu')
                ->orderByDesc('id')
                ->get(['role', 'log']);

            foreach ($legacyEntries as $entry) {
                $logText = (string) ($entry->log ?? '');
                if (preg_match('/\(HTTP\s+2\d{2},\s*legacy_user_id:\s*null\)/i', $logText) !== 1) {
                    continue;
                }

                if ($this->mapAuditRoleToProfile((string) ($entry->role ?? '')) !== null) {
                    return true;
                }
            }
        } catch (Throwable) {
            return false;
        }

        return false;
    }

    /**
     * Pulihkan role & hanya daftar izin yang dapat diverifikasi untuk akun `simrs_revoked` tanpa padanan `tbl_user`.
     * Catatan lama yang hanya memuat role memulihkan role ke `needs_review` dengan `permissions = []` agar operator meninjau izinnya.
     *
     * @return array{role: string, permissions: list<string>, source: string, permissions_verified: bool}|null
     */
    private function resolveVerifiableLocalProfile(
        int $userId,
        string $username,
        string $email,
        string $devAdminUsername,
        bool $masterDataAuditAvailable,
        bool $legacyLogUserAvailable,
    ): ?array {
        if ($this->hasLegacyUserIdInAuditTrails($userId, $username, $masterDataAuditAvailable, $legacyLogUserAvailable)) {
            return null;
        }

        $fallbackRoleOnlyProfile = null;

        if ($masterDataAuditAvailable && ($userId > 0 || $username !== '')) {
            $auditEntries = $this->masterDataAuditQuery($userId, $username)
                ->whereNull('legacy_user_id')
                ->whereBetween('status_code', [200, 299])
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->get(['user_role', 'metadata']);

            foreach ($auditEntries as $entry) {
                $profile = $this->mapAuditEntryToProfile(
                    rawRole: (string) ($entry->user_role ?? ''),
                    rawMetadata: $entry->metadata ?? null,
                );
                if ($profile === null) {
                    continue;
                }

                if ($profile['permissions_verified']) {
                    return $profile;
                }

                if ($fallbackRoleOnlyProfile === null) {
                    $fallbackRoleOnlyProfile = $profile;
                }
            }
        }

        if ($fallbackRoleOnlyProfile !== null) {
            return $fallbackRoleOnlyProfile;
        }

        if ($legacyLogUserAvailable && $username !== '') {
            try {
                $legacyEntries = DB::connection('legacy')
                    ->table('log_user')
                    ->whereRaw('LOWER(TRIM(user)) = ?', [$username])
                    ->whereIn('status', [1, '1'])
                    ->where(function ($query): void {
                        $query->whereNull('deleted_at')
                            ->orWhere('deleted_at', '0000-00-00 00:00:00')
                            ->orWhere('deleted_at', '0000-00-00');
                    })
                    ->orderByDesc('waktu')
                    ->orderByDesc('id')
                    ->get(['role', 'log']);

                foreach ($legacyEntries as $entry) {
                    $logText = (string) ($entry->log ?? '');
                    if (preg_match('/\(HTTP\s+2\d{2},\s*legacy_user_id:\s*null\)/i', $logText) !== 1) {
                        continue;
                    }

                    $profile = $this->mapAuditRoleToProfile((string) ($entry->role ?? ''));
                    if ($profile !== null) {
                        return $profile;
                    }
                }
            } catch (Throwable) {
                return null;
            }
        }

        $isSeededLocalAdmin = ($username === 'admin' || ($devAdminUsername !== '' && $username === $devAdminUsername))
            && $email === 'admin@example.com';

        if ($isSeededLocalAdmin) {
            return [
                'role' => User::ROLE_ADMIN,
                'permissions' => [],
                'source' => self::SOURCE_NEEDS_REVIEW,
                'permissions_verified' => false,
            ];
        }

        return null;
    }

    private function hasLegacyUserIdInAuditTrails(
        int $userId,
        string $username,
        bool $masterDataAuditAvailable,
        bool $legacyLogUserAvailable,
    ): bool {
        if ($masterDataAuditAvailable && ($userId > 0 || $username !== '')) {
            $hasMasterAuditLegacyId = $this->masterDataAuditQuery($userId, $username)
                ->whereNotNull('legacy_user_id')
                ->exists();

            if ($hasMasterAuditLegacyId) {
                return true;
            }
        }

        if ($legacyLogUserAvailable && $username !== '') {
            try {
                $legacyLogs = DB::connection('legacy')
                    ->table('log_user')
                    ->whereRaw('LOWER(TRIM(user)) = ?', [$username])
                    ->get(['log']);

                foreach ($legacyLogs as $entry) {
                    if (preg_match('/legacy_user_id:\s*\d+/i', (string) ($entry->log ?? '')) === 1) {
                        return true;
                    }
                }
            } catch (Throwable) {
                return false;
            }
        }

        return false;
    }

    private function masterDataAuditQuery(int $userId, string $username): Builder
    {
        return DB::table('master_data_audit_logs')
            ->where(function (Builder $query) use ($userId, $username): void {
                if ($userId > 0) {
                    $query->where('user_id', $userId);
                    if ($username !== '') {
                        $query->orWhere(function (Builder $fallback) use ($username): void {
                            $fallback->whereNull('user_id')
                                ->whereRaw('LOWER(TRIM(username)) = ?', [$username]);
                        });
                    }
                } elseif ($username !== '') {
                    $query->whereRaw('LOWER(TRIM(username)) = ?', [$username]);
                }
            });
    }

    /**
     * @return array{role: string, permissions: list<string>, source: string, permissions_verified: bool}|null
     */
    private function mapAuditEntryToProfile(string $rawRole, mixed $rawMetadata): ?array
    {
        $canonicalRole = User::normalizeRoleName($rawRole);
        $isKnownRole = $canonicalRole === User::ROLE_ADMIN || in_array($canonicalRole, User::CLINICAL_ROLES, true);

        $decodedMeta = is_string($rawMetadata)
            ? json_decode($rawMetadata, true)
            : $rawMetadata;

        if (is_array($decodedMeta) && is_array($decodedMeta['permissions'] ?? null)) {
            $verifiedPermissions = $this->normalizeRecognizedPermissions($decodedMeta['permissions']);
            if ($verifiedPermissions !== [] && ($isKnownRole || $canonicalRole === User::ROLE_USER)) {
                return [
                    'role' => $canonicalRole,
                    'permissions' => $verifiedPermissions,
                    'source' => self::SOURCE_NEEDS_REVIEW,
                    'permissions_verified' => true,
                ];
            }
        }

        return $this->mapAuditRoleToProfile($rawRole);
    }

    /**
     * Catatan audit lama yang hanya mencatat role tidak cukup membuktikan cakupan izin;
     * pertahankan `permissions = []` agar operator meninjau daftar izin sebelum akses dibuka.
     *
     * @return array{role: string, permissions: list<string>, source: string, permissions_verified: bool}|null
     */
    private function mapAuditRoleToProfile(string $rawRole): ?array
    {
        $canonicalRole = User::normalizeRoleName($rawRole);

        if ($canonicalRole === User::ROLE_ADMIN || in_array($canonicalRole, User::CLINICAL_ROLES, true)) {
            return [
                'role' => $canonicalRole,
                'permissions' => [],
                'source' => self::SOURCE_NEEDS_REVIEW,
                'permissions_verified' => false,
            ];
        }

        return null;
    }

    /**
     * @param  array<mixed>  $rawPermissions
     * @return list<string>
     */
    private function normalizeRecognizedPermissions(array $rawPermissions): array
    {
        $normalized = [];
        foreach ($rawPermissions as $permission) {
            if (! is_string($permission)) {
                continue;
            }
            $trimmed = trim($permission);
            if ($trimmed === '*' || $trimmed === 'master-data.*' || in_array($trimmed, User::MASTER_DATA_PERMISSIONS, true)) {
                $normalized[] = $trimmed;
            }
        }

        $normalized = array_values(array_unique($normalized));
        sort($normalized);

        return $normalized;
    }

    /**
     * @param  list<string>  $rawGrantPermissions
     * @return list<string>
     */
    private function parseValidatedGrantPermissions(array $rawGrantPermissions): array
    {
        $tokens = [];
        foreach ($rawGrantPermissions as $entry) {
            foreach (explode(',', $entry) as $part) {
                $trimmed = trim($part);
                if ($trimmed !== '') {
                    $tokens[] = $trimmed;
                }
            }
        }

        if ($tokens === []) {
            return [];
        }

        $allowed = array_merge(User::MASTER_DATA_PERMISSIONS, ['master-data.*', '*']);
        $invalid = array_values(array_diff($tokens, $allowed));
        if ($invalid !== []) {
            throw new InvalidArgumentException(
                'Daftar izin pada --grant-permissions tidak dikenal: '.implode(', ', $invalid)
            );
        }

        $unique = array_values(array_unique($tokens));
        sort($unique);

        return $unique;
    }

    private function legacyUserRowExists(string $normalizedUsername): bool
    {
        try {
            return DB::connection('legacy')
                ->table('tbl_user')
                ->whereRaw('LOWER(TRIM(username)) = ?', [$normalizedUsername])
                ->exists();
        } catch (Throwable) {
            return false;
        }
    }

    private function hasSimrsAccountRecord(User $user): bool
    {
        return $this->findSimrsUserRow($user, activeOnly: false) !== null;
    }

    private function isSimrsTrackedSource(User $user): bool
    {
        return in_array($user->permission_source, [
            self::SOURCE_SIMRS_USER_GROUP,
            self::SOURCE_SIMRS_REVOKED,
        ], true);
    }

    private function isSimrsManagedAccount(User $user): bool
    {
        // Akun bertanda sumber SIMRS tetap terkelola walau baris `tbl_user` telah dihapus
        // atau tabel otorisasi SIMRS tidak lengkap, sehingga haknya dicabut fail-closed.
        return $this->isSimrsTrackedSource($user) || $this->hasSimrsAccountRecord($user);
    }

    private function hasPreviouslyGrantedAccess(User $user): bool
    {
        if (User::normalizeRoleName($user->role) !== User::ROLE_USER) {
            return true;
        }

        return is_array($user->permissions) && $user->permissions !== [];
    }

    private function findSimrsUserRow(User $user, bool $activeOnly = true): ?object
    {
        if (! $this->canEvaluateSimrsPrivileges()) {
            return null;
        }

        $username = strtolower(trim((string) $user->username));
        if ($username === '') {
            return null;
        }

        $legacySchema = Schema::connection('legacy');
        $query = DB::connection('legacy')->table('tbl_user')
            ->whereRaw('LOWER(TRIM(username)) = ?', [$username]);

        if ($activeOnly) {
            $query->whereIn('status', [1, '1'])
                ->where(function ($q): void {
                    $q->whereNull('deleted_at')
                        ->orWhere('deleted_at', '0000-00-00 00:00:00')
                        ->orWhere('deleted_at', '0000-00-00');
                });

            if ($legacySchema->hasColumn('tbl_user', 'is_active')) {
                $query->whereIn('is_active', [1, '1']);
            }
        }

        if ($legacySchema->hasColumn('tbl_user', 'is_active')) {
            $query->orderByDesc('is_active');
        }

        return $query->orderBy('id')->first(['id', 'username']);
    }

    /**
     * @return array{role: string, permissions: list<string>, source: string, group_name: string}|null
     */
    private function resolveFromSimrsPrivileges(User $user): ?array
    {
        $legacyUser = $this->findSimrsUserRow($user, activeOnly: true);
        if (! $legacyUser) {
            return null;
        }

        try {
            $groups = DB::connection('legacy')->table('tbl_user_privileges as p')
                ->join('tbl_user_group as g', 'g.id', '=', 'p.id_user_group')
                ->where('p.id_user', $legacyUser->id)
                ->whereIn('p.status', [1, '1'])
                ->where(function ($q): void {
                    $q->whereNull('p.deleted_at')
                        ->orWhere('p.deleted_at', '0000-00-00 00:00:00')
                        ->orWhere('p.deleted_at', '0000-00-00');
                })
                ->whereIn('g.status', [1, '1'])
                ->where(function ($q): void {
                    $q->whereNull('g.deleted_at')
                        ->orWhere('g.deleted_at', '0000-00-00 00:00:00')
                        ->orWhere('g.deleted_at', '0000-00-00');
                })
                ->orderByDesc('p.is_default')
                ->orderBy('p.id')
                ->get(['g.id as group_id', 'g.nama as group_name', 'p.is_default']);
        } catch (QueryException $exception) {
            LegacyAccess::clearCache();
            if (! $this->canEvaluateSimrsPrivileges()) {
                return null;
            }

            throw $exception;
        }

        if ($groups->isEmpty()) {
            return null;
        }

        // Prioritaskan admin bila akun memegang grup admin aktif; jika tidak, ambil grup default/pertama yang dikenali.
        $candidates = [];
        foreach ($groups as $row) {
            $canonicalRole = $this->resolveGroupRole((int) $row->group_id, (string) $row->group_name);
            if ($canonicalRole === null) {
                continue;
            }
            $candidates[] = [
                'role' => $canonicalRole,
                'group_name' => trim((string) $row->group_name),
            ];
        }

        if ($candidates === []) {
            return null;
        }

        foreach ($candidates as $candidate) {
            if ($candidate['role'] === User::ROLE_ADMIN) {
                return [
                    'role' => User::ROLE_ADMIN,
                    'permissions' => User::MASTER_DATA_PERMISSIONS,
                    'source' => self::SOURCE_SIMRS_USER_GROUP,
                    'group_name' => $candidate['group_name'],
                ];
            }
        }

        $chosen = $candidates[0];

        return [
            'role' => $chosen['role'],
            'permissions' => [User::PERMISSION_MASTER_DATA_OPTIONS],
            'source' => self::SOURCE_SIMRS_USER_GROUP,
            'group_name' => $chosen['group_name'],
        ];
    }

    private function resolveGroupRole(int $groupId, string $groupName): ?string
    {
        $normalizedName = strtolower(trim((string) preg_replace('/\s+/', ' ', $groupName)));
        if ($normalizedName !== '') {
            if ($normalizedName === User::ROLE_ADMIN) {
                return User::ROLE_ADMIN;
            }

            if (array_key_exists($normalizedName, User::ROLE_ALIASES)) {
                return User::ROLE_ALIASES[$normalizedName];
            }

            if (in_array($normalizedName, User::CLINICAL_ROLES, true)) {
                return $normalizedName;
            }
        }

        return self::GROUP_ROLE_BY_ID[$groupId] ?? null;
    }
}
