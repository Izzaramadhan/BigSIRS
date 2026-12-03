<?php

namespace App\Models;

use App\Models\Concerns\HasDeletedMarker;
use App\Models\Concerns\InteractsWithSimrsReference;
use App\Models\Concerns\TracksEditor;
use App\Models\Concerns\UsesRegionConnection;
use App\Models\MasterData\MasterPersonIndex;
use App\Support\SimrsRegionIdGenerator;
use Database\Factories\DistrictFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

/**
 * @property string $id
 * @property string $id_kabupaten
 * @property string $nama
 * @property string $kode_kecamatan
 * @property string|null $created_at
 * @property string|null $updated_at
 * @property string $deleted_at
 * @property int $id_user
 * @property int $status
 * @property-read string $legacy_id
 * @property-read string $regency_id
 * @property-read string $name
 * @property-read string|null $code
 * @property-read bool $is_active
 */
#[Table('ref_kecamatan')]
#[Fillable([
    'id',
    'id_kabupaten',
    'nama',
    'kode_kecamatan',
    'created_at',
    'updated_at',
    'deleted_at',
    'id_user',
    'status',
    'regency_id',
    'name',
    'code',
    'is_active',
])]
class District extends Model
{
    /** @use HasFactory<DistrictFactory> */
    use HasDeletedMarker, HasFactory, InteractsWithSimrsReference, TracksEditor, UsesRegionConnection;

    protected $table = 'ref_kecamatan';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected $casts = [
        'id_user' => 'integer',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $model): void {
            $id = (string) ($model->getAttribute('id') ?? '');
            if ($id === '') {
                $model->setAttribute('id', SimrsRegionIdGenerator::nextId('ref_kecamatan', $model->getConnectionName()));
            }
        });
    }

    protected function storesIntegerStatus(): bool
    {
        return true;
    }

    protected static function newFactory(): DistrictFactory
    {
        return DistrictFactory::new();
    }

    /**
     * @return BelongsTo<Regency, $this>
     */
    public function regency(): BelongsTo
    {
        return $this->belongsTo(Regency::class, 'id_kabupaten', 'id');
    }

    /**
     * @return HasMany<Village, $this>
     */
    public function villages(): HasMany
    {
        return $this->hasMany(Village::class, 'id_kecamatan', 'id');
    }

    /**
     * @return HasManyThrough<Employee, MasterPersonIndex, $this>
     */
    public function employees(): HasManyThrough
    {
        return $this->hasManyThrough(
            Employee::class,
            MasterPersonIndex::class,
            'id_kecamatan',
            'id_mpi',
            'id',
            'id',
        );
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeSearch(Builder $query, string $search): Builder
    {
        return $this->scopeSearchColumns($query, $search, ['nama', 'kode_kecamatan']);
    }

    /**
     * @return Attribute<string, string>
     */
    protected function name(): Attribute
    {
        return Attribute::make(
            get: fn (): string => (string) ($this->attributes['nama'] ?? ''),
            set: fn (mixed $value): array => ['nama' => (string) $value],
        );
    }

    /**
     * @return Attribute<string|null, string|null>
     */
    protected function code(): Attribute
    {
        return Attribute::make(
            get: fn (): ?string => self::toNullableString($this->attributes['kode_kecamatan'] ?? null),
            set: fn (mixed $value): array => ['kode_kecamatan' => (string) ($value ?? '')],
        );
    }

    /**
     * @return Attribute<string, int|string>
     */
    protected function regencyId(): Attribute
    {
        return Attribute::make(
            get: fn (): string => (string) ($this->attributes['id_kabupaten'] ?? ''),
            set: fn (mixed $value): array => ['id_kabupaten' => (string) $value],
        );
    }
}
