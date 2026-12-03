<?php

namespace App\Models\MasterData;

use App\Enums\ActiveFlag;
use App\Models\Concerns\HasDeletedMarker;
use App\Models\Concerns\TracksEditor;
use App\Models\Concerns\UsesSdmConnection;
use App\Support\SimrsSearch;
use Database\Factories\MasterData\SpecializationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string|null $kode
 * @property string|null $parent_id
 * @property string $nama_spesialisasi
 * @property string|null $title
 * @property ActiveFlag $status
 * @property string|null $created_at
 * @property string|null $updated_at
 * @property string|null $deleted_at
 * @property int|null $id_user
 * @property string|null $kode_bpjs
 * @property string|null $kode_poli_bpjs
 * @property-read string|null $code
 * @property-read string $name
 * @property-read bool $is_active
 */
#[Table('ref_spesialisasi')]
#[Fillable([
    'kode',
    'parent_id',
    'nama_spesialisasi',
    'title',
    'status',
    'created_at',
    'updated_at',
    'deleted_at',
    'id_user',
    'kode_bpjs',
    'kode_poli_bpjs',
    'code',
    'name',
    'is_active',
    'legacy_id',
])]
class Specialization extends Model
{
    /** @use HasFactory<SpecializationFactory> */
    use HasDeletedMarker, HasFactory, TracksEditor, UsesSdmConnection;

    protected $table = 'ref_spesialisasi';

    public $timestamps = false;

    protected $casts = [
        'id_user' => 'integer',
        'status' => ActiveFlag::class,
    ];

    protected static function newFactory(): SpecializationFactory
    {
        return SpecializationFactory::new();
    }

    /**
     * @return HasMany<Doctor, $this>
     */
    public function doctors(): HasMany
    {
        return $this->hasMany(Doctor::class, 'id_spesialisasi');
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
            $q->whereRaw("nama_spesialisasi LIKE ? ESCAPE '!'", [$like])
                ->orWhereRaw("kode LIKE ? ESCAPE '!'", [$like]);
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
     * @return Attribute<string|null, mixed>
     */
    protected function code(): Attribute
    {
        return Attribute::make(
            get: fn (): ?string => $this->attributes['kode'] ?? null,
            set: fn (mixed $value): array => ['kode' => $value],
        );
    }

    /**
     * @return Attribute<string, mixed>
     */
    protected function name(): Attribute
    {
        return Attribute::make(
            get: fn (): string => (string) ($this->attributes['nama_spesialisasi'] ?? $this->attributes['nama'] ?? ''),
            set: fn (mixed $value): array => ['nama_spesialisasi' => (string) $value],
        );
    }

    /**
     * @return Attribute<bool, mixed>
     */
    protected function isActive(): Attribute
    {
        return Attribute::make(
            get: fn (): bool => ($this->attributes['status'] ?? ActiveFlag::Active->value) === ActiveFlag::Active->value,
            set: fn (mixed $value): array => [
                'status' => filter_var($value, FILTER_VALIDATE_BOOLEAN) ? ActiveFlag::Active->value : ActiveFlag::Inactive->value,
            ],
        );
    }
}
