<?php

namespace App\Models\MasterData;

use App\Enums\ActiveFlag;
use App\Models\Concerns\TracksEditor;
use App\Models\Concerns\UsesSdmConnection;
use App\Models\Polyclinic;
use Database\Factories\MasterData\DoctorScheduleFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Model kanonik Jadwal Dokter SIMRS (`trx_jadwal_dokter`).
 *
 * Baris aktif SIMRS umumnya memiliki `deleted_at` terisi timestamp awal sementara
 * penanda aktif menggunakan kolom `status = '1'`. Visibilitas aktif dan soft delete
 * dikelola langsung melalui kolom `status` tanpa `HasDeletedMarker`.
 *
 * @property int $id
 * @property int|null $id_dokter
 * @property string $hari_praktik
 * @property string|null $jam_mulai
 * @property string|null $jam_selesai
 * @property int|null $id_poliklinik
 * @property ActiveFlag $status
 * @property string|null $created_at
 * @property string|null $updated_at
 * @property string|null $deleted_at
 * @property int|null $id_user
 * @property int|null $index_hari
 * @property int|null $kuota_online
 * @property int|null $libur
 * @property int|null $order_by_antrean
 * @property string|null $tanggal_mulai_libur
 * @property string|null $tanggal_selesai_libur
 * @property-read Doctor|null $doctor
 * @property-read Polyclinic|null $polyclinic
 */
#[Table('trx_jadwal_dokter')]
#[Fillable([
    'id_dokter',
    'hari_praktik',
    'jam_mulai',
    'jam_selesai',
    'id_poliklinik',
    'status',
    'created_at',
    'updated_at',
    'deleted_at',
    'id_user',
    'index_hari',
    'kuota_online',
    'libur',
    'order_by_antrean',
    'tanggal_mulai_libur',
    'tanggal_selesai_libur',
    'doctor_id',
    'polyclinic_id',
    'day_of_week',
    'start_time',
    'end_time',
    'is_holiday',
    'online_quota',
    'holiday_start_date',
    'holiday_end_date',
])]
class DoctorSchedule extends Model
{
    /** @use HasFactory<DoctorScheduleFactory> */
    use HasFactory, TracksEditor, UsesSdmConnection;

    public const array DAY_NAMES = [
        1 => 'Senin',
        2 => 'Selasa',
        3 => 'Rabu',
        4 => 'Kamis',
        5 => 'Jumat',
        6 => 'Sabtu',
        7 => 'Minggu',
    ];

    protected $table = 'trx_jadwal_dokter';

    public $timestamps = false;

    protected $casts = [
        'id_dokter' => 'integer',
        'id_poliklinik' => 'integer',
        'id_user' => 'integer',
        'index_hari' => 'integer',
        'kuota_online' => 'integer',
        'libur' => 'boolean',
        'status' => ActiveFlag::class,
    ];

    protected static function newFactory(): DoctorScheduleFactory
    {
        return DoctorScheduleFactory::new();
    }

    protected static function booted(): void
    {
        static::addGlobalScope('activeRecord', function (Builder $builder): void {
            $table = $builder->getModel()->getTable();
            $builder->where("{$table}.status", ActiveFlag::Active->value);
        });

        static::creating(function (self $schedule): void {
            if ($schedule->getAttribute('status') === null) {
                $schedule->setAttribute('status', ActiveFlag::Active->value);
            }
            if ($schedule->getAttribute('created_at') === null) {
                $schedule->setAttribute('created_at', now()->format('Y-m-d H:i:s'));
            }
        });
    }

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
     * @return BelongsTo<Doctor, $this>
     */
    public function doctor(): BelongsTo
    {
        return $this->belongsTo(Doctor::class, 'id_dokter');
    }

