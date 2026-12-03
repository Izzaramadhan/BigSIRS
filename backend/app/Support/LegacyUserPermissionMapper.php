<?php

namespace App\Support;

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
     * atau dicabut (`simrs_revoked`) sebelum rollout.
     *
     * @param  list<string>  $approveLocalUsernames
     * @param  list<string>  $revokeUsernames
     * @return array{
     *     approved: list<array{user_id: int, username: string, role: string, source: string}>,
     *     revoked: list<array{user_id: int, username: string, role: string, source: string}>
     * }
     */
    public function resolveNeedsReviewAccounts(array $approveLocalUsernames, array $revokeUsernames, bool $dryRun = false): array
    {
        $normalize = static fn (array $names): array => array_values(array_unique(array_filter(
            array_map(static fn (string $name): string => strtolower(trim($name)), $names),
            static fn (string $name): bool => $name !== '',
        )));

        $approveList = $normalize($approveLocalUsernames);
        $revokeList = $normalize($revokeUsernames);
        $overlap = array_values(array_intersect($approveList, $revokeList));
        if ($overlap !== []) {
            throw new InvalidArgumentException(
                'Username tidak boleh berada di daftar --approve-local dan --revoke-review sekaligus: '.implode(', ', $overlap)
            );
        }

        /** @var list<array{user: User, canonical_role: string, permissions: ?list<string>}> $validatedApprovals */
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

                $validatedApprovals[] = [
                    'user' => $user,
                    'canonical_role' => $recovered['role'],
                    'permissions' => $recovered['permissions'],
                ];

                continue;
            }

            if ($user->permission_source !== self::SOURCE_NEEDS_REVIEW && $user->permission_source !== self::SOURCE_USER_ROLE) {
                throw new InvalidArgumentException(
                    "Akun `{$user->username}` tidak berstatus `needs_review` (status saat ini: {$currentSource}, role=`{$user->role}`)."
                );
            }

            if (! is_array($user->permissions) || $user->permissions === []) {
                throw new InvalidArgumentException(
                    "Akun `{$user->username}` tidak memiliki daftar izin tersimpan untuk disetujui sebagai akun lokal (status saat ini: {$currentSource}, role=`{$user->role}`)."
                );
            }

            $validatedApprovals[] = [
                'user' => $user,
                'canonical_role' => User::normalizeRoleName($user->role),
                'permissions' => null,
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

        $persist = function () use ($validatedApprovals, $validatedRevocations, $dryRun, &$approved, &$revoked): void {
            foreach ($validatedApprovals as $entry) {
                $user = $entry['user'];
                $canonicalRole = $entry['canonical_role'];

                if (! $dryRun) {
                    $user->role = $canonicalRole;
                    if ($entry['permissions'] !== null) {
                        $user->permissions = $entry['permissions'];
                    }
                    $user->permission_source = self::SOURCE_USER_ROLE;
                    $user->save();
                }

                $approved[] = [
                    'user_id' => (int) $user->id,
                    'username' => (string) $user->username,
                    'role' => $canonicalRole,
                    'source' => self::SOURCE_USER_ROLE,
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
                ];
            }
        };

        if ($dryRun) {
            $persist();
        } else {
            DB::transaction($persist);
        }

        return [
            'approved' => $approved,
            'revoked' => $revoked,
        ];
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
     * @return array{role: string, permissions: list<string>, source: string}|null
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
     * Pulihkan role & izin kanonik untuk akun `simrs_revoked` tanpa padanan `tbl_user`
     * hanya jika terdapat catatan audit atau profil seeder lokal yang terverifikasi bebas `legacy_user_id`.
     *
     * @return array{role: string, permissions: list<string>, source: string}|null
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

        $isSeededLocalAdmin = ($username === 'admin' || ($devAdminUsername !== '' && $username === $devAdminUsername))
            && $email === 'admin@example.com';

        if ($isSeededLocalAdmin) {
            return [
                'role' => User::ROLE_ADMIN,
                'permissions' => User::MASTER_DATA_PERMISSIONS,
                'source' => self::SOURCE_USER_ROLE,
            ];
        }

        if ($masterDataAuditAvailable && ($userId > 0 || $username !== '')) {
            $auditEntries = $this->masterDataAuditQuery($userId, $username)
                ->whereNull('legacy_user_id')
                ->whereBetween('status_code', [200, 299])
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->get(['user_role']);

            foreach ($auditEntries as $entry) {
                $recovered = $this->mapAuditRoleToProfile((string) ($entry->user_role ?? ''));
                if ($recovered !== null) {
                    return $recovered;
                }
            }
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

                    $recovered = $this->mapAuditRoleToProfile((string) ($entry->role ?? ''));
                    if ($recovered !== null) {
                        return $recovered;
                    }
                }
            } catch (Throwable) {
                return null;
            }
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
     * @return array{role: string, permissions: list<string>, source: string}|null
     */
    private function mapAuditRoleToProfile(string $rawRole): ?array
    {
        $canonicalRole = User::normalizeRoleName($rawRole);

        if ($canonicalRole === User::ROLE_ADMIN) {
            return [
                'role' => User::ROLE_ADMIN,
                'permissions' => User::MASTER_DATA_PERMISSIONS,
                'source' => self::SOURCE_NEEDS_REVIEW,
            ];
        }

        if (in_array($canonicalRole, User::CLINICAL_ROLES, true)) {
            return [
                'role' => $canonicalRole,
                'permissions' => [User::PERMISSION_MASTER_DATA_OPTIONS],
                'source' => self::SOURCE_NEEDS_REVIEW,
            ];
        }

        return null;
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
