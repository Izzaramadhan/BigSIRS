<?php

namespace App\Models;

use App\Models\Concerns\HasDeletedMarker;
use App\Models\Concerns\InteractsWithSimrsReference;
use App\Models\Concerns\TracksEditor;
use App\Models\Concerns\UsesBasicDataConnection;
use App\Models\MasterData\MasterPersonIndex;
use Database\Factories\EducationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

/**
 * @property int $id
 * @property string $pendidikan
 * @property string $status
 * @property string|null $created_at
 * @property string|null $updated_at
 * @property string $deleted_at
 * @property int $id_user
 * @property-read int $legacy_id
 * @property-read string $name
 * @property-read bool $is_active
 */
#[Table('ref_pendidikan')]
#[Fillable([
    'pendidikan',
    'status',
    'created_at',
    'updated_at',
    'deleted_at',
    'id_user',
    'name',
    'is_active',
])]
class Education extends Model
{
    /** @use HasFactory<EducationFactory> */
    use HasDeletedMarker, HasFactory, InteractsWithSimrsReference, TracksEditor, UsesBasicDataConnection;

    protected $table = 'ref_pendidikan';

    public $timestamps = false;

    protected $casts = [
        'id_user' => 'integer',
    ];

    protected static function newFactory(): EducationFactory
    {
        return EducationFactory::new();
    }

    /**
     * @return HasManyThrough<Employee, MasterPersonIndex, $this>
     */
    public function employees(): HasManyThrough
    {
        return $this->hasManyThrough(
            Employee::class,
            MasterPersonIndex::class,
            'id_pendidikan',
            'id_mpi',
            'id',
            'id',
        );
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeSearch(Builder $query, string $search): Builder
    {
        return $this->scopeSearchColumns($query, $search, ['pendidikan']);
    }

    /**
     * @return Attribute<string, string>
     */
    protected function name(): Attribute
    {
        return Attribute::make(
            get: fn (): string => (string) ($this->attributes['pendidikan'] ?? ''),
            set: fn (mixed $value): array => ['pendidikan' => (string) $value],
        );
    }
}
