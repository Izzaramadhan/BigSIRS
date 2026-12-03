<?php

namespace App\Models;

use App\Enums\ActiveFlag;
use App\Models\Concerns\TracksEditor;
use App\Models\Concerns\UsesSdmConnection;
use App\Models\MasterData\Doctor;
use App\Models\MasterData\MasterPersonIndex;
use App\Models\MasterData\MedicalProcedure;
use App\Models\MasterData\Position;
use App\Support\DeletedMarker;
use App\Support\SimrsSearch;
use Database\Factories\EmployeeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\HasOneThrough;
use Illuminate\Support\Facades\Storage;

/**
 * Model kanonik Pegawai SIMRS (`ref_pegawai`) yang menautkan identitas kependudukan
 * pada `master_person_index` via `id_mpi` dan jabatan pada `ref_jabatan` via `id_jabatan`.
 *
 * Catatan: Baris aktif SIMRS pada `ref_pegawai` umumnya memiliki `deleted_at` terisi
 * timestamp awal (bukan zero-date), sehingga visibilitas aktif mengikuti `status = '1'`
 * atau `deleted_at` kosong/zero-date agar baris aktif SIMRS maupun pegawai nonaktif
 * tetap terlihat sampai benar-benar dihapus (`status = '0'` dan `deleted_at` terisi).
 *
 * @property int $id
 * @property int|null $id_mpi
 * @property string|null $nip
 * @property int|null $id_jabatan
 * @property ActiveFlag $status
 * @property string|null $created_at
 * @property string|null $updated_at
 * @property string|null $deleted_at
 * @property int|null $id_user
 * @property string|null $ttd
 * @property string|null $id_bangsal
 * @property-read MasterPersonIndex|null $person
 * @property-read Position|null $position
 * @property-read Education|null $education
 * @property-read Occupation|null $occupation
 * @property-read Doctor|null $doctor
 */
#[Table('ref_pegawai')]
#[Fillable([
    'id_mpi',
    'nip',
    'id_jabatan',
    'status',
    'created_at',
    'updated_at',
    'deleted_at',
    'id_user',
    'ttd',
    'id_bangsal',
    'legacy_id',
    'code',
    'position_id',
    'signature_path',
    'is_active',
    'name',
    'national_id',
    'ihs_number',
    'birth_place',
    'birth_date',
    'gender',
    'nationality',
    'blood_type',
    'allergies',
    'religion',
    'marital_status',
    'address',
    'postal_code',
    'province_id',
    'regency_id',
    'city_id',
    'district_id',
    'village_id',
    'phone',
    'email',
    'education_id',
    'occupation_id',
    'profession',
    'position',
])]
class Employee extends Model
{
    /** @use HasFactory<EmployeeFactory> */
    use HasFactory, TracksEditor, UsesSdmConnection;

    protected $table = 'ref_pegawai';

    public $timestamps = false;

    protected $casts = [
        'id_mpi' => 'integer',
        'id_jabatan' => 'integer',
        'id_user' => 'integer',
        'status' => ActiveFlag::class,
    ];

    /**
     * Atribut identitas person sementara untuk fallback `Employee::create(...)` / factory.
     *
     * @var array<string, mixed>
     */
    private array $pendingPersonAttributes = [];

    /**
     * Nama profesi/jabatan sementara ketika caller mengisi `profession` atau `position` string.
     */
    private ?string $pendingPositionName = null;

    protected static function newFactory(): EmployeeFactory
    {
        return EmployeeFactory::new();
    }

