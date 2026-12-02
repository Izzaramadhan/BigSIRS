<?php

namespace App\Models\MasterData;

use App\Enums\ActiveFlag;
use App\Models\Concerns\HasDeletedMarker;
use App\Models\Concerns\TracksEditor;
use App\Models\Concerns\UsesFacilityConnection;
use App\Support\DeletedMarker;
use App\Support\LegacyAccess;
use App\Support\SimrsSearch;
use Database\Factories\MasterData\BedFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * @property int $id
 * @property int|null $id_kamar
 * @property string|null $nama
 * @property string|null $deskripsi
 * @property string|null $tersedia
 * @property ActiveFlag $status
 * @property string|null $created_at
 * @property string|null $updated_at
 * @property string $deleted_at
 * @property int|null $id_user
 * @property-read int|null $room_id
 * @property-read int $legacy_id
 * @property-read string $name
 * @property-read string|null $description
 * @property-read string $availability
 * @property-read bool $is_available
 * @property-read bool $is_active
 * @property-read Room|null $room
 */
#[Table('ref_bed')]
#[Fillable([
    'id_kamar',
    'nama',
    'deskripsi',
    'tersedia',
    'status',
    'created_at',
    'updated_at',
    'deleted_at',
    'id_user',
    'room_id',
    'name',
    'description',
    'availability',
])]
class Bed extends Model
{
    /** @use HasFactory<BedFactory> */
    use HasDeletedMarker, HasFactory, TracksEditor, UsesFacilityConnection;

    protected $table = 'ref_bed';

    public $timestamps = false;

    protected $casts = [
        'id_kamar' => 'integer',
        'id_user' => 'integer',
        'status' => ActiveFlag::class,
    ];

    protected static function newFactory(): BedFactory
    {
        return BedFactory::new();
    }

    /**
     * @return BelongsTo<Room, $this>
     */
    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class, 'id_kamar');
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
                ->orWhereHas('room', function (Builder $rq) use ($like): void {
                    $rq->whereRaw("nama LIKE ? ESCAPE '!'", [$like])
                        ->orWhereRaw("kode LIKE ? ESCAPE '!'", [$like]);
                })
                ->orWhereHas('room.ward', fn (Builder $wq) => $wq->whereRaw("nama LIKE ? ESCAPE '!'", [$like]))
                ->orWhereHas('room.roomClass', fn (Builder $cq) => $cq->whereRaw("nama LIKE ? ESCAPE '!'", [$like]));
        });
    }

    /**
     * Periksa apakah bed tercatat dipakai pada transaksi rawat inap (`trx_bed`).
     */
    public function isUsedInTransactions(): bool
    {
        $connection = $this->getConnectionName();
        if (Schema::connection($connection)->hasTable('trx_bed')) {
            $query = DB::connection($connection)->table('trx_bed')->where('id_bed', $this->id);
            DeletedMarker::applyNotDeletedConstraint($query, 'deleted_at');

            if ($query->exists()) {
                return true;
            }
        }

        if ($connection !== 'legacy' && LegacyAccess::isAvailable('trx_bed')) {
            $query = DB::connection('legacy')->table('trx_bed')->where('id_bed', $this->id);
            DeletedMarker::applyNotDeletedConstraint($query, 'deleted_at');

            return $query->exists();
        }

        return false;
    }

    /**
     * @return Attribute<int|null, int|null>
     */
    protected function roomId(): Attribute
    {
        return Attribute::make(
            get: fn (): ?int => isset($this->attributes['id_kamar']) ? (int) $this->attributes['id_kamar'] : null,
            set: fn (mixed $value): array => ['id_kamar' => $value],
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
     * @return Attribute<string, string>
     */
    protected function availability(): Attribute
    {
        return Attribute::make(
            get: fn (): string => (string) ($this->attributes['tersedia'] ?? 'kosong'),
            set: fn (mixed $value): array => ['tersedia' => $value],
        );
    }

    /**
     * @return Attribute<bool, mixed>
     */
    protected function isAvailable(): Attribute
    {
        return Attribute::make(
            get: fn (): bool => ($this->attributes['tersedia'] ?? 'kosong') === 'kosong',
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
