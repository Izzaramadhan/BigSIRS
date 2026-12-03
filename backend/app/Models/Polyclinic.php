<?php

namespace App\Models;

use App\Enums\ActiveFlag;
use App\Enums\ServiceType;
use App\Models\Concerns\HasDeletedMarker;
use App\Models\Concerns\TracksEditor;
use App\Models\Concerns\UsesSdmConnection;
use App\Models\Legacy\LegacyWarehouse;
use App\Models\MasterData\DoctorSchedule;
use App\Models\MasterData\MedicalProcedure;
use App\Models\MasterData\Warehouse;
use App\Support\LegacyAccess;
use App\Support\SimrsSdmConnection;
use App\Support\SimrsSearch;
use Database\Factories\PolyclinicFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string|null $kode
 * @property string|null $parent_id
 * @property int|null $id_gudang
 * @property string $nama
 * @property string $jenis
 * @property string|null $deskripsi
 * @property ActiveFlag $tampil
 * @property ActiveFlag $status_gudang
 * @property ActiveFlag $status
 * @property string|null $created_at
 * @property string|null $updated_at
 * @property string|null $deleted_at
 * @property int|null $id_user
 * @property string|null $kode_bpjs
 * @property string|null $fhir_resource_id
 * @property int|null $kuota
 * @property int|null $kuota_jkn
 * @property string|null $ihs_id_location
 * @property string|null $ihs_id_organization
 * @property ActiveFlag|null $tampil_online
 * @property int|null $tampil_antrian
 * @property string|null $kode_antrian
 * @property string|null $fhir_id_location
 * @property string|null $suara_antrian
 * @property-read string|null $code
 * @property-read int|null $warehouse_id
 * @property-read string $name
 * @property-read string $service_type
 * @property-read string|null $description
 * @property-read string|null $bpjs_code
 * @property-read string|null $satusehat_code
 * @property-read bool $is_visible
 * @property-read bool $is_online_visible
 * @property-read int $quota
 * @property-read int $jkn_quota
 * @property-read bool $is_active
 */
#[Table('ref_poliklinik')]
#[Fillable([
    'kode',
    'parent_id',
    'id_gudang',
    'nama',
    'jenis',
    'deskripsi',
    'tampil',
    'status_gudang',
    'status',
    'created_at',
    'updated_at',
    'deleted_at',
    'id_user',
    'kode_bpjs',
    'fhir_resource_id',
    'kuota',
    'kuota_jkn',
    'ihs_id_location',
    'ihs_id_organization',
    'tampil_online',
    'tampil_antrian',
    'kode_antrian',
    'fhir_id_location',
    'suara_antrian',
    'code',
    'warehouse_id',
    'name',
    'service_type',
    'description',
    'bpjs_code',
    'satusehat_code',
    'is_visible',
    'is_online_visible',
    'quota',
    'jkn_quota',
    'is_active',
    'legacy_id',
])]
class Polyclinic extends Model
{
    /** @use HasFactory<PolyclinicFactory> */
    use HasDeletedMarker, HasFactory, TracksEditor, UsesSdmConnection;

    protected $table = 'ref_poliklinik';

    public $timestamps = false;

    protected $casts = [
        'id_gudang' => 'integer',
        'kuota' => 'integer',
        'kuota_jkn' => 'integer',
        'tampil_antrian' => 'integer',
        'id_user' => 'integer',
        'status' => ActiveFlag::class,
        'tampil' => ActiveFlag::class,
        'tampil_online' => ActiveFlag::class,
        'status_gudang' => ActiveFlag::class,
    ];

    protected static function newFactory(): PolyclinicFactory
    {
        return PolyclinicFactory::new();
    }

