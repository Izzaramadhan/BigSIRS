<?php

namespace App\Models;

use App\Models\Concerns\HasDeletedMarker;
use App\Models\Concerns\InteractsWithSimrsReference;
use App\Models\Concerns\TracksEditor;
use App\Models\Concerns\UsesBasicDataConnection;
use Database\Factories\LetterTypeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $nama
 * @property string|null $deskripsi
 * @property string $status
 * @property string|null $created_at
 * @property string|null $updated_at
 * @property string|null $deleted_at
 * @property int $id_user
 * @property string|null $resource
 * @property-read int $legacy_id
 * @property-read string $name
 * @property-read string|null $description
 * @property-read string|null $legacy_resource
 * @property-read bool $is_active
 */
#[Table('ref_jenis_surat')]
#[Fillable([
    'nama',
    'deskripsi',
    'status',
    'created_at',
    'updated_at',
    'deleted_at',
    'id_user',
    'resource',
    'name',
    'description',
    'legacy_resource',
    'is_active',
])]
class LetterType extends Model
{
    /** @use HasFactory<LetterTypeFactory> */
    use HasDeletedMarker, HasFactory, InteractsWithSimrsReference, TracksEditor, UsesBasicDataConnection;

    protected $table = 'ref_jenis_surat';

    public $timestamps = false;

    protected $casts = [
        'id_user' => 'integer',
    ];

    protected static function newFactory(): LetterTypeFactory
    {
        return LetterTypeFactory::new();
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeSearch(Builder $query, string $search): Builder
    {
        return $this->scopeSearchColumns($query, $search, ['nama', 'deskripsi', 'resource']);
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
    protected function legacyResource(): Attribute
    {
        return Attribute::make(
            get: fn (): ?string => self::toNullableString($this->attributes['resource'] ?? null),
            set: fn (mixed $value): array => ['resource' => self::toNullableString($value)],
        );
    }
}
