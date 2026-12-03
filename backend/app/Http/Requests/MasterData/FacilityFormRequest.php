<?php

namespace App\Http\Requests\MasterData;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Basis FormRequest untuk modul cluster fasilitas SIMRS (`ref_gedung`..`ref_bed`) agar pemeriksaan
 * otorisasi dan normalisasi input dasar konsisten tanpa duplikasi antar FormRequest.
 */
abstract class FacilityFormRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        if ($user === null || ! $user->hasPermission(User::PERMISSION_MASTER_DATA_WRITE)) {
            return false;
        }

        $menuPermission = $this->requiredMenuPermission();
        if ($menuPermission !== null && ! $user->hasMenuPermission($menuPermission)) {
            return false;
        }

        return true;
    }

    protected function requiredMenuPermission(): ?string
    {
        return null;
    }

    protected function normalizeIdentifier(mixed $value): mixed
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_int($value)) {
            return $value;
        }

        if (is_string($value) && preg_match('/^\s*-?\d+\s*$/', $value) === 1) {
            return (int) trim($value);
        }

        return $value;
    }

    protected function normalizeInlineText(mixed $value): mixed
    {
        if (! is_string($value)) {
            return $value;
        }

        return preg_replace('/\s+/', ' ', trim($value));
    }

    protected function normalizeNullableText(mixed $value): mixed
    {
        if (! is_string($value)) {
            return $value;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }

    protected function normalizeNullableInlineText(mixed $value): mixed
    {
        if (! is_string($value)) {
            return $value;
        }

        $normalized = $this->normalizeInlineText($value);

        return $normalized === '' ? null : $normalized;
    }
}