    /**
     * @return BelongsTo<self, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id', 'id');
    }

    /**
     * @return HasMany<self, $this>
     */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id', 'id');
    }

    /**
     * @return BelongsTo<Warehouse, $this>
     */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'id_gudang');
    }

    /**
     * @return BelongsTo<LegacyWarehouse, $this>
     */
    public function legacyWarehouse(): BelongsTo
    {
        return $this->belongsTo(LegacyWarehouse::class, 'id_gudang');
    }

    /**
     * @return list<string>
     */
    public static function defaultEagerLoads(): array
    {
        $warehouseRelation = SimrsSdmConnection::isUsingLegacyFor('ref_poliklinik')
            && LegacyAccess::isAvailable('ref_gudang')
            ? 'legacyWarehouse'
            : 'warehouse';

        return ['parent', $warehouseRelation];
    }

    /**
     * @return HasMany<DoctorSchedule, $this>
     */
    public function doctorSchedules(): HasMany
    {
        return $this->hasMany(DoctorSchedule::class, 'id_poliklinik');
    }

    /**
     * @return BelongsToMany<MedicalProcedure, $this>
     */
    public function medicalProcedures(): BelongsToMany
    {
        return $this->belongsToMany(MedicalProcedure::class, 'medical_procedure_polyclinic', 'polyclinic_id', 'medical_procedure_id');
    }

    public function resolvedParentId(): ?int
    {
        $raw = $this->attributes['parent_id'] ?? null;
        if ($raw === null || $raw === '' || $raw === '0') {
            return null;
        }

        if (is_numeric($raw) && (int) $raw > 0) {
            return (int) $raw;
        }

        if ($this->relationLoaded('parent') && $this->parent !== null) {
            return (int) $this->parent->getKey();
        }

        $matchedId = self::query()->where('kode', (string) $raw)->value('id');

        return $matchedId !== null ? (int) $matchedId : null;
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
                ->orWhereRaw("kode_bpjs LIKE ? ESCAPE '!'", [$like]);
        });
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where($this->getTable().'.status', ActiveFlag::Active->value);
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
            set: fn (mixed $value): array => ['kode' => $value !== null && trim((string) $value) !== '' ? strtoupper(trim((string) $value)) : null],
        );
    }

    /**
     * @return Attribute<string, mixed>
     */
    protected function name(): Attribute
    {
        return Attribute::make(
            get: fn (): string => (string) ($this->attributes['nama'] ?? ''),
            set: fn (mixed $value): array => ['nama' => (string) $value],
        );
    }

    /**
     * @return Attribute<int|null, mixed>
     */
    protected function warehouseId(): Attribute
    {
        return Attribute::make(
            get: fn (): ?int => isset($this->attributes['id_gudang']) ? (int) $this->attributes['id_gudang'] : null,
            set: fn (mixed $value): array => [
                'id_gudang' => $value !== null && $value !== '' ? (int) $value : null,
                'status_gudang' => ($value !== null && $value !== '') ? ActiveFlag::Active->value : ActiveFlag::Inactive->value,
            ],
        );
    }

    /**
     * @return Attribute<string, mixed>
     */
    protected function serviceType(): Attribute
    {
        return Attribute::make(
            get: fn (): string => (string) ($this->attributes['jenis'] ?? ServiceType::RawatJalan->value),
            set: fn (mixed $value): array => ['jenis' => (string) $value],
        );
    }

    /**
     * @return Attribute<string|null, mixed>
     */
    protected function description(): Attribute
    {
        return Attribute::make(
            get: fn (): ?string => $this->attributes['deskripsi'] ?? null,
            set: fn (mixed $value): array => ['deskripsi' => $value],
        );
    }

    /**
     * @return Attribute<string|null, mixed>
     */
    protected function bpjsCode(): Attribute
    {
        return Attribute::make(
            get: fn (): ?string => $this->attributes['kode_bpjs'] ?? null,
            set: fn (mixed $value): array => ['kode_bpjs' => $value],
        );
    }

    /**
     * @return Attribute<string|null, mixed>
     */
    protected function satusehatCode(): Attribute
    {
        return Attribute::make(
            get: fn (): ?string => $this->attributes['fhir_resource_id'] ?? null,
            set: fn (mixed $value): array => ['fhir_resource_id' => $value],
        );
    }

    /**
     * @return Attribute<bool, mixed>
     */
    protected function isVisible(): Attribute
    {
        return Attribute::make(
            get: fn (): bool => ($this->attributes['tampil'] ?? ActiveFlag::Active->value) === ActiveFlag::Active->value,
            set: fn (mixed $value): array => [
                'tampil' => filter_var($value, FILTER_VALIDATE_BOOLEAN) ? ActiveFlag::Active->value : ActiveFlag::Inactive->value,
            ],
        );
    }

    /**
     * @return Attribute<bool, mixed>
     */
    protected function isOnlineVisible(): Attribute
    {
        return Attribute::make(
            get: fn (): bool => ($this->attributes['tampil_online'] ?? ActiveFlag::Active->value) === ActiveFlag::Active->value,
            set: fn (mixed $value): array => [
                'tampil_online' => filter_var($value, FILTER_VALIDATE_BOOLEAN) ? ActiveFlag::Active->value : ActiveFlag::Inactive->value,
            ],
        );
    }

    /**
     * @return Attribute<int, mixed>
     */
    protected function quota(): Attribute
    {
        return Attribute::make(
            get: fn (): int => (int) ($this->attributes['kuota'] ?? 0),
            set: fn (mixed $value): array => ['kuota' => (int) ($value ?? 0)],
        );
    }

    /**
     * @return Attribute<int, mixed>
     */
    protected function jknQuota(): Attribute
    {
        return Attribute::make(
            get: fn (): int => (int) ($this->attributes['kuota_jkn'] ?? 0),
            set: fn (mixed $value): array => ['kuota_jkn' => (int) ($value ?? 0)],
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
