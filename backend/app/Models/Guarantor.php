<?php

namespace App\Models;

use App\Enums\GuarantorType;
use App\Models\Concerns\HasDeletedMarker;
use App\Models\Concerns\InteractsWithSimrsReference;
use App\Models\Concerns\TracksEditor;
use App\Models\Concerns\UsesBasicDataConnection;
use Database\Factories\GuarantorFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $jenis_asuransi
 * @property bool $pemerintah
 * @property int $status
 * @property string|null $created_at
 * @property string|null $updated_at
 * @property string $deleted_at
 * @property int $id_user
 * @property GuarantorType $type
 * @property string $id_inacbg
 * @property string|null $kode
 * @property-read int $legacy_id
 * @property-read string $name
 * @property-read string|null $code
 * @property-read bool $is_government
 * @property-read string|null $inacbg_id
 * @property-read bool $is_active
 */
#[Table('ref_jenis_asuransi')]
#[Fillable([
    'jenis_asuransi',
    'pemerintah',
    'status',
    'created_at',
    'updated_at',
    'deleted_at',
    'id_user',
    'type',
    'id_inacbg',
    'kode',
    'name',
    'code',
    'is_government',
    'inacbg_id',
    'is_active',
])]
class Guarantor extends Model
{
    /** @use HasFactory<GuarantorFactory> */
    use HasDeletedMarker, HasFactory, InteractsWithSimrsReference, TracksEditor, UsesBasicDataConnection;

    protected $table = 'ref_jenis_asuransi';

    public $timestamps = false;

    protected $casts = [
        'pemerintah' => 'boolean',
        'id_user' => 'integer',
    ];

    protected function storesIntegerStatus(): bool
    {
        return true;
    }

    protected static function newFactory(): GuarantorFactory
    {
        return GuarantorFactory::new();
    }

    public static function resolveGuarantorType(mixed $value): GuarantorType
    {
        if ($value instanceof GuarantorType) {
            return $value;
        }

        $raw = trim((string) $value);
        if ($raw === '') {
            return GuarantorType::Other;
        }

        $matched = GuarantorType::tryFrom(strtolower($raw));
        if ($matched !== null) {
            return $matched;
        }

        return match (strtoupper($raw)) {
            'UMUM', 'SELF_PAY' => GuarantorType::SelfPay,
            'BPJS' => GuarantorType::Bpjs,
            'PRIVATE', 'PRIVATE_INSURANCE' => GuarantorType::PrivateInsurance,
            'GOVERNMENT' => GuarantorType::Government,
            default => GuarantorType::Other,
        };
    }

    /**
     * Daftar nilai kolom `type` yang setara antara nilai enum aplikasi dan nilai dump SIMRS.
     *
     * @return list<string>
     */
    public static function typeFilterValues(GuarantorType|string $type): array
    {
        $resolved = self::resolveGuarantorType($type);

        return match ($resolved) {
            GuarantorType::SelfPay => [GuarantorType::SelfPay->value, 'UMUM'],
            GuarantorType::Bpjs => [GuarantorType::Bpjs->value, 'BPJS'],
            GuarantorType::PrivateInsurance => [GuarantorType::PrivateInsurance->value, 'PRIVATE'],
            GuarantorType::Government => [GuarantorType::Government->value, 'GOVERNMENT'],
            GuarantorType::Other => [GuarantorType::Other->value, 'OTHER'],
        };
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeSearch(Builder $query, string $search): Builder
    {
        return $this->scopeSearchColumns($query, $search, ['jenis_asuransi', 'kode', 'id_inacbg']);
    }

    /**
     * @return Attribute<string, string>
     */
    protected function name(): Attribute
    {
        return Attribute::make(
            get: fn (): string => (string) ($this->attributes['jenis_asuransi'] ?? ''),
            set: fn (mixed $value): array => ['jenis_asuransi' => (string) $value],
        );
    }

    /**
     * @return Attribute<string|null, string|null>
     */
    protected function code(): Attribute
    {
        return Attribute::make(
            get: fn (): ?string => self::toNullableString($this->attributes['kode'] ?? null),
            set: fn (mixed $value): array => ['kode' => self::toNullableString($value)],
        );
    }

    /**
     * @return Attribute<bool, mixed>
     */
    protected function isGovernment(): Attribute
    {
        return Attribute::make(
            get: fn (): bool => (bool) ($this->attributes['pemerintah'] ?? false),
            set: fn (mixed $value): array => [
                'pemerintah' => filter_var($value, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) ?? (bool) $value,
            ],
        );
    }

    /**
     * @return Attribute<string|null, string|null>
     */
    protected function inacbgId(): Attribute
    {
        return Attribute::make(
            get: fn (): ?string => self::toNullableString($this->attributes['id_inacbg'] ?? null),
            set: fn (mixed $value): array => ['id_inacbg' => $value !== null ? (string) $value : ''],
        );
    }

    /**
     * @return Attribute<GuarantorType, GuarantorType|string>
     */
    protected function type(): Attribute
    {
        return Attribute::make(
            get: fn (): GuarantorType => self::resolveGuarantorType($this->attributes['type'] ?? null),
            set: function (mixed $value): array {
                $resolved = self::resolveGuarantorType($value);
                if ($this->getConnectionName() === 'legacy') {
                    return [
                        'type' => match ($resolved) {
                            GuarantorType::SelfPay => 'UMUM',
                            GuarantorType::Bpjs => 'BPJS',
                            GuarantorType::PrivateInsurance => 'PRIVATE',
                            default => $resolved->value,
                        },
                    ];
                }

                return ['type' => $resolved->value];
            },
        );
    }
}
