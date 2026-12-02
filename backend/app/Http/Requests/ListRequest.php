<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

abstract class ListRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function searchTerm(): ?string
    {
        $search = $this->query('search');
        if (! is_string($search)) {
            return null;
        }

        $trimmed = trim($search);

        return $trimmed !== '' ? $trimmed : null;
    }

    public function wantsAllRecords(): bool
    {
        $perPage = $this->query('per_page');

        return $perPage === '-1' || $perPage === 'all';
    }

    public function perPage(int $default = 15, int $max = 100): int
    {
        $raw = $this->query('per_page');
        if ($raw === null || $raw === '' || ! is_numeric($raw)) {
            return $default;
        }

        return min(max((int) $raw, 1), $max);
    }

    /**
     * Resolve an allowed database sort column and direction from query parameters.
     *
     * @param  array<string, string>  $allowedSortMap
     * @return array{column: string, direction: 'asc'|'desc'}
     */
    public function resolvedSort(
        array $allowedSortMap,
        string $defaultColumn = 'created_at',
        string $defaultDirection = 'desc',
    ): array {
        $requested = $this->query('sort', $this->query('sortBy', $defaultColumn));
        $requestedKey = is_string($requested) ? trim($requested) : '';

        if (! array_key_exists($requestedKey, $allowedSortMap)) {
            return [
                'column' => $defaultColumn,
                'direction' => $defaultDirection === 'asc' ? 'asc' : 'desc',
            ];
        }

        if ($this->has('direction')) {
            $rawDirection = strtolower((string) $this->query('direction', 'asc'));
            $direction = $rawDirection === 'desc' ? 'desc' : 'asc';
        } elseif ($this->has('sortDesc')) {
            $direction = filter_var($this->query('sortDesc', false), FILTER_VALIDATE_BOOLEAN) ? 'desc' : 'asc';
        } else {
            $direction = 'asc';
        }

        return [
            'column' => $allowedSortMap[$requestedKey],
            'direction' => $direction,
        ];
    }
}
