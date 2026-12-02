<?php

namespace App\Models\MasterData;

use App\Enums\ActiveFlag;
use App\Models\Concerns\HasDeletedMarker;
use App\Models\Concerns\TracksEditor;
use App\Models\Concerns\UsesFacilityConnection;
use App\Support\SimrsSearch;
use Database\Factories\MasterData\FloorFactory;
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
 * @property int|null $id_gedung
 * @property string|null $nama
 * @property string|null $deskripsi
 * @property ActiveFlag $status
 * @property string|null $created_at
 * @property string|null $updated_at
 * @property string $deleted_at
 * @property int|null $id_user
 * @property-read int|null $building_id
 * @property-read int $legacy_id
 * @property-read string $name
 * @property-read string|null $description
 * @property-read bool $is_active
 * @property-read Building|null $building
 */
#[Table('ref_lantai')]
#[Fillable([
    'id_gedung',
    'nama',
    'deskripsi',
    'status',
    'created_at',
    'updated_at',
    'deleted_at',
    'id_user',
    'building_id',
    'name',
    'description',
])]
class Floor extends Model
{
    /** @use HasFactory<FloorFactory> */
    use HasDeletedMarker, HasFactory, TracksEditor, UsesFacilityConnection;

    protected $table = 'ref_lantai';

    public $timestamps = false;

    protected $casts = [
        'id_gedung' => 'integer',
        'id_user' => 'integer',
        'status' => ActiveFlag::class,
    ];

    protected static function newFactory(): FloorFactory
    {
        return FloorFactory::new();
    }

    /**
     * @return BelongsTo<Building, $this>
     */
    public function building(): BelongsTo
    {
        return $this->belongsTo(Building::class, 'id_gedung');
    }

    /**
     * @return HasMany<Ward, $this>
     */
    public function wards(): HasMany
    {
        return $this->hasMany(Ward::class, 'id_lantai');
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeSearch(Builder $query, string $search): Builder
    {
        $like = SimrsSearch::pattern($search);
        if ($like === null) {
            return $query;
        }

        return $query->where(function (Builder $q) use ($like): void {
            $q->whereRaw("nama LIKE ? ESCAPE '!'", [$like])
                ->orWhereRaw("deskripsi LIKE ? ESCAPE '!'", [$like])
                ->orWhereHas('building', fn (Builder $bq) => $bq->whereRaw("nama LIKE ? ESCAPE '!'", [$like]));
        });
    }

    /**
     * @return Attribute<int|null, int|null>
     */
    protected function buildingId(): Attribute
    {
        return Attribute::make(
            get: fn (): ?int => isset($this->attributes['id_gedung']) ? (int) $this->attributes['id_gedung'] : null,
            set: fn (mixed $value): array => ['id_gedung' => $value],
        );
    }

    /**
     * @return Attribute<int, mixed>
     */
    protected function legacyId(): Attribute
    {
        return Attribute::make(
            get: fn (): int => (int) ($this->attributes['id'] ?? 0),
            set: fn (mixed $value): array => [],
        );
    }

    /**
     * @return Attribute<string, string>
     */
    protected function name(): Attribute
    {
        return Attribute::make(
            get: fn (): string => (string) ($this->attributes['nama'] ?? ''),
            set: fn (mixed $value): array => ['nama' => $value],
        );
    }

    /**
     * @return Attribute<string|null, string|null>
     */
    protected function description(): Attribute
    {
        return Attribute::make(
            get: fn (): ?string => isset($this->attributes['deskripsi']) ? (string) $this->attributes['deskripsi'] : null,
            set: fn (mixed $value): array => ['deskripsi' => $value],
        );
    }

    /**
     * @return Attribute<bool, bool|int|string>
     */
    protected function isActive(): Attribute
    {
        return Attribute::make(
            get: fn (): bool => ($this->attributes['status'] ?? ActiveFlag::Active->value) === ActiveFlag::Active->value,
            set: fn (mixed $value): array => ['status' => ActiveFlag::fromBool((bool) $value)->value],
        );
    }
}
