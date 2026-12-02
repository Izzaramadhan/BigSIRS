<?php

namespace App\Http\Requests\Api\V1\MasterData;

use App\Support\LegacyAccess;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ServiceTypeRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()?->hasPermission(\App\Models\User::PERMISSION_MASTER_DATA_WRITE) ?? false;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $id = $this->route('service_type')?->id ?? $this->route('service_type');

        $uniqueRule = LegacyAccess::isAvailable('ref_jenis_layanan')
            ? Rule::unique('legacy.ref_jenis_layanan', 'nama')->ignore($id)->whereNull('deleted_at')
            : Rule::unique('service_types', 'name')->ignore($id)->whereNull('deleted_at');

        return [
            'name' => [
                'required',
                'string',
                'max:45',
                $uniqueRule,
            ],
            'is_active' => ['nullable', 'boolean'],
        ];
    }

    /**
     * Get custom attributes for validator errors.
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => 'nama jenis layanan',
        ];
    }

    /**
     * Get custom messages for validator errors.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Nama jenis layanan wajib diisi.',
            'name.unique' => 'Nama jenis layanan sudah digunakan.',
        ];
    }
}
