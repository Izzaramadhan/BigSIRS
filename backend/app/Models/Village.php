<?php

namespace App\Models;

use App\Models\Concerns\HasDeletedMarker;
use App\Models\Concerns\InteractsWithSimrsReference;
use App\Models\Concerns\TracksEditor;
use App\Models\Concerns\UsesRegionConnection;
use App\Models\MasterData\MasterPersonIndex;
use Database\Factories\VillageFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

/**
 * @property int $id
 * @property string|null $kode_kelurahan
 * @property string|null $id_kecamatan
 * @property string|null $nama
 * @property int $status
 * @property string|null $created_at
 * @property string|null $updated_at
 * @property string $deleted_at
 * @property int|null $id_user
 * @property-read int $legacy_id
 * @property-read string|null $district_id
 * @property-read string $name
 * @property-read string|null $code
 * @property-read bool $is_active
 */
#[Table('ref_kelurahan')]
#[Fillable([
    'kode_kelurahan',
    'id_kecamatan',
    'nama',
    'status',
    'created_at',
    'updated_at',
    'deleted_at',
    'id_user',
    'district_id',
    'name',
    'code',
    'is_active',
])]
class Village extends Model
{
    /** @use HasFactory<VillageFactory> */
    use HasDeletedMarker, HasFactory, InteractsWithSimrsReference, TracksEditor, UsesRegionConnection;

    protected $table = 'ref_kelurahan';

    public $timestamps = false;

    protected $casts = [
        'id_user' => 'integer',
    ];

    protected function storesIntegerStatus(): bool
    {
        return true;
    }

    protected static function newFactory(): VillageFactory
    {
        return VillageFactory::new();
    }

    /**
     * @return BelongsTo<District, $this>
     */
    public function district(): BelongsTo
    {
        return $this->belongsTo(District::class, 'id_kecamatan', 'id');
    }

    /**
     * @return HasManyThrough<Employee, MasterPersonIndex, $this>
     */
    public function employees(): HasManyThrough
    {
        return $this->hasManyThrough(
            Employee::class,
            MasterPersonIndex::class,
            'id_kelurahan',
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
        return $this->scopeSearchColumns($query, $search, ['nama', 'kode_kelurahan']);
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
            get: fn (): ?string => self::toNullableString($this->attributes['kode_kelurahan'] ?? null),
            set: fn (mixed $value): array => ['kode_kelurahan' => self::toNullableString($value)],
        );
    }

    /**
     * @return Attribute<string|null, int|string|null>
     */
    protected function districtId(): Attribute
    {
        return Attribute::make(
            get: fn (): ?string => self::toNullableString($this->attributes['id_kecamatan'] ?? null),
            set: fn (mixed $value): array => ['id_kecamatan' => self::toNullableString($value)],
        );
    }
}
