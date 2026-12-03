<?php

namespace App\Http\Resources\MasterData;

use App\Models\MasterData\DoctorSchedule;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin DoctorSchedule
 */
class DoctorScheduleResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $doctor = $this->whenLoaded('doctor');
        $polyclinic = $this->whenLoaded('polyclinic');
        $dayIndex = $this->day_of_week;

        return [
            'id' => (int) $this->id,
            'doctor_id' => $this->id_dokter !== null ? (int) $this->id_dokter : null,
            'polyclinic_id' => $this->id_poliklinik !== null ? (int) $this->id_poliklinik : null,
            'day_of_week' => $dayIndex,
            'day_name' => $this->hari_praktik !== '' ? $this->hari_praktik : DoctorSchedule::dayNameFromIndex($dayIndex),
            'start_time' => $this->jam_mulai !== null ? substr((string) $this->jam_mulai, 0, 5) : null,
            'end_time' => $this->jam_selesai !== null ? substr((string) $this->jam_selesai, 0, 5) : null,
            'is_holiday' => (bool) $this->is_holiday,
            'online_quota' => (int) $this->online_quota,
            'holiday_start_date' => $this->holiday_start_date,
            'holiday_end_date' => $this->holiday_end_date,
            'is_active' => $this->status->isActive(),
            'doctor' => $doctor !== null ? [
                'id' => (int) $doctor->id,
                'name' => $doctor->person->nama ?? '',
                'specialization' => $doctor->relationLoaded('specialization') && $doctor->specialization !== null ? [
                    'id' => (int) $doctor->specialization->id,
                    'code' => $doctor->specialization->code,
                    'name' => $doctor->specialization->name,
                    'title' => $doctor->specialization->title,
                ] : null,
            ] : null,
            'polyclinic' => $polyclinic !== null ? [
                'id' => (int) $polyclinic->id,
                'code' => $polyclinic->code,
                'name' => $polyclinic->name,
            ] : null,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
