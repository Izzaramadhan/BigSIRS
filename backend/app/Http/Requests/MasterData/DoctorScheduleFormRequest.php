<?php

namespace App\Http\Requests\MasterData;

use App\Enums\ActiveFlag;
use App\Models\MasterData\DoctorSchedule;
use App\Models\User;
use App\Support\SimrsRule;
use App\Support\SimrsSdmConnection;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

abstract class DoctorScheduleFormRequest extends FacilityFormRequest
{
    protected function requiredMenuPermission(): string
    {
        return User::MENU_MASTER_DATA_DOCTOR_SCHEDULES;
    }

    protected function prepareForValidation(): void
    {
        $merge = [
            'doctor_id' => $this->normalizeIdentifier($this->input('doctor_id')),
            'polyclinic_id' => $this->normalizeIdentifier($this->input('polyclinic_id')),
        ];

        $rawStart = $this->input('start_time');
        if (is_string($rawStart) && trim($rawStart) !== '') {
            $merge['start_time'] = substr(trim($rawStart), 0, 5);
        }

        $rawEnd = $this->input('end_time');
        if (is_string($rawEnd) && trim($rawEnd) !== '') {
            $merge['end_time'] = substr(trim($rawEnd), 0, 5);
        }

        $rawDay = $this->input('day_of_week');
        if (is_string($rawDay) && ! is_numeric($rawDay) && trim($rawDay) !== '') {
            $normalized = mb_strtolower(trim($rawDay));
            foreach (DoctorSchedule::DAY_NAMES as $idx => $dayName) {
                if (mb_strtolower($dayName) === $normalized) {
                    $merge['day_of_week'] = $idx;
                    break;
                }
            }
        } elseif (is_numeric($rawDay)) {
            $merge['day_of_week'] = (int) $rawDay;
        }

        $this->merge($merge);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $doctorConn = SimrsSdmConnection::forTable('ref_dokter');
        $polyConn = SimrsSdmConnection::forTable('ref_poliklinik');

        return [
            'doctor_id' => [
                'bail',
                'required',
                'integer',
                SimrsRule::exists('ref_dokter', 'id', 'Dokter yang dipilih tidak valid.', connection: $doctorConn),
            ],
            'polyclinic_id' => [
                'bail',
                'required',
                'integer',
                SimrsRule::exists('ref_poliklinik', 'id', 'Poliklinik yang dipilih tidak valid.', connection: $polyConn),
            ],
            'day_of_week' => [
                'required',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (! is_int($value) && ! is_numeric($value)) {
                        $fail('Hari praktik harus berupa angka 1-7.');

                        return;
                    }

                    $dayInt = (int) $value;
                    if ($dayInt < 1 || $dayInt > 7) {
                        $fail('Hari praktik harus di antara Senin (1) sampai Minggu (7).');
                    }
                },
            ],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i', 'after:start_time'],
            'is_holiday' => ['nullable', 'boolean'],
            'online_quota' => ['nullable', 'integer', 'min:0'],
            'holiday_start_date' => ['nullable', 'date'],
            'holiday_end_date' => ['nullable', 'date', 'after_or_equal:holiday_start_date'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'doctor_id.required' => 'Dokter wajib dipilih.',
            'polyclinic_id.required' => 'Poliklinik wajib dipilih.',
            'start_time.date_format' => 'Format jam mulai harus JJ:MM.',
            'end_time.date_format' => 'Format jam selesai harus JJ:MM.',
            'end_time.after' => 'Jam selesai harus lebih besar dari jam mulai.',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function toColumns(): array
    {
        $validated = $this->validated();
        $dayIndex = (int) $validated['day_of_week'];
        $startTime = strlen((string) $validated['start_time']) === 5 ? $validated['start_time'].':00' : (string) $validated['start_time'];
        $endTime = strlen((string) $validated['end_time']) === 5 ? $validated['end_time'].':00' : (string) $validated['end_time'];

        return [
            'id_dokter' => (int) $validated['doctor_id'],
            'id_poliklinik' => (int) $validated['polyclinic_id'],
            'index_hari' => $dayIndex,
            'hari_praktik' => DoctorSchedule::dayNameFromIndex($dayIndex),
            'jam_mulai' => $startTime,
            'jam_selesai' => $endTime,
            'libur' => (bool) ($validated['is_holiday'] ?? false) ? 1 : 0,
            'kuota_online' => (int) ($validated['online_quota'] ?? 0),
            'tanggal_mulai_libur' => $validated['holiday_start_date'] ?? null,
            'tanggal_selesai_libur' => $validated['holiday_end_date'] ?? null,
            'status' => ActiveFlag::Active->value,
        ];
    }
}
