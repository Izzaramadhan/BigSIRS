<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Memetakan akun lama (`role = 'user'` atau role alias SIMRS dengan `permissions = null`)
 * ke role kanonik + izin eksplisit Master Data secara fail-closed, termasuk pencabutan
 * otomatis saat hak/grup di SIMRS dinonaktifkan atau diubah.
 */
class LegacyUserPermissionMapper
{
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
        if ($this->hasSimrsAccountRecord($user)) {
            $simrsResolved = $this->resolveFromSimrsPrivileges($user);
            if ($simrsResolved !== null) {
                return $simrsResolved;
            }

            if ($this->hasPreviouslyGrantedAccess($user)) {
                return [
                    'role' => User::ROLE_USER,
                    'permissions' => [],
                    'source' => 'simrs_revoked',
                    'group_name' => null,
                ];
            }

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
                'source' => 'user_role',
                'group_name' => $user->role,
            ];
        }

        if (in_array($canonicalFromExisting, User::CLINICAL_ROLES, true)) {
            return [
                'role' => $canonicalFromExisting,
                'permissions' => [User::PERMISSION_MASTER_DATA_OPTIONS],
                'source' => array_key_exists($rawNormalized, User::ROLE_ALIASES) ? 'legacy_role_alias' : 'user_role',
                'group_name' => $user->role,
            ];
        }

        if ($canonicalFromExisting !== User::ROLE_USER) {
            return null;
        }

        return $this->resolveFromSimrsPrivileges($user);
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
     * Sinkronkan role & izin saat login, termasuk mencabut hak bila grup SIMRS dinonaktifkan.
     */
    public function syncOnLogin(User $user): bool
    {
        $result = $this->syncUser($user, dryRun: false, force: false);

        return in_array($result['status'], ['updated', 'revoked'], true);
    }

    /**
     * @return array{
     *     status: 'updated'|'revoked'|'unchanged'|'skipped'|'unmapped',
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
        $isSimrsManaged = $this->hasSimrsAccountRecord($user);
        if (! $force && ! $isSimrsManaged && is_array($user->permissions)) {
            return [
                'status' => 'skipped',
                'user_id' => (int) $user->id,
                'username' => (string) $user->username,
                'old_role' => $user->role,
                'new_role' => $user->role,
                'source' => null,
                'group_name' => null,
            ];
        }

        $resolved = $this->resolveForUser($user, $force);
        if ($resolved === null) {
            return [
                'status' => 'unmapped',
                'user_id' => (int) $user->id,
                'username' => (string) $user->username,
                'old_role' => $user->role,
                'new_role' => $user->role,
                'source' => null,
                'group_name' => null,
            ];
        }

        $currentPermissions = is_array($user->permissions) ? $user->permissions : null;
        if ($user->role === $resolved['role'] && $currentPermissions === $resolved['permissions']) {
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
            $user->save();
        }

        return [
            'status' => $resolved['source'] === 'simrs_revoked' ? 'revoked' : 'updated',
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

    private function canEvaluateSimrsPrivileges(): bool
    {
        return LegacyAccess::isAvailable('tbl_user')
            && LegacyAccess::isAvailable('tbl_user_privileges')
            && LegacyAccess::isAvailable('tbl_user_group');
    }

    private function hasSimrsAccountRecord(User $user): bool
    {
        return $this->findSimrsUserRow($user, activeOnly: false) !== null;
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
                    'source' => 'simrs_user_group',
                    'group_name' => $candidate['group_name'],
                ];
            }
        }

        $chosen = $candidates[0];

        return [
            'role' => $chosen['role'],
            'permissions' => [User::PERMISSION_MASTER_DATA_OPTIONS],
            'source' => 'simrs_user_group',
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
