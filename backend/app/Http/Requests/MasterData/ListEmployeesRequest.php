<?php

namespace App\Http\Requests\MasterData;

use App\Http\Requests\ListRequest;

class ListEmployeesRequest extends ListRequest
{
    /**
     * @var array<string, string>
     */
    private const array ALLOWED_SORTS = [
        'id' => 'ref_pegawai.id',
        'code' => 'ref_pegawai.nip',
        'nip' => 'ref_pegawai.nip',
        'name' => 'person_name',
        'nama' => 'person_name',
        'position_id' => 'ref_pegawai.id_jabatan',
        'id_jabatan' => 'ref_pegawai.id_jabatan',
        'is_active' => 'ref_pegawai.status',
        'status' => 'ref_pegawai.status',
        'created_at' => 'ref_pegawai.created_at',
        'updated_at' => 'ref_pegawai.updated_at',
    ];

    protected function prepareForValidation(): void
    {
        $sort = $this->input('sort') ?? $this->input('sortBy') ?? $this->input('sort_by');
        $direction = $this->input('direction') ?? $this->input('sort_dir');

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
            'position_id' => ['nullable', 'integer', 'min:1'],
            'profession' => ['nullable', 'string', 'max:100'],
            'is_active' => ['nullable'],
            'exclude_doctors' => ['nullable'],
            'sort' => ['nullable', 'string', 'max:50'],
            'sortBy' => ['nullable', 'string', 'max:50'],
            'direction' => ['nullable', 'string', 'in:asc,desc,ASC,DESC'],
            'per_page' => ['nullable'],
            'all' => ['nullable'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:500'],
        ];
    }

    public function positionId(): ?int
    {
        $raw = $this->query('position_id');

        return is_numeric($raw) && (int) $raw > 0 ? (int) $raw : null;
    }

    public function profession(): ?string
    {
        $raw = $this->query('profession');

        return is_string($raw) && trim($raw) !== '' && trim($raw) !== 'all' ? trim($raw) : null;
    }

    public function activeFilter(): ?bool
    {
        if (! $this->has('is_active')) {
            return null;
        }

        $raw = $this->query('is_active');
        if ($raw === null || $raw === '' || $raw === 'all') {
            return null;
        }

        return filter_var($raw, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
    }

    public function excludeDoctors(): bool
    {
        return filter_var($this->query('exclude_doctors'), FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * @return array{column: string, direction: 'asc'|'desc'}
     */
    public function employeeSort(string $defaultColumn = 'ref_pegawai.created_at', string $defaultDirection = 'desc'): array
    {
        return $this->resolvedSort(self::ALLOWED_SORTS, $defaultColumn, $defaultDirection);
    }
}
