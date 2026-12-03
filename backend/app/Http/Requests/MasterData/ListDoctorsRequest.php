<?php

namespace App\Http\Requests\MasterData;

use App\Http\Requests\ListRequest;

class ListDoctorsRequest extends ListRequest
{
    /**
     * @var array<string, string>
     */
    private const array ALLOWED_SORTS = [
        'id' => 'ref_dokter.id',
        'name' => 'person_name',
        'nama' => 'person_name',
        'sip_number' => 'ref_dokter.sip',
        'sip' => 'ref_dokter.sip',
        'str_number' => 'ref_dokter.no_str',
        'no_str' => 'ref_dokter.no_str',
        'is_active' => 'ref_dokter.status',
        'status' => 'ref_dokter.status',
        'created_at' => 'ref_dokter.created_at',
        'updated_at' => 'ref_dokter.updated_at',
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
            'specialization_id' => ['nullable', 'integer', 'min:1'],
            'polyclinic_id' => ['nullable', 'integer', 'min:1'],
            'id_poliklinik' => ['nullable', 'integer', 'min:1'],
            'date' => ['nullable', 'string', 'max:40'],
            'admission_date' => ['nullable', 'string', 'max:40'],
            'is_active' => ['nullable'],
            'status' => ['nullable'],
            'include_inactive' => ['nullable'],
            'ids' => ['nullable'],
            'sort' => ['nullable', 'string', 'max:50'],
            'sortBy' => ['nullable', 'string', 'max:50'],
            'direction' => ['nullable', 'string', 'in:asc,desc,ASC,DESC'],
            'per_page' => ['nullable'],
            'all' => ['nullable'],
        ];
    }

    public function specializationId(): ?int
    {
        $raw = $this->query('specialization_id');

        return is_numeric($raw) && (int) $raw > 0 ? (int) $raw : null;
    }

    public function polyclinicId(): ?int
    {
        $raw = $this->query('polyclinic_id') ?? $this->query('id_poliklinik');

        return is_numeric($raw) && (int) $raw > 0 ? (int) $raw : null;
    }

    public function scheduleDate(): ?string
    {
        $raw = $this->query('date') ?? $this->query('admission_date');

        return is_string($raw) && trim($raw) !== '' ? trim($raw) : null;
    }

    public function activeFilter(bool $isLookup = false): ?bool
    {
        if ($this->has('is_active')) {
            $raw = $this->query('is_active');
            if ($raw !== null && $raw !== '' && $raw !== 'all') {
                return filter_var($raw, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            }
        }

        if ($this->has('status')) {
            $raw = $this->query('status');
            if ($raw !== null && $raw !== '' && $raw !== 'all') {
                return filter_var($raw, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            }
        }

        if ($isLookup && ! $this->boolean('include_inactive')) {
            return true;
        }

        return null;
    }

    /**
     * @return list<int>
     */
    public function requestedIds(): array
    {
        if (! $this->has('ids')) {
            return [];
        }

        $raw = $this->query('ids');
        $parts = is_array($raw) ? $raw : explode(',', (string) $raw);

        return array_values(array_filter(array_map('intval', $parts), static fn (int $id): bool => $id > 0));
    }

    /**
     * @return array{column: string, direction: 'asc'|'desc'}
     */
    public function doctorSort(string $defaultColumn = 'ref_dokter.created_at', string $defaultDirection = 'desc'): array
    {
        return $this->resolvedSort(self::ALLOWED_SORTS, $defaultColumn, $defaultDirection);
    }
}
