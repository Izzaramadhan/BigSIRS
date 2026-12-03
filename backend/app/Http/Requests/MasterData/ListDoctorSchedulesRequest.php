<?php

namespace App\Http\Requests\MasterData;

use App\Http\Requests\ListRequest;

class ListDoctorSchedulesRequest extends ListRequest
{
    /**
     * @var array<string, string>
     */
    private const array ALLOWED_SORTS = [
        'id' => 'id',
        'doctor_id' => 'id_dokter',
        'id_dokter' => 'id_dokter',
        'polyclinic_id' => 'id_poliklinik',
        'id_poliklinik' => 'id_poliklinik',
        'day_of_week' => 'index_hari',
        'index_hari' => 'index_hari',
        'start_time' => 'jam_mulai',
        'jam_mulai' => 'jam_mulai',
        'created_at' => 'created_at',
        'updated_at' => 'updated_at',
    ];

    protected function prepareForValidation(): void
    {
        $sort = $this->input('sort') ?? $this->input('sortBy') ?? $this->input('sort_by');
        $direction = $this->input('direction') ?? $this->input('sort_dir');
        if ($direction === null && $this->has('sort_desc')) {
            $direction = filter_var($this->input('sort_desc'), FILTER_VALIDATE_BOOLEAN) ? 'desc' : 'asc';
        }

        $merge = [];
        if ($sort !== null) {
            $merge['sort'] = $sort;
        }
        if ($direction !== null) {
            $merge['direction'] = $direction;
        }

        if ($merge !== []) {
            $this->merge($merge);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:100'],
            'doctor_id' => ['nullable', 'integer', 'min:1'],
            'polyclinic_id' => ['nullable', 'integer', 'min:1'],
            'day_of_week' => ['nullable', 'integer', 'between:1,7'],
            'is_holiday' => ['nullable'],
            'sort' => ['nullable', 'string', 'max:50'],
            'sortBy' => ['nullable', 'string', 'max:50'],
            'direction' => ['nullable', 'string', 'in:asc,desc,ASC,DESC'],
            'per_page' => ['nullable'],
            'all' => ['nullable'],
        ];
    }

    public function doctorId(): ?int
    {
        $raw = $this->query('doctor_id');

        return is_numeric($raw) && (int) $raw > 0 ? (int) $raw : null;
    }

    public function polyclinicId(): ?int
    {
        $raw = $this->query('polyclinic_id');

        return is_numeric($raw) && (int) $raw > 0 ? (int) $raw : null;
    }

    public function dayOfWeek(): ?int
    {
        $raw = $this->query('day_of_week');

        return is_numeric($raw) && (int) $raw >= 1 && (int) $raw <= 7 ? (int) $raw : null;
    }

    public function holidayFilter(): ?bool
    {
        if (! $this->has('is_holiday') || $this->query('is_holiday') === '' || $this->query('is_holiday') === null) {
            return null;
        }

        return filter_var($this->query('is_holiday'), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
    }

    /**
     * @return array{column: string, direction: 'asc'|'desc'}
     */
    public function scheduleSort(string $defaultColumn = 'id', string $defaultDirection = 'desc'): array
    {
        if (! $this->filled('sort') && ! $this->filled('sortBy')) {
            return [
                'column' => $defaultColumn,
                'direction' => $defaultDirection === 'asc' ? 'asc' : 'desc',
            ];
        }

        return $this->resolvedSort(self::ALLOWED_SORTS, $defaultColumn, $defaultDirection);
    }
}
