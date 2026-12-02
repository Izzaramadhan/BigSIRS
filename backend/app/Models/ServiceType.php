<?php

namespace App\Models;

use App\Models\Concerns\HasDeletedMarker;
use App\Models\Concerns\InteractsWithSimrsReference;
use App\Models\Concerns\TracksEditor;
use App\Models\Concerns\UsesBasicDataConnection;
use Database\Factories\ServiceTypeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string|null $nama
 * @property string|null $created_at
 * @property string|null $updated_at
 * @property string|null $deleted_at
 * @property int|null $id_user
 * @property string|null $status
 * @property string|null $tipe
 * @property-read int $legacy_id
 * @property-read string $name
 * @property-read string|null $type
 * @property-read bool $is_active
 */
#[Table('ref_jenis_layanan')]
#[Fillable([
    'nama',
    'created_at',
    'updated_at',
    'deleted_at',
    'id_user',
    'status',
    'tipe',
    'name',
    'type',
    'is_active',
])]
class ServiceType extends Model
{
    /** @use HasFactory<ServiceTypeFactory> */
    use HasDeletedMarker, HasFactory, InteractsWithSimrsReference, TracksEditor, UsesBasicDataConnection;

    protected $table = 'ref_jenis_layanan';

    public $timestamps = false;

    protected $casts = [
        'id_user' => 'integer',
    ];

    protected static function newFactory(): ServiceTypeFactory
    {
        return ServiceTypeFactory::new();
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeSearch(Builder $query, string $search): Builder
    {
        return $this->scopeSearchColumns($query, $search, ['nama', 'tipe']);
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
    protected function type(): Attribute
    {
        return Attribute::make(
            get: fn (): ?string => self::toNullableString($this->attributes['tipe'] ?? null),
            set: fn (mixed $value): array => ['tipe' => self::toNullableString($value)],
        );
    }
}
