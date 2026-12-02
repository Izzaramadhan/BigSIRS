<?php

namespace App\Models\MasterData;

use App\Models\Concerns\HasDeletedMarker;
use App\Models\Concerns\InteractsWithSimrsReference;
use App\Models\Concerns\TracksEditor;
use App\Models\Concerns\UsesBasicDataConnection;
use Database\Factories\MasterData\FollowUpHandlingFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string|null $kode
 * @property string $nama
 * @property int $status
 * @property string|null $created_at
 * @property string|null $updated_at
 * @property string $deleted_at
 * @property int $id_user
 * @property int|null $kode_inacbg
 * @property-read int $legacy_id
 * @property-read string|null $code
 * @property-read string $name
 * @property-read int|null $inacbg_code
 * @property-read bool $is_active
 */
#[Table('ref_penanganan_lanjutan')]
#[Fillable([
    'kode',
    'nama',
    'status',
    'created_at',
    'updated_at',
    'deleted_at',
    'id_user',
    'kode_inacbg',
    'code',
    'name',
    'inacbg_code',
    'is_active',
])]
class FollowUpHandling extends Model
{
    /** @use HasFactory<FollowUpHandlingFactory> */
    use HasDeletedMarker, HasFactory, InteractsWithSimrsReference, TracksEditor, UsesBasicDataConnection;

    protected $table = 'ref_penanganan_lanjutan';

    public $timestamps = false;

    protected $casts = [
        'id_user' => 'integer',
        'kode_inacbg' => 'integer',
    ];

    protected function storesIntegerStatus(): bool
    {
        return true;
    }

    protected static function newFactory(): FollowUpHandlingFactory
    {
        return FollowUpHandlingFactory::new();
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeSearch(Builder $query, string $search): Builder
    {
        return $this->scopeSearchColumns($query, $search, ['kode', 'nama']);
    }

    /**
     * @return Attribute<string|null, string|null>
     */
    protected function code(): Attribute
    {
        return Attribute::make(
            get: fn (): ?string => self::toNullableString($this->attributes['kode'] ?? null),
            set: fn (mixed $value): array => ['kode' => self::toNullableString($value)],
        );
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
     * @return Attribute<int|null, int|string|null>
     */
    protected function inacbgCode(): Attribute
    {
        return Attribute::make(
            get: fn (): ?int => isset($this->attributes['kode_inacbg']) ? (int) $this->attributes['kode_inacbg'] : null,
            set: fn (mixed $value): array => ['kode_inacbg' => ($value === null || $value === '') ? null : (int) $value],
        );
    }
}
