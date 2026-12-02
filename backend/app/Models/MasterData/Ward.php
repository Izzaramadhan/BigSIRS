<?php

namespace App\Models\MasterData;

use App\Enums\ActiveFlag;
use App\Models\Concerns\HasDeletedMarker;
use App\Models\Concerns\TracksEditor;
use App\Models\Concerns\UsesFacilityConnection;
use App\Support\SimrsSearch;
use Database\Factories\MasterData\WardFactory;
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
 * @property int|null $id_lantai
 * @property string|null $kode
 * @property string|null $nama
 * @property string|null $deskripsi
 * @property ActiveFlag $status
 * @property string|null $created_at
 * @property string|null $updated_at
 * @property string $deleted_at
 * @property int|null $id_user
 * @property-read int|null $floor_id
 * @property-read int $legacy_id
 * @property-read string|null $code
 * @property-read string $name
 * @property-read string|null $description
 * @property-read bool $is_active
 * @property-read Floor|null $floor
 */
#[Table('ref_bangsal')]
#[Fillable([
    'id_lantai',
    'kode',
    'nama',
    'deskripsi',
    'status',
    'created_at',
    'updated_at',
    'deleted_at',
    'id_user',
    'floor_id',
    'code',
    'name',
    'description',
])]
class Ward extends Model
{
    /** @use HasFactory<WardFactory> */
    use HasDeletedMarker, HasFactory, TracksEditor, UsesFacilityConnection;

    protected $table = 'ref_bangsal';

    public $timestamps = false;

    protected $casts = [
        'id_lantai' => 'integer',
        'id_user' => 'integer',
        'status' => ActiveFlag::class,
    ];

    protected static function newFactory(): WardFactory
    {
        return WardFactory::new();
    }

    /**
     * @return BelongsTo<Floor, $this>
     */
    public function floor(): BelongsTo
    {
        return $this->belongsTo(Floor::class, 'id_lantai');
    }

    /**
     * @return HasMany<Room, $this>
     */
    public function rooms(): HasMany
    {
        return $this->hasMany(Room::class, 'id_bangsal');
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
                ->orWhereRaw("kode LIKE ? ESCAPE '!'", [$like])
                ->orWhereRaw("deskripsi LIKE ? ESCAPE '!'", [$like])
                ->orWhereHas('floor', fn (Builder $fq) => $fq->whereRaw("nama LIKE ? ESCAPE '!'", [$like]))
                ->orWhereHas('floor.building', fn (Builder $bq) => $bq->whereRaw("nama LIKE ? ESCAPE '!'", [$like]));
        });
    }

    /**
     * @return Attribute<int|null, int|null>
     */
    protected function floorId(): Attribute
    {
        return Attribute::make(
            get: fn (): ?int => isset($this->attributes['id_lantai']) ? (int) $this->attributes['id_lantai'] : null,
            set: fn (mixed $value): array => ['id_lantai' => $value],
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
     * @return Attribute<string|null, string|null>
     */
    protected function code(): Attribute
    {
        return Attribute::make(
            get: fn (): ?string => isset($this->attributes['kode']) ? (string) $this->attributes['kode'] : null,
            set: fn (mixed $value): array => ['kode' => $value],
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
