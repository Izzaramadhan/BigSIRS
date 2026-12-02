<?php

namespace App\Models\MasterData;

use App\Enums\ActiveFlag;
use App\Models\Concerns\HasDeletedMarker;
use App\Models\Concerns\TracksEditor;
use App\Models\Concerns\UsesFacilityConnection;
use App\Support\SimrsSearch;
use Database\Factories\MasterData\RoomClassFactory;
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
 * @property float|int|null $harga
 * @property ActiveFlag $status
 * @property string|null $created_at
 * @property string|null $updated_at
 * @property string $deleted_at
 * @property int|null $id_user
 * @property string|null $kode_aplicares
 * @property string|null $kode
 * @property string|null $kode_sirs
 * @property-read int $legacy_id
 * @property-read string|null $code
 * @property-read string $name
 * @property-read float $price
 * @property-read string|null $description
 * @property-read string|null $aplicare_code
 * @property-read string|null $sirs_code
 * @property-read bool $is_active
 */
#[Table('ref_kelas')]
#[Fillable([
    'nama',
    'deskripsi',
    'harga',
    'status',
    'created_at',
    'updated_at',
    'deleted_at',
    'id_user',
    'kode_aplicares',
    'kode',
    'kode_sirs',
    'code',
    'name',
    'price',
    'description',
    'aplicare_code',
    'sirs_code',
])]
class RoomClass extends Model
{
    /** @use HasFactory<RoomClassFactory> */
    use HasDeletedMarker, HasFactory, TracksEditor, UsesFacilityConnection;

    protected $table = 'ref_kelas';

    public $timestamps = false;

    protected $casts = [
        'harga' => 'float',
        'id_user' => 'integer',
        'status' => ActiveFlag::class,
    ];

    protected static function newFactory(): RoomClassFactory
    {
        return RoomClassFactory::new();
    }

    /**
     * @return HasMany<Room, $this>
     */
    public function rooms(): HasMany
    {
        return $this->hasMany(Room::class, 'id_kelas');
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
                ->orWhereRaw("kode_aplicares LIKE ? ESCAPE '!'", [$like])
                ->orWhereRaw("kode_sirs LIKE ? ESCAPE '!'", [$like]);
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
     * @return Attribute<float, float|int|string|null>
     */
    protected function price(): Attribute
    {
        return Attribute::make(
            get: fn (): float => (float) ($this->attributes['harga'] ?? 0),
            set: fn (mixed $value): array => ['harga' => $value],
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
     * @return Attribute<string|null, string|null>
     */
    protected function aplicareCode(): Attribute
    {
        return Attribute::make(
            get: fn (): ?string => isset($this->attributes['kode_aplicares'])
                ? (string) $this->attributes['kode_aplicares']
                : null,
            set: fn (mixed $value): array => ['kode_aplicares' => $value],
        );
    }

    /**
     * @return Attribute<string|null, string|null>
     */
    protected function sirsCode(): Attribute
    {
        return Attribute::make(
            get: fn (): ?string => isset($this->attributes['kode_sirs'])
                ? (string) $this->attributes['kode_sirs']
                : null,
            set: fn (mixed $value): array => ['kode_sirs' => $value],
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
