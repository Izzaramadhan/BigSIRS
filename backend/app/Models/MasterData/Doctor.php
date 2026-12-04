<?php

namespace App\Models\MasterData;

use App\Enums\ActiveFlag;
use App\Models\Concerns\HasDeletedMarker;
use App\Models\Concerns\TracksEditor;
use App\Models\Concerns\UsesSdmConnection;
use App\Models\Employee;
use App\Support\SimrsSearch;
use Database\Factories\MasterData\DoctorFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\Storage;

/**
 * Model kanonik Dokter SIMRS (`ref_dokter`).
 *
 * @property int $id
 * @property int|null $id_mpi
 * @property int|null $id_spesialisasi
 * @property string|null $no_str
 * @property string|null $sip
 * @property string|null $masa_berlaku
 * @property ActiveFlag $status
 * @property string|null $created_at
 * @property string|null $updated_at
 * @property string|null $deleted_at
 * @property int|null $id_user
 * @property string|null $kode_dpjp
 * @property string|null $ttd
 * @property string|null $ihs_id
 * @property string|null $fhir_id
 * @property string|null $kode_antrian
 * @property-read MasterPersonIndex|null $person
 * @property-read Employee|null $employee
 * @property-read Specialization|null $specialization
 */
#[Table('ref_dokter')]
#[Fillable([
    'id_mpi',
    'id_spesialisasi',
    'no_str',
    'sip',
    'masa_berlaku',
    'status',
    'created_at',
    'updated_at',
    'deleted_at',
    'id_user',
    'kode_dpjp',
    'ttd',
    'ihs_id',
    'fhir_id',
    'kode_antrian',
    'legacy_id',
    'employee_id',
    'specialization_id',
    'str_number',
    'sip_number',
    'sip_valid_until',
    'bpjs_dpjp_code',
    'signature',
    'signature_path',
    'ihs_number',
    'is_active',
])]
class Doctor extends Model
{
    /** @use HasFactory<DoctorFactory> */
    use HasDeletedMarker, HasFactory, TracksEditor, UsesSdmConnection;

    protected $table = 'ref_dokter';

    public $timestamps = false;

    protected $casts = [
        'id_mpi' => 'integer',
        'id_spesialisasi' => 'integer',
        'id_user' => 'integer',
        'status' => ActiveFlag::class,
    ];

    private ?int $pendingEmployeeId = null;

    protected static function newFactory(): DoctorFactory
    {
        return DoctorFactory::new();
    }

    protected static function booted(): void
    {
        static::creating(function (self $doctor): void {
            if ($doctor->getAttribute('id_mpi') === null) {
                $empId = $doctor->pendingEmployeeId;
                if ($empId !== null) {
                    $emp = Employee::withoutGlobalScopes()->find($empId);
                    if ($emp !== null && $emp->id_mpi !== null) {
                        $doctor->setAttribute('id_mpi', (int) $emp->id_mpi);
                        $doctor->setRelation('employee', $emp);
                    }
                }
            }
            $doctor->pendingEmployeeId = null;
        });
    }

    /**
     * @return BelongsTo<MasterPersonIndex, $this>
     */
    public function person(): BelongsTo
    {
        return $this->belongsTo(MasterPersonIndex::class, 'id_mpi');
    }

    /**
     * @return HasOne<Employee, $this>
     */
    public function employee(): HasOne
    {
        return $this->hasOne(Employee::class, 'id_mpi', 'id_mpi');
    }

    /**
     * @return BelongsTo<Specialization, $this>
     */
    public function specialization(): BelongsTo
    {
        return $this->belongsTo(Specialization::class, 'id_spesialisasi');
    }

