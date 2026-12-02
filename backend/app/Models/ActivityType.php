<?php

namespace App\Models;

use App\Models\Concerns\HasDeletedMarker;
use App\Models\Concerns\InteractsWithSimrsReference;
use App\Models\Concerns\TracksEditor;
use App\Models\Concerns\UsesBasicDataConnection;
use App\Models\MasterData\RadiologyGroup;
use Database\Factories\ActivityTypeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int|null $id_user
 * @property int|null $parent_id
 * @property string $nama
 * @property int $status
 * @property string|null $created_at
 * @property string|null $updated_at
 * @property string|null $deleted_at
 * @property string|null $tipe
 * @property-read int $legacy_id
 * @property-read string $name
 * @property-read string|null $type
 * @property-read bool $is_active
 */
#[Table('ref_jenis_kegiatan')]
#[Fillable([
    'id_user',
    'parent_id',
    'nama',
    'status',
    'created_at',
    'updated_at',
    'deleted_at',
    'tipe',
    'name',
    'type',
    'is_active',
])]
class ActivityType extends Model
{
    /** @use HasFactory<ActivityTypeFactory> */
    use HasDeletedMarker, HasFactory, InteractsWithSimrsReference, TracksEditor, UsesBasicDataConnection;

    protected $table = 'ref_jenis_kegiatan';

    public $timestamps = false;

    protected $casts = [
        'parent_id' => 'integer',
        'id_user' => 'integer',
    ];

    protected function storesIntegerStatus(): bool
    {
        return true;
    }

    protected static function newFactory(): ActivityTypeFactory
    {
        return ActivityTypeFactory::new();
    }

    /**
     * @return BelongsTo<self, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /**
     * @return HasMany<self, $this>
     */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    /**
     * @return HasMany<RadiologyGroup, $this>
     */
    public function radiologyGroups(): HasMany
    {
        return $this->hasMany(RadiologyGroup::class, 'activity_type_id');
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeRoots(Builder $query): Builder
    {
        return $query->whereNull('parent_id');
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
