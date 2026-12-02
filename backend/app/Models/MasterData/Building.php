<?php

namespace App\Models\MasterData;

use App\Enums\ActiveFlag;
use App\Models\Concerns\HasDeletedMarker;
use App\Models\Concerns\TracksEditor;
use App\Models\Concerns\UsesFacilityConnection;
use App\Support\SimrsSearch;
use Database\Factories\MasterData\BuildingFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string|null $nama
 * @property string|null $deskripsi
 * @property ActiveFlag $status
 * @property string|null $created_at
 * @property string|null $updated_at
 * @property string $deleted_at
 * @property int|null $id_user
 * @property-read int $legacy_id
 * @property-read string $name
 * @property-read string|null $description
 * @property-read bool $is_active
 */
#[Table('ref_gedung')]
#[Fillable([
    'nama',
    'deskripsi',
    'status',
    'created_at',
    'updated_at',
    'deleted_at',
    'id_user',
    'name',
    'description',
])]
class Building extends Model
{
    /** @use HasFactory<BuildingFactory> */
    use HasDeletedMarker, HasFactory, TracksEditor, UsesFacilityConnection;

    protected $table = 'ref_gedung';

    public $timestamps = false;

    protected $casts = [
        'status' => ActiveFlag::class,
        'id_user' => 'integer',
    ];

    protected static function newFactory(): BuildingFactory
    {
        return BuildingFactory::new();
    }

    /**
     * @return HasMany<Floor, $this>
     */
    public function floors(): HasMany
    {
        return $this->hasMany(Floor::class, 'id_gedung');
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
                ->orWhereRaw("deskripsi LIKE ? ESCAPE '!'", [$like]);
        });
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
