<?php

namespace App\Models\MasterData;

use App\Models\Concerns\HasDeletedMarker;
use App\Models\Concerns\InteractsWithSimrsReference;
use App\Models\Concerns\TracksEditor;
use App\Models\Concerns\UsesBasicDataConnection;
use App\Models\Employee;
use Database\Factories\MasterData\PositionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $jabatan
 * @property string|null $deskripsi
 * @property string $status
 * @property string|null $created_at
 * @property string|null $updated_at
 * @property string|null $deleted_at
 * @property int $id_user
 * @property string|null $kode
 * @property-read int $legacy_id
 * @property-read string $name
 * @property-read string|null $description
 * @property-read string|null $code
 * @property-read bool $is_active
 */
#[Table('ref_jabatan')]
#[Fillable([
    'jabatan',
    'deskripsi',
    'status',
    'created_at',
    'updated_at',
    'deleted_at',
    'id_user',
    'kode',
    'name',
    'description',
    'code',
    'is_active',
])]
class Position extends Model
{
    /** @use HasFactory<PositionFactory> */
    use HasDeletedMarker, HasFactory, InteractsWithSimrsReference, TracksEditor, UsesBasicDataConnection;

    protected $table = 'ref_jabatan';

    public $timestamps = false;

    protected $casts = [
        'id_user' => 'integer',
    ];

    protected static function newFactory(): PositionFactory
    {
        return PositionFactory::new();
    }

    /**
     * @return HasMany<Employee, $this>
     */
    public function employees(): HasMany
    {
        return $this->hasMany(Employee::class, 'position_id');
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeSearch(Builder $query, string $search): Builder
    {
        return $this->scopeSearchColumns($query, $search, ['jabatan', 'deskripsi', 'kode']);
    }

    /**
     * @return Attribute<string, string>
     */
    protected function name(): Attribute
    {
        return Attribute::make(
            get: fn (): string => (string) ($this->attributes['jabatan'] ?? ''),
            set: fn (mixed $value): array => ['jabatan' => (string) $value],
        );
    }

    /**
     * @return Attribute<string|null, string|null>
     */
    protected function description(): Attribute
    {
        return Attribute::make(
            get: fn (): ?string => self::toNullableString($this->attributes['deskripsi'] ?? null),
            set: fn (mixed $value): array => ['deskripsi' => $value !== null ? (string) $value : null],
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
}
