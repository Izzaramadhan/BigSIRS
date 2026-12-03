<?php

namespace App\Models;

use App\Models\Concerns\HasDeletedMarker;
use App\Models\Concerns\InteractsWithSimrsReference;
use App\Models\Concerns\TracksEditor;
use App\Models\Concerns\UsesRegionConnection;
use App\Models\MasterData\MasterPersonIndex;
use Database\Factories\ProvinceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

/**
 * @property int $id
 * @property string $nama
 * @property string $kode_provinsi
 * @property string|null $created_at
 * @property string|null $updated_at
 * @property string $deleted_at
 * @property int $status
 * @property int $id_user
 * @property-read int $legacy_id
 * @property-read string $name
 * @property-read string|null $code
 * @property-read bool $is_active
 */
#[Table('ref_provinsi')]
#[Fillable([
    'nama',
    'kode_provinsi',
    'created_at',
    'updated_at',
    'deleted_at',
    'status',
    'id_user',
    'name',
    'code',
    'is_active',
])]
class Province extends Model
{
    /** @use HasFactory<ProvinceFactory> */
    use HasDeletedMarker, HasFactory, InteractsWithSimrsReference, TracksEditor, UsesRegionConnection;

    protected $table = 'ref_provinsi';

    public $timestamps = false;

    protected $casts = [
        'id_user' => 'integer',
    ];

    protected function storesIntegerStatus(): bool
    {
        return true;
    }

    protected static function newFactory(): ProvinceFactory
    {
        return ProvinceFactory::new();
    }

    /**
     * @return HasMany<Regency, $this>
     */
    public function regencies(): HasMany
    {
        return $this->hasMany(Regency::class, 'id_provinsi', 'id');
    }

    /**
     * @return HasManyThrough<Employee, MasterPersonIndex, $this>
     */
    public function employees(): HasManyThrough
    {
        return $this->hasManyThrough(
            Employee::class,
            MasterPersonIndex::class,
            'id_provinsi',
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
        return $this->scopeSearchColumns($query, $search, ['nama', 'kode_provinsi']);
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
            get: fn (): ?string => self::toNullableString($this->attributes['kode_provinsi'] ?? null),
            set: fn (mixed $value): array => ['kode_provinsi' => (string) ($value ?? '')],
        );
    }
}
