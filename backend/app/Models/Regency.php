<?php

namespace App\Models;

use App\Models\Concerns\HasDeletedMarker;
use App\Models\Concerns\InteractsWithSimrsReference;
use App\Models\Concerns\TracksEditor;
use App\Models\Concerns\UsesRegionConnection;
use App\Models\MasterData\MasterPersonIndex;
use App\Support\SimrsRegionIdGenerator;
use Database\Factories\RegencyFactory;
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
 * @property string $id_provinsi
 * @property string $nama
 * @property string $kode_kabupaten
 * @property string|null $created_at
 * @property string|null $updated_at
 * @property string $deleted_at
 * @property int $id_user
 * @property int $status
 * @property-read string $legacy_id
 * @property-read int|string $province_id
 * @property-read string $name
 * @property-read string|null $code
 * @property-read bool $is_active
 */
#[Table('ref_kabupaten')]
#[Fillable([
    'id',
    'id_provinsi',
    'nama',
    'kode_kabupaten',
    'created_at',
    'updated_at',
    'deleted_at',
    'id_user',
    'status',
    'province_id',
    'name',
    'code',
    'is_active',
])]
class Regency extends Model
{
    /** @use HasFactory<RegencyFactory> */
    use HasDeletedMarker, HasFactory, InteractsWithSimrsReference, TracksEditor, UsesRegionConnection;

    protected $table = 'ref_kabupaten';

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
                $model->setAttribute('id', SimrsRegionIdGenerator::nextId('ref_kabupaten', $model->getConnectionName()));
            }
        });
    }

    protected function storesIntegerStatus(): bool
    {
        return true;
    }

    protected static function newFactory(): RegencyFactory
    {
        return RegencyFactory::new();
    }

    /**
     * @return BelongsTo<Province, $this>
     */
    public function province(): BelongsTo
    {
        return $this->belongsTo(Province::class, 'id_provinsi', 'id');
    }

    /**
     * @return HasMany<District, $this>
     */
    public function districts(): HasMany
    {
        return $this->hasMany(District::class, 'id_kabupaten', 'id');
    }

    /**
     * @return HasManyThrough<Employee, MasterPersonIndex, $this>
     */
    public function employees(): HasManyThrough
    {
        return $this->hasManyThrough(
            Employee::class,
            MasterPersonIndex::class,
            'id_kabupaten',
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
        return $this->scopeSearchColumns($query, $search, ['nama', 'kode_kabupaten']);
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
            get: fn (): ?string => self::toNullableString($this->attributes['kode_kabupaten'] ?? null),
            set: fn (mixed $value): array => ['kode_kabupaten' => (string) ($value ?? '')],
        );
    }

    /**
     * @return Attribute<int|string, int|string>
     */
    protected function provinceId(): Attribute
    {
        return Attribute::make(
            get: function (): int|string {
                $raw = (string) ($this->attributes['id_provinsi'] ?? '');

                return is_numeric($raw) ? (int) $raw : $raw;
            },
            set: fn (mixed $value): array => ['id_provinsi' => (string) $value],
        );
    }
}
