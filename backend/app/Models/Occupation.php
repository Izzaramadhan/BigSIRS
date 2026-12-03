<?php

namespace App\Models;

use App\Models\Concerns\HasDeletedMarker;
use App\Models\Concerns\InteractsWithSimrsReference;
use App\Models\Concerns\TracksEditor;
use App\Models\Concerns\UsesBasicDataConnection;
use App\Models\MasterData\MasterPersonIndex;
use Database\Factories\OccupationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

/**
 * @property int $id
 * @property string $pekerjaan
 * @property string $status
 * @property string|null $created_at
 * @property string|null $updated_at
 * @property string $deleted_at
 * @property int $id_user
 * @property-read int $legacy_id
 * @property-read string $name
 * @property-read bool $is_active
 */
#[Table('ref_pekerjaan')]
#[Fillable([
    'pekerjaan',
    'status',
    'created_at',
    'updated_at',
    'deleted_at',
    'id_user',
    'name',
    'is_active',
])]
class Occupation extends Model
{
    /** @use HasFactory<OccupationFactory> */
    use HasDeletedMarker, HasFactory, InteractsWithSimrsReference, TracksEditor, UsesBasicDataConnection;

    protected $table = 'ref_pekerjaan';

    public $timestamps = false;

    protected $casts = [
        'id_user' => 'integer',
    ];

    protected static function newFactory(): OccupationFactory
    {
        return OccupationFactory::new();
    }

    /**
     * @return HasManyThrough<Employee, MasterPersonIndex, $this>
     */
    public function employees(): HasManyThrough
    {
        return $this->hasManyThrough(
            Employee::class,
            MasterPersonIndex::class,
            'id_pekerjaan',
            'id_mpi',
            'id',
            'id',
        );
    }

    public function hasDependencies(): bool
    {
        return $this->employees()->exists();
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeSearch(Builder $query, string $search): Builder
    {
        return $this->scopeSearchColumns($query, $search, ['pekerjaan']);
    }

    /**
     * @return Attribute<string, string>
     */
    protected function name(): Attribute
    {
        return Attribute::make(
            get: fn (): string => (string) ($this->attributes['pekerjaan'] ?? ''),
            set: fn (mixed $value): array => ['pekerjaan' => (string) $value],
        );
    }
}
