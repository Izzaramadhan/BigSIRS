<?php

namespace App\Http\Requests\MasterData;

use App\Http\Requests\ListRequest;

class ListPolyclinicsRequest extends ListRequest
{
    /**
     * @var array<string, string>
     */
    private const array ALLOWED_SORTS = [
        'id' => 'id',
        'code' => 'kode',
        'kode' => 'kode',
        'name' => 'nama',
        'nama' => 'nama',
        'service_type' => 'jenis',
        'jenis' => 'jenis',
        'quota' => 'kuota',
        'kuota' => 'kuota',
        'jkn_quota' => 'kuota_jkn',
        'kuota_jkn' => 'kuota_jkn',
        'is_active' => 'status',
        'status' => 'status',
        'created_at' => 'created_at',
        'updated_at' => 'updated_at',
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
            'service_type' => ['nullable', 'string', 'max:50'],
            'is_active' => ['nullable'],
            'parent_only' => ['nullable'],
            'exclude_id' => ['nullable', 'integer', 'min:1'],
            'sort' => ['nullable', 'string', 'max:50'],
            'sortBy' => ['nullable', 'string', 'max:50'],
            'direction' => ['nullable', 'string', 'in:asc,desc,ASC,DESC'],
            'per_page' => ['nullable'],
            'all' => ['nullable'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:500'],
        ];
    }

    public function serviceType(): ?string
    {
        $raw = $this->query('service_type');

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

    public function parentOnly(): bool
    {
        return filter_var($this->query('parent_only'), FILTER_VALIDATE_BOOLEAN);
    }

    public function excludeId(): ?int
    {
        $raw = $this->query('exclude_id');

        return is_numeric($raw) && (int) $raw > 0 ? (int) $raw : null;
    }

    public function lookupLimit(int $default = 200): int
    {
        $raw = $this->query('limit');
        if (! is_numeric($raw)) {
            return $default;
        }

        return max(1, min(500, (int) $raw));
    }

    /**
     * @return array{column: string, direction: 'asc'|'desc'}
     */
    public function polyclinicSort(string $defaultColumn = 'created_at', string $defaultDirection = 'desc'): array
    {
        return $this->resolvedSort(self::ALLOWED_SORTS, $defaultColumn, $defaultDirection);
    }
}