    protected static function booted(): void
    {
        static::addGlobalScope('notDeleted', function (Builder $builder): void {
            $table = $builder->getModel()->getTable();

            $builder->where(function (Builder $q) use ($table): void {
                $q->where("{$table}.status", ActiveFlag::Active->value)
                    ->orWhere(function (Builder $inactive) use ($table): void {
                        $inactive->whereNull("{$table}.deleted_at")
                            ->orWhere("{$table}.deleted_at", DeletedMarker::ACTIVE_DATETIME)
                            ->orWhere("{$table}.deleted_at", DeletedMarker::ACTIVE_DATE);
                    });
            });
        });

        static::creating(function (self $employee): void {
            $now = now()->format('Y-m-d H:i:s');
            if ($employee->getAttribute('status') === null) {
                $employee->setAttribute('status', ActiveFlag::Active->value);
            }
            if ($employee->getAttribute('created_at') === null) {
                $employee->setAttribute('created_at', $now);
            }

            if ($employee->getAttribute('id_jabatan') === null && $employee->pendingPositionName !== null) {
                $position = Position::query()
                    ->whereRaw('LOWER(TRIM(jabatan)) = ?', [mb_strtolower(trim($employee->pendingPositionName))])
                    ->first()
                    ?? Position::create([
                        'jabatan' => mb_substr(trim($employee->pendingPositionName), 0, 50),
                        'status' => ActiveFlag::Active->value,
                        'created_at' => $now,
                        'updated_at' => $now,
                        'deleted_at' => DeletedMarker::ACTIVE_DATETIME,
                    ]);
                $employee->setAttribute('id_jabatan', $position->id);
            }

            if ($employee->getAttribute('id_mpi') === null) {
                $personData = array_merge([
                    'nama' => 'Pegawai',
                    'no_hp' => '',
                    'jenis_person' => 'karyawan',
                    'status' => ActiveFlag::Active->value,
                    'created_at' => $now,
                    'updated_at' => $now,
                    'deleted_at' => DeletedMarker::ACTIVE_DATETIME,
                ], $employee->pendingPersonAttributes);

                $person = MasterPersonIndex::create($personData);
                $employee->setAttribute('id_mpi', $person->id);
                $employee->setRelation('person', $person);
                $employee->pendingPersonAttributes = [];
            }
        });

        static::saved(function (self $employee): void {
            if ($employee->pendingPersonAttributes !== [] && $employee->id_mpi !== null) {
                $person = MasterPersonIndex::query()->find($employee->id_mpi);
                if ($person !== null) {
                    $person->fill($employee->pendingPersonAttributes);
                    $person->save();
                    $employee->setRelation('person', $person);
                }
                $employee->pendingPersonAttributes = [];
            }
        });
    }

    public function setAttribute($key, $value)
    {
        if ($key === 'position' && is_string($value)) {
            $this->pendingPositionName = trim($value) !== '' ? trim($value) : null;

            return $this;
        }

        return parent::setAttribute($key, $value);
    }

    /**
     * Soft-delete pada `ref_pegawai`: nonaktifkan `status` (`0`) dan isi `deleted_at`.
     */
    protected function performDeleteOnModel(): void
    {
        $now = now()->format('Y-m-d H:i:s');
        $updates = [
            'status' => ActiveFlag::Inactive->value,
            'deleted_at' => $now,
            'updated_at' => $now,
        ];

        $editorId = $this->resolveEditorId();
        if ($editorId !== null) {
            $updates['id_user'] = $editorId;
        }

        $this->newModelQuery()
            ->whereKey($this->getKey())
            ->update($updates);

        $this->forceFill($updates);
        $this->syncOriginal();
    }

    /**
     * @return BelongsTo<MasterPersonIndex, $this>
     */
    public function person(): BelongsTo
    {
        return $this->belongsTo(MasterPersonIndex::class, 'id_mpi');
    }

    /**
     * @return BelongsTo<Position, $this>
     */
    public function position(): BelongsTo
    {
        return $this->belongsTo(Position::class, 'id_jabatan');
    }

    /**
     * @return HasOne<Doctor, $this>
     */
    public function doctor(): HasOne
    {
        return $this->hasOne(Doctor::class, 'id_mpi', 'id_mpi');
    }

    /**
     * @return HasOneThrough<Education, MasterPersonIndex, $this>
     */
    public function education(): HasOneThrough
    {
        return $this->hasOneThrough(
            Education::class,
            MasterPersonIndex::class,
            'id',
            'id',
            'id_mpi',
            'id_pendidikan',
        );
    }

    /**
     * @return HasOneThrough<Occupation, MasterPersonIndex, $this>
     */
    public function occupation(): HasOneThrough
    {
        return $this->hasOneThrough(
            Occupation::class,
            MasterPersonIndex::class,
            'id',
            'id',
            'id_mpi',
            'id_pekerjaan',
        );
    }

