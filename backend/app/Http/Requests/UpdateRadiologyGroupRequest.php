<?php

namespace App\Http\Requests;

use App\Models\User;
use App\Support\LegacyAccess;
use App\Support\SimrsBasicDataConnection;
use App\Support\SimrsRule;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateRadiologyGroupRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()?->hasPermission(User::PERMISSION_MASTER_DATA_WRITE) ?? false;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $catExists = LegacyAccess::isAvailable('ref_grup_rad') ? 'exists:legacy.ref_kategori_rad,id' : 'exists:radiology_categories,id';
        $typeExists = LegacyAccess::isAvailable('ref_grup_rad') ? 'exists:legacy.ref_tipe_rad,id' : 'exists:radiology_types,id';
        $actExists = SimrsRule::exists('ref_jenis_kegiatan', 'id', 'Jenis kegiatan tidak valid atau sudah dihapus.', connection: SimrsBasicDataConnection::forTable('ref_jenis_kegiatan'));
        $itemGroupExists = LegacyAccess::isAvailable('ref_grup_rad') ? 'exists:legacy.ref_kelompok_item_rad,id' : 'exists:radiology_item_groups,id';

        return [
            'name' => ['required', 'string', 'max:255'],
            'radiology_category_id' => ['required', $catExists],
            'radiology_type_id' => ['required', $typeExists],
            'activity_type_id' => ['required', $actExists],
            'price' => ['required', 'numeric', 'min:0'],
            'interpretation_price' => ['required', 'numeric', 'min:0'],
            'loinc_code' => ['nullable', 'string', 'max:255'],
            'loinc_url' => ['nullable', 'string', 'url', 'max:255'],
            'is_active' => ['boolean'],
            'radiology_item_group_ids' => ['nullable', 'array'],
            'radiology_item_group_ids.*' => [$itemGroupExists, 'distinct'],
        ];
    }
}
