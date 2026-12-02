<?php

namespace App\Models\MasterData;

use App\Enums\ActiveFlag;
use App\Models\Concerns\HasDeletedMarker;
use App\Models\Concerns\TracksEditor;
use App\Models\Concerns\UsesFacilityConnection;
use App\Support\SimrsSearch;
use Database\Factories\MasterData\RoomFactory;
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
 * @property string|null $kode
 * @property int|null $id_bangsal
 * @property int|null $id_kelas
 * @property string|null $nama
 * @property string|null $deskripsi
 * @property ActiveFlag $status
 * @property string|null $created_at
 * @property string|null $updated_at
 * @property string $deleted_at
 * @property int|null $id_user
 * @property int|null $status_update_aplicares
 * @property int|null $total_bed
 * @property int|null $total_bed_terpakai
 * @property int|null $total_bed_kosong
 * @property int|null $status_update_sirs
 * @property-read int|null $ward_id
 * @property-read int|null $room_class_id
 * @property-read int|null $class_id
 * @property-read string|null $code
 * @property-read string $name
 * @property-read string|null $description
 * @property-read bool $is_active
 * @property-read Ward|null $ward
 * @property-read RoomClass|null $roomClass
 */
#[Table('ref_kamar')]
#[Fillable([
    'kode',
    'id_bangsal',
    'id_kelas',
    'nama',
    'deskripsi',
    'status',
    'deleted_at',
    'id_user',
    'status_update_aplicares',
    'total_bed',
    'total_bed_terpakai',
    'total_bed_kosong',
    'status_update_sirs',
    'ward_id',
    'room_class_id',
    'class_id',
    'code',
    'name',
    'description',
])]
class Room extends Model
{
    /** @use HasFactory<RoomFactory> */
    use HasDeletedMarker, HasFactory, TracksEditor, UsesFacilityConnection;

    protected $table = 'ref_kamar';

    public $timestamps = false;

    protected $casts = [
        'id_bangsal' => 'integer',
        'id_kelas' => 'integer',
        'id_user' => 'integer',
        'status' => ActiveFlag::class,
        'status_update_aplicares' => 'integer',
        'status_update_sirs' => 'integer',
        'total_bed' => 'integer',
        'total_bed_terpakai' => 'integer',
        'total_bed_kosong' => 'integer',
    ];

    /**
     * @return BelongsTo<Ward, $this>
     */
    public function ward(): BelongsTo
    {
        return $this->belongsTo(Ward::class, 'id_bangsal');
    }

    /**
     * @return BelongsTo<RoomClass, $this>
     */
    public function roomClass(): BelongsTo
    {
        return $this->belongsTo(RoomClass::class, 'id_kelas');
    }

    /**
     * @return BelongsTo<RoomClass, $this>
     */
    public function class(): BelongsTo
    {
        return $this->belongsTo(RoomClass::class, 'id_kelas');
    }

    /**
     * @return HasMany<Bed, $this>
     */
    public function beds(): HasMany
    {
        return $this->hasMany(Bed::class, 'id_kamar');
    }

    /**
     * @return Attribute<int|null, mixed>
     */
    protected function wardId(): Attribute
    {
        return Attribute::make(
            get: fn (): ?int => isset($this->attributes['id_bangsal']) ? (int) $this->attributes['id_bangsal'] : null,
            set: fn (mixed $value): array => ['id_bangsal' => ($value !== null && $value !== '') ? (int) $value : null],
        );
    }

    /**
     * @return Attribute<int|null, mixed>
     */
    protected function roomClassId(): Attribute
    {
        return Attribute::make(
            get: fn (): ?int => isset($this->attributes['id_kelas']) ? (int) $this->attributes['id_kelas'] : null,
            set: fn (mixed $value): array => ['id_kelas' => ($value !== null && $value !== '') ? (int) $value : null],
        );
    }

    /**
     * @return Attribute<int|null, mixed>
     */
    protected function classId(): Attribute
    {
        return Attribute::make(
            get: fn (): ?int => isset($this->attributes['id_kelas']) ? (int) $this->attributes['id_kelas'] : null,
            set: fn (mixed $value): array => ['id_kelas' => ($value !== null && $value !== '') ? (int) $value : null],
        );
    }

    /**
     * @return Attribute<string|null, mixed>
     */
    protected function code(): Attribute
    {
        return Attribute::make(
            get: fn (): ?string => isset($this->attributes['kode']) ? (string) $this->attributes['kode'] : null,
            set: fn (mixed $value): array => ['kode' => $value !== null ? (string) $value : null],
        );
    }

    /**
     * @return Attribute<string, mixed>
     */
    protected function name(): Attribute
    {
        return Attribute::make(
            get: fn (): string => (string) ($this->attributes['nama'] ?? ''),
            set: fn (mixed $value): array => ['nama' => $value !== null ? (string) $value : null],
        );
    }

    /**
     * @return Attribute<string|null, mixed>
     */
    protected function description(): Attribute
    {
        return Attribute::make(
            get: fn (): ?string => isset($this->attributes['deskripsi']) ? (string) $this->attributes['deskripsi'] : null,
            set: fn (mixed $value): array => ['deskripsi' => $value !== null ? (string) $value : null],
        );
    }

    /**
     * @return Attribute<bool, never>
     */
    protected function isActive(): Attribute
    {
        return Attribute::make(
            get: fn (): bool => $this->status === ActiveFlag::Active,
        );
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $pattern = SimrsSearch::pattern($term);
        if ($pattern === null) {
            return $query;
        }

        return $query->where(function (Builder $q) use ($pattern): void {
            $q->whereRaw("nama LIKE ? ESCAPE '!'", [$pattern])
                ->orWhereRaw("kode LIKE ? ESCAPE '!'", [$pattern])
                ->orWhereRaw("deskripsi LIKE ? ESCAPE '!'", [$pattern])
                ->orWhereHas('ward', function (Builder $wq) use ($pattern): void {
                    $wq->whereRaw("nama LIKE ? ESCAPE '!'", [$pattern])
                        ->orWhereHas('floor', function (Builder $fq) use ($pattern): void {
                            $fq->whereRaw("nama LIKE ? ESCAPE '!'", [$pattern])
                                ->orWhereHas('building', function (Builder $bq) use ($pattern): void {
                                    $bq->whereRaw("nama LIKE ? ESCAPE '!'", [$pattern]);
                                });
                        });
                })
                ->orWhereHas('roomClass', function (Builder $rcq) use ($pattern): void {
                    $rcq->whereRaw("nama LIKE ? ESCAPE '!'", [$pattern])
                        ->orWhereRaw("kode LIKE ? ESCAPE '!'", [$pattern]);
                });
        });
    }

    protected static function newFactory(): RoomFactory
    {
        return RoomFactory::new();
    }
}