    /**
     * @return BelongsToMany<MedicalProcedure, $this>
     */
    public function medicalProcedures(): BelongsToMany
    {
        return $this->belongsToMany(MedicalProcedure::class, 'procedure_employee', 'employee_id', 'procedure_id')
            ->withTimestamps();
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
            $q->whereRaw("nip LIKE ? ESCAPE '!'", [$like])
                ->orWhereHas('person', function (Builder $p) use ($like): void {
                    $p->whereRaw("nama LIKE ? ESCAPE '!'", [$like])
                        ->orWhereRaw("no_ktp LIKE ? ESCAPE '!'", [$like]);
                });
        });
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeWithTrashed(Builder $query): Builder
    {
        return $query->withoutGlobalScope('notDeleted');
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
            get: fn (): ?string => $this->attributes['nip'] ?? null,
            set: fn (mixed $value): array => ['nip' => $value],
        );
    }

    /**
     * @return Attribute<int|null, mixed>
     */
    protected function positionId(): Attribute
    {
        return Attribute::make(
            get: fn (): ?int => isset($this->attributes['id_jabatan']) ? (int) $this->attributes['id_jabatan'] : null,
            set: fn (mixed $value): array => ['id_jabatan' => $value !== null && $value !== '' ? (int) $value : null],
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
     * @return Attribute<bool, mixed>
     */
    protected function hasSignature(): Attribute
    {
        return Attribute::make(
            get: fn (): bool => ! empty($this->attributes['ttd']),
        );
    }

    /**
     * @return Attribute<string|null, mixed>
     */
    protected function signatureUrl(): Attribute
    {
        return Attribute::make(
            get: function (): ?string {
                $path = $this->attributes['ttd'] ?? null;
                if (! is_string($path) || $path === '') {
                    return null;
                }

                if (str_starts_with($path, 'data:') || str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
                    return $path;
                }

                return Storage::disk('public')->url($path);
            },
        );
    }

    /**
     * @return Attribute<ActiveFlag, mixed>
     */
    protected function status(): Attribute
    {
        return Attribute::make(
            get: function (mixed $value): ActiveFlag {
                if ($value instanceof ActiveFlag) {
                    return $value;
                }

                return (string) $value === ActiveFlag::Active->value || $value === 'active'
                    ? ActiveFlag::Active
                    : ActiveFlag::Inactive;
            },
            set: function (mixed $value): string {
                if ($value instanceof ActiveFlag) {
                    return $value->value;
                }

                if (is_string($value) && in_array(strtolower($value), ['active', '1', 'true'], true)) {
                    return ActiveFlag::Active->value;
                }

                return filter_var($value, FILTER_VALIDATE_BOOLEAN)
                    ? ActiveFlag::Active->value
                    : ActiveFlag::Inactive->value;
            },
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

    /**
     * @return Attribute<string, mixed>
     */
    protected function name(): Attribute
    {
        return $this->personAttribute('nama', '');
    }

    /**
     * @return Attribute<string|null, mixed>
     */
    protected function nationalId(): Attribute
    {
        return $this->personAttribute('no_ktp');
    }

    /**
     * @return Attribute<string|null, mixed>
     */
    protected function ihsNumber(): Attribute
    {
        return $this->personAttribute('ihs_id');
    }

    /**
     * @return Attribute<string|null, mixed>
     */
    protected function birthPlace(): Attribute
    {
        return $this->personAttribute('tempat_lahir');
    }

    /**
     * @return Attribute<string|null, mixed>
     */
    protected function birthDate(): Attribute
    {
        return $this->personAttribute('tgl_lahir');
    }

    /**
     * @return Attribute<string|null, mixed>
     */
    protected function gender(): Attribute
    {
        return $this->personAttribute('gender');
    }

    /**
     * @return Attribute<string|null, mixed>
     */
    protected function nationality(): Attribute
    {
        return $this->personAttribute('kebangsaan');
    }

    /**
     * @return Attribute<string|null, mixed>
     */
    protected function bloodType(): Attribute
    {
        return Attribute::make(
            get: function (): ?string {
                $val = $this->person?->gol_darah;

                return $val === '-' ? 'Unknown' : $val;
            },
            set: function (mixed $value): array {
                $this->pendingPersonAttributes['gol_darah'] = $value === 'Unknown' ? '-' : $value;

                return [];
            },
        );
    }

    /**
     * @return Attribute<string|null, mixed>
     */
    protected function allergies(): Attribute
    {
        return $this->personAttribute('alergi_lainnya');
    }

    /**
     * @return Attribute<string|null, mixed>
     */
    protected function religion(): Attribute
    {
        return $this->personAttribute('agama');
    }

    /**
     * @return Attribute<string|null, mixed>
     */
    protected function maritalStatus(): Attribute
    {
        return $this->personAttribute('status_perkawinan');
    }

    /**
     * @return Attribute<string|null, mixed>
     */
    protected function address(): Attribute
    {
        return $this->personAttribute('alamat');
    }

    /**
     * @return Attribute<string|null, mixed>
     */
    protected function postalCode(): Attribute
    {
        return $this->personAttribute('kode_pos');
    }

    /**
     * @return Attribute<string|null, mixed>
     */
    protected function provinceId(): Attribute
    {
        return $this->personAttribute('id_provinsi');
    }

    /**
     * @return Attribute<string|null, mixed>
     */
    protected function regencyId(): Attribute
    {
        return $this->personAttribute('id_kabupaten');
    }

    /**
     * @return Attribute<string|null, mixed>
     */
    protected function cityId(): Attribute
    {
        return $this->personAttribute('id_kabupaten');
    }

    /**
     * @return Attribute<string|null, mixed>
     */
    protected function districtId(): Attribute
    {
        return $this->personAttribute('id_kecamatan');
    }

    /**
     * @return Attribute<string|null, mixed>
     */
    protected function villageId(): Attribute
    {
        return $this->personAttribute('id_kelurahan');
    }

    /**
     * @return Attribute<string|null, mixed>
     */
    protected function phone(): Attribute
    {
        return Attribute::make(
            get: function (): ?string {
                $val = $this->person?->no_hp;

                return $val !== null && $val !== '' ? $val : null;
            },
            set: function (mixed $value): array {
                $this->pendingPersonAttributes['no_hp'] = $value !== null ? (string) $value : '';

                return [];
            },
        );
    }

    /**
     * @return Attribute<string|null, mixed>
     */
    protected function email(): Attribute
    {
        return $this->personAttribute('email');
    }

    /**
     * @return Attribute<int|null, mixed>
     */
    protected function educationId(): Attribute
    {
        return Attribute::make(
            get: fn (): ?int => $this->person?->id_pendidikan !== null ? (int) $this->person->id_pendidikan : null,
            set: function (mixed $value): array {
                $this->pendingPersonAttributes['id_pendidikan'] = $value !== null && $value !== '' ? (int) $value : null;

                return [];
            },
        );
    }

    /**
     * @return Attribute<int|null, mixed>
     */
    protected function occupationId(): Attribute
    {
        return Attribute::make(
            get: fn (): ?int => $this->person?->id_pekerjaan !== null ? (int) $this->person->id_pekerjaan : null,
            set: function (mixed $value): array {
                $this->pendingPersonAttributes['id_pekerjaan'] = $value !== null && $value !== '' ? (int) $value : null;

                return [];
            },
        );
    }

    /**
     * @return Attribute<string|null, mixed>
     */
    protected function profession(): Attribute
    {
        return Attribute::make(
            get: fn (): ?string => $this->position->name ?? $this->pendingPositionName,
            set: function (mixed $value): array {
                $this->pendingPositionName = is_string($value) && trim($value) !== '' ? trim($value) : null;

                return [];
            },
        );
    }

    /**
     * @return Attribute<mixed, mixed>
     */
    private function personAttribute(string $column, mixed $default = null): Attribute
    {
        return Attribute::make(
            get: fn (): mixed => $this->person?->getAttribute($column) ?? $default,
            set: function (mixed $value) use ($column): array {
                $this->pendingPersonAttributes[$column] = $value;

                return [];
            },
        );
    }
}
