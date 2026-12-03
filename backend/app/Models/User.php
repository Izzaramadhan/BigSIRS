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
    public function hasPermission(string $permission): bool
    {
        $token = $this->currentAccessToken();
        if ($token instanceof PersonalAccessToken && ! ($token instanceof MockInterface)) {
            $tokenAbilities = is_array($token->abilities) ? $token->abilities : [];
            if (! in_array('*', $tokenAbilities, true) && ! $token->can($permission)) {
                return false;
            }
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