    /**
     * @return HasMany<DoctorSchedule, $this>
     */
    public function schedules(): HasMany
    {
        return $this->hasMany(DoctorSchedule::class, 'id_dokter');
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
            $q->whereRaw("no_str LIKE ? ESCAPE '!'", [$like])
                ->orWhereRaw("sip LIKE ? ESCAPE '!'", [$like])
                ->orWhereRaw("kode_dpjp LIKE ? ESCAPE '!'", [$like])
                ->orWhereHas('person', function (Builder $p) use ($like): void {
                    $p->whereRaw("nama LIKE ? ESCAPE '!'", [$like])
                        ->orWhereRaw("no_ktp LIKE ? ESCAPE '!'", [$like]);
                })
                ->orWhereHas('employee', function (Builder $e) use ($like): void {
                    $e->whereRaw("nip LIKE ? ESCAPE '!'", [$like]);
                });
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
     * @return Attribute<int|null, mixed>
     */
    protected function employeeId(): Attribute
    {
        return Attribute::make(
            get: fn (): ?int => $this->pendingEmployeeId ?? ($this->employee !== null ? (int) $this->employee->id : null),
            set: function (mixed $value): array {
                $this->pendingEmployeeId = $value !== null && $value !== '' ? (int) $value : null;

                return [];
            },
        );
    }

    /**
     * @return Attribute<int|null, mixed>
     */
    protected function specializationId(): Attribute
    {
        return Attribute::make(
            get: fn (): ?int => isset($this->attributes['id_spesialisasi']) ? (int) $this->attributes['id_spesialisasi'] : null,
            set: fn (mixed $value): array => ['id_spesialisasi' => $value !== null && $value !== '' ? (int) $value : null],
        );
    }

    /**
     * @return Attribute<string|null, mixed>
     */
    protected function strNumber(): Attribute
    {
        return Attribute::make(
            get: fn (): ?string => $this->attributes['no_str'] ?? null,
            set: fn (mixed $value): array => ['no_str' => $value],
        );
    }

    /**
     * @return Attribute<string|null, mixed>
     */
    protected function sipNumber(): Attribute
    {
        return Attribute::make(
            get: fn (): ?string => $this->attributes['sip'] ?? null,
            set: fn (mixed $value): array => ['sip' => $value],
        );
    }

    /**
     * @return Attribute<string|null, mixed>
     */
    protected function sipValidUntil(): Attribute
    {
        return Attribute::make(
            get: fn (): ?string => $this->attributes['masa_berlaku'] ?? null,
            set: fn (mixed $value): array => ['masa_berlaku' => $value],
        );
    }

    /**
     * @return Attribute<string|null, mixed>
     */
    protected function bpjsDpjpCode(): Attribute
    {
        return Attribute::make(
            get: fn (): ?string => $this->attributes['kode_dpjp'] ?? null,
            set: fn (mixed $value): array => ['kode_dpjp' => $value],
        );
    }

    /**
     * @return Attribute<string|null, mixed>
     */
    protected function signature(): Attribute
    {
        return Attribute::make(
            get: fn (): ?string => $this->attributes['ttd'] ?? null,
            set: fn (mixed $value): array => ['ttd' => $value],
        );
    }

    /**
     * @return Attribute<string|null, mixed>
     */
    protected function signaturePath(): Attribute
    {
        return Attribute::make(
            get: fn (): ?string => $this->attributes['ttd'] ?? null,
            set: fn (mixed $value): array => ['ttd' => $value],
        );
    }

    /**
     * @return Attribute<string|null, mixed>
     */
    protected function ihsNumber(): Attribute
    {
        return Attribute::make(
            get: fn (): ?string => $this->attributes['ihs_id'] ?? $this->person?->ihs_id,
            set: fn (mixed $value): array => ['ihs_id' => $value],
        );
    }

    /**
     * @return Attribute<string, mixed>
     */
    protected function name(): Attribute
    {
        return Attribute::make(
            get: fn (): string => (string) ($this->person->nama ?? ''),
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

    public function resolvedSignatureUrl(): ?string
    {
        $path = $this->attributes['ttd'] ?? null;
        if (! is_string($path) || $path === '') {
            return null;
        }

        if (str_starts_with($path, 'data:') || str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
            return $path;
        }

        return Storage::disk('public')->url($path);
    }
}