    /**
     * @return BelongsTo<Polyclinic, $this>
     */
    public function polyclinic(): BelongsTo
    {
        return $this->belongsTo(Polyclinic::class, 'id_poliklinik');
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeWhereDayIndex(Builder $query, int $dayIndex): Builder
    {
        $table = $this->getTable();
        $dayName = self::dayNameFromIndex($dayIndex);

        return $query->where(function (Builder $q) use ($table, $dayIndex, $dayName): void {
            $q->where("{$table}.index_hari", $dayIndex)
                ->orWhere("{$table}.hari_praktik", $dayName);
        });
    }

    public static function dayNameFromIndex(int $dayIndex): string
    {
        return self::DAY_NAMES[$dayIndex] ?? 'Senin';
    }

    public static function dayIndexFromName(?string $name): int
    {
        $normalized = mb_strtolower(trim((string) $name));
        foreach (self::DAY_NAMES as $index => $dayName) {
            if (mb_strtolower($dayName) === $normalized) {
                return $index;
            }
        }

        return 1;
    }

    /**
     * @return Attribute<int|null, mixed>
     */
    protected function doctorId(): Attribute
    {
        return Attribute::make(
            get: fn (): ?int => isset($this->attributes['id_dokter']) ? (int) $this->attributes['id_dokter'] : null,
            set: fn (mixed $value): array => ['id_dokter' => $value !== null && $value !== '' ? (int) $value : null],
        );
    }

    /**
     * @return Attribute<int|null, mixed>
     */
    protected function polyclinicId(): Attribute
    {
        return Attribute::make(
            get: fn (): ?int => isset($this->attributes['id_poliklinik']) ? (int) $this->attributes['id_poliklinik'] : null,
            set: fn (mixed $value): array => ['id_poliklinik' => $value !== null && $value !== '' ? (int) $value : null],
        );
    }

    /**
     * @return Attribute<int, mixed>
     */
    protected function dayOfWeek(): Attribute
    {
        return Attribute::make(
            get: function (): int {
                $index = $this->attributes['index_hari'] ?? null;
                if ($index !== null && (int) $index >= 1 && (int) $index <= 7) {
                    return (int) $index;
                }

                return self::dayIndexFromName($this->attributes['hari_praktik'] ?? null);
            },
            set: function (mixed $value): array {
                $index = is_numeric($value) ? (int) $value : self::dayIndexFromName((string) $value);

                return [
                    'index_hari' => $index,
                    'hari_praktik' => self::dayNameFromIndex($index),
                ];
            },
        );
    }

    /**
     * @return Attribute<string|null, mixed>
     */
    protected function startTime(): Attribute
    {
        return Attribute::make(
            get: fn (): ?string => $this->attributes['jam_mulai'] ?? null,
            set: fn (mixed $value): array => ['jam_mulai' => $value],
        );
    }

    /**
     * @return Attribute<string|null, mixed>
     */
    protected function endTime(): Attribute
    {
        return Attribute::make(
            get: fn (): ?string => $this->attributes['jam_selesai'] ?? null,
            set: fn (mixed $value): array => ['jam_selesai' => $value],
        );
    }

    /**
     * @return Attribute<bool, mixed>
     */
    protected function isHoliday(): Attribute
    {
        return Attribute::make(
            get: fn (): bool => (bool) ($this->attributes['libur'] ?? false),
            set: fn (mixed $value): array => ['libur' => filter_var($value, FILTER_VALIDATE_BOOLEAN) ? 1 : 0],
        );
    }

    /**
     * @return Attribute<int, mixed>
     */
    protected function onlineQuota(): Attribute
    {
        return Attribute::make(
            get: fn (): int => (int) ($this->attributes['kuota_online'] ?? 0),
            set: fn (mixed $value): array => ['kuota_online' => (int) ($value ?? 0)],
        );
    }

    /**
     * @return Attribute<string|null, mixed>
     */
    protected function holidayStartDate(): Attribute
    {
        return Attribute::make(
            get: fn (): ?string => $this->attributes['tanggal_mulai_libur'] ?? null,
            set: fn (mixed $value): array => ['tanggal_mulai_libur' => $value],
        );
    }

    /**
     * @return Attribute<string|null, mixed>
     */
    protected function holidayEndDate(): Attribute
    {
        return Attribute::make(
            get: fn (): ?string => $this->attributes['tanggal_selesai_libur'] ?? null,
            set: fn (mixed $value): array => ['tanggal_selesai_libur' => $value],
        );
    }
}
