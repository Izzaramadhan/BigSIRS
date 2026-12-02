<?php

namespace App\Http\Requests\MasterData;

abstract class SimrsMasterFormRequest extends FacilityFormRequest
{
    protected function normalizeStringIdentifier(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_int($value) || is_float($value) || is_string($value)) {
            $trimmed = trim((string) $value);

            return $trimmed === '' ? null : $trimmed;
        }

        return null;
    }

    /**
     * Normalisasi input boolean opsional secara aman tanpa mengubah nilai non-boolean menjadi true.
     */
    protected function normalizeOptionalBoolean(mixed $value): mixed
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_bool($value)) {
            return $value;
        }

        $parsed = filter_var($value, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE);

        return $parsed ?? $value;
    }
}
