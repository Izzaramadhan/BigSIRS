<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Models\Logistics\StockMutation;
use App\Models\Logistics\StockOpname;
use App\Support\LegacyAccess;
use App\Support\LegacyUserPermissionMapper;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Contracts\HasAbilities;
use Laravel\Sanctum\HasApiTokens;
use Laravel\Sanctum\PersonalAccessToken;
use Mockery\MockInterface;

/**
 * @property array<int, string>|null $permissions
 * @property string|null $permission_source
 */
#[Fillable(['name', 'email', 'username', 'role', 'permissions', 'permission_source', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /**
     * @use HasFactory<UserFactory>
     * @use HasApiTokens<HasAbilities>
     */
    use HasApiTokens, HasFactory, Notifiable;

    public const ROLE_ADMIN = 'admin';

    public const ROLE_CLINICAL = 'clinical';

    public const ROLE_USER = 'user';

    public const PERMISSION_MASTER_DATA_READ = 'master-data.read';

    public const PERMISSION_MASTER_DATA_WRITE = 'master-data.write';

    public const PERMISSION_MASTER_DATA_OPTIONS = 'master-data.options';

    public const PERMISSION_MASTER_DATA_STATUS = 'master-data.status';

    public const PERMISSION_MASTER_DATA_EXPORT = 'master-data.export';

    public const MASTER_DATA_PERMISSIONS = [
        self::PERMISSION_MASTER_DATA_READ,
        self::PERMISSION_MASTER_DATA_WRITE,
        self::PERMISSION_MASTER_DATA_OPTIONS,
        self::PERMISSION_MASTER_DATA_STATUS,
        self::PERMISSION_MASTER_DATA_EXPORT,
    ];

    public const MENU_PREFIX = 'menu:';

    public const MENU_WILDCARD = 'menu:*';

    public const MENU_MASTER_DATA_WILDCARD = 'menu:masterdata/*';

    public const MENU_MASTER_DATA_BUILDINGS = 'menu:masterdata/gedung/';

    public const MENU_MASTER_DATA_FLOORS = 'menu:masterdata/lantai/';

    public const MENU_MASTER_DATA_WARDS = 'menu:masterdata/bangsal/';

    public const MENU_MASTER_DATA_ROOM_CLASSES = 'menu:masterdata/kelas/';

    public const MENU_MASTER_DATA_ROOMS = 'menu:masterdata/kamar/';

    public const MENU_MASTER_DATA_BEDS = 'menu:masterdata/bed/';

    public const MENU_MASTER_DATA_POLYCLINICS = 'menu:masterdata/poliklinik/';

    public const MENU_MASTER_DATA_EMPLOYEES = 'menu:masterdata/pegawai/';

    public const MENU_MASTER_DATA_DOCTORS = 'menu:masterdata/dokter/';

    public const MENU_MASTER_DATA_DOCTOR_SCHEDULES = 'menu:masterdata/jadwal_dokter/';

    public const MASTER_DATA_FACILITY_MENUS = [
        self::MENU_MASTER_DATA_BUILDINGS,
        self::MENU_MASTER_DATA_FLOORS,
        self::MENU_MASTER_DATA_WARDS,
        self::MENU_MASTER_DATA_ROOM_CLASSES,
        self::MENU_MASTER_DATA_ROOMS,
        self::MENU_MASTER_DATA_BEDS,
    ];

    public const MASTER_DATA_SDM_MENUS = [
        self::MENU_MASTER_DATA_POLYCLINICS,
        self::MENU_MASTER_DATA_EMPLOYEES,
        self::MENU_MASTER_DATA_DOCTORS,
        self::MENU_MASTER_DATA_DOCTOR_SCHEDULES,
    ];

    public const ADMIN_DEFAULT_PERMISSIONS = [
        ...self::MASTER_DATA_PERMISSIONS,
        self::MENU_WILDCARD,
    ];

    public const CLINICAL_ROLES = [
        self::ROLE_CLINICAL,
        'doctor',
        'nurse',
        'midwife',
        'pharmacist',
        'assistant_pharmacist',
        'lab',
        'radiographer',
        'registration',
        'medical_records',
        'billing',
        'coas',
    ];

    /**
     * Alias nama role/grup SIMRS lama ke role kanonik aplikasi.
     *
     * @var array<string, string>
     */
    public const ROLE_ALIASES = [
        'administrator' => self::ROLE_ADMIN,
        'klinis' => self::ROLE_CLINICAL,
        'dokter' => 'doctor',
        'dr' => 'doctor',
        'perawat' => 'nurse',
        'perawat ibs' => 'nurse',
        'perawat vk' => 'nurse',
        'bidan' => 'midwife',
        'apoteker' => 'pharmacist',
        'farmasi' => 'pharmacist',
        'asisten apoteker' => 'assistant_pharmacist',
        'laboran' => 'lab',
        'analis lab' => 'lab',
        'radiografer' => 'radiographer',
        'pendaftaran' => 'registration',
        'admisi' => 'registration',
        'rekam medis' => 'medical_records',
        'kasir' => 'billing',
        'bill-dev' => 'billing',
        'koas' => 'coas',
    ];

    public static function normalizeRoleName(?string $role): string
    {
        $normalized = strtolower(trim((string) preg_replace('/\s+/', ' ', (string) $role)));
        if ($normalized === '') {
            return self::ROLE_USER;
        }

        return self::ROLE_ALIASES[$normalized] ?? $normalized;
    }

    protected $attributes = [
        'role' => self::ROLE_USER,
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'permissions' => 'array',
        ];
    }

    /**
     * Determine whether the user holds the given application permission.
     * Fails closed by default for standard users without explicit grants.
     */
    public static function menuPermissionFromModuleLink(?string $linkModul): ?string
    {
        if ($linkModul === null) {
            return null;
        }

        $trimmed = strtolower(trim($linkModul));
        if ($trimmed === '' || $trimmed === '#') {
            return null;
        }

        $path = preg_replace('#/+#', '/', str_replace('\\', '/', $trimmed)) ?? '';
        $path = ltrim($path, '/');

        if ($path === '') {
            return null;
        }

        if ($path === '*' || str_ends_with($path, '/*')) {
            return self::MENU_PREFIX.$path;
        }

        return self::MENU_PREFIX.rtrim($path, '/').'/';
    }

    public static function normalizeMenuPermission(?string $permission): ?string
    {
        if ($permission === null) {
            return null;
        }

        $trimmed = strtolower(trim($permission));
        if (! str_starts_with($trimmed, self::MENU_PREFIX)) {
            return null;
        }

        return self::menuPermissionFromModuleLink(substr($trimmed, strlen(self::MENU_PREFIX)));
    }

    public function hasPermission(string $permission): bool
    {
        if (str_starts_with($permission, self::MENU_PREFIX)) {
            return $this->hasMenuPermission($permission);
        }

        if (! $this->tokenAllowsPermission($permission) || ! $this->hasActivePermissionSource()) {
            return false;
        }

        $permissions = $this->permissions;
        if (is_array($permissions)) {
            return in_array('*', $permissions, true)
                || in_array('master-data.*', $permissions, true)
                || in_array($permission, $permissions, true);
        }

        $canonicalRole = self::normalizeRoleName($this->role);

        if ($canonicalRole === self::ROLE_ADMIN) {
            return true;
        }

        if (in_array($canonicalRole, self::CLINICAL_ROLES, true)) {
            return $permission === self::PERMISSION_MASTER_DATA_OPTIONS;
        }

        return false;
    }

    public function hasMenuPermission(string $menuPermission): bool
    {
        $normalizedMenu = self::normalizeMenuPermission($menuPermission);
        if ($normalizedMenu === null) {
            return false;
        }

        if (! $this->tokenAllowsPermission($normalizedMenu) || ! $this->hasActivePermissionSource()) {
            return false;
        }

        $permissions = $this->permissions;
        $canonicalRole = self::normalizeRoleName($this->role);

        if (is_array($permissions)) {
            $hasExplicitMenuEntry = false;

            foreach ($permissions as $grantedPermission) {
                $trimmed = strtolower(trim($grantedPermission));
                if ($trimmed === '*') {
                    return true;
                }

                $normalizedGranted = self::normalizeMenuPermission($trimmed);
                if ($normalizedGranted === null) {
                    continue;
                }

                $hasExplicitMenuEntry = true;

                if (self::grantedMenuMatches($normalizedGranted, $normalizedMenu)) {
                    return true;
                }
            }

            if (
                ! $hasExplicitMenuEntry
                && $canonicalRole === self::ROLE_ADMIN
                && $this->permission_source === LegacyUserPermissionMapper::SOURCE_SIMRS_USER_GROUP
                && ! app(LegacyUserPermissionMapper::class)->hasEvaluableSimrsMenuPrivileges()
            ) {
                return true;
            }

            return false;
        }

        return $canonicalRole === self::ROLE_ADMIN;
    }

    /**
     * @param  array<int, string>  $menuPermissions
     */
    public function hasAnyMenuPermission(array $menuPermissions): bool
    {
        foreach ($menuPermissions as $menuPermission) {
            if ($this->hasMenuPermission($menuPermission)) {
                return true;
            }
        }

        return false;
    }

    private static function grantedMenuMatches(string $normalizedGranted, string $normalizedTarget): bool
    {
        if ($normalizedGranted === self::MENU_WILDCARD || $normalizedGranted === $normalizedTarget) {
            return true;
        }

        if (str_ends_with($normalizedGranted, '/*')) {
            $prefix = substr($normalizedGranted, 0, -1);

            return str_starts_with($normalizedTarget, $prefix);
        }

        return false;
    }

    private function tokenAllowsPermission(string $permission): bool
    {
        $token = $this->currentAccessToken();
        if (! ($token instanceof PersonalAccessToken) || $token instanceof MockInterface) {
            return true;
        }

        $tokenAbilities = is_array($token->abilities) ? $token->abilities : [];
        if (in_array('*', $tokenAbilities, true) || $token->can($permission)) {
            return true;
        }

        $normalizedMenu = self::normalizeMenuPermission($permission);
        if ($normalizedMenu !== null) {
            foreach ($tokenAbilities as $ability) {
                if (! is_string($ability)) {
                    continue;
                }

                $normalizedAbility = self::normalizeMenuPermission($ability);
                if ($normalizedAbility !== null && self::grantedMenuMatches($normalizedAbility, $normalizedMenu)) {
                    return true;
                }
            }

            return false;
        }

        return str_starts_with($permission, 'master-data.')
            && in_array('master-data.*', $tokenAbilities, true);
    }

    private function hasActivePermissionSource(): bool
    {
        if ($this->permission_source === LegacyUserPermissionMapper::SOURCE_USER_ROLE) {
            return is_array($this->permissions);
        }

        if (in_array($this->permission_source, [
            LegacyUserPermissionMapper::SOURCE_SIMRS_REVOKED,
            LegacyUserPermissionMapper::SOURCE_NEEDS_REVIEW,
        ], true)) {
            return false;
        }

        if (
            $this->permission_source === LegacyUserPermissionMapper::SOURCE_SIMRS_USER_GROUP
            && ! app(LegacyUserPermissionMapper::class)->hasEvaluableSimrsPrivileges()
        ) {
            return false;
        }

        return true;
    }

    /**
     * Get corresponding user ID in legacy SIMRS database (tbl_user).
     */
    public function getLegacyUserId(): ?int
    {
        if (empty($this->username)) {
            return null;
        }

        try {
            if (LegacyAccess::isAvailable('tbl_user')) {
                $schema = Schema::connection('legacy');
                $query = DB::connection('legacy')
                    ->table('tbl_user')
                    ->where('username', $this->username);

                if ($schema->hasColumn('tbl_user', 'deleted_at')) {
                    $query->where(function ($q) {
                        $q->whereNull('deleted_at')
                            ->orWhere('deleted_at', '0000-00-00 00:00:00')
                            ->orWhere('deleted_at', '0000-00-00');
                    });
                }

                $id = $query->value('id');

                return $id ? (int) $id : null;
            }
        } catch (\Throwable) {
            return null;
        }

        return null;
    }

    public function createdMutations(): HasMany
    {
        return $this->hasMany(StockMutation::class, 'created_by');
    }

    public function validatedMutations(): HasMany
    {
        return $this->hasMany(StockMutation::class, 'validated_by');
    }

    public function createdStockOpnames(): HasMany
    {
        return $this->hasMany(StockOpname::class, 'created_by');
    }
}
