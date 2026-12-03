<?php

namespace App\Http\Requests\MasterData;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

class UpdateDoctorStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null
            && $user->hasPermission(User::PERMISSION_MASTER_DATA_STATUS)
            && $user->hasMenuPermission(User::MENU_MASTER_DATA_DOCTORS);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'is_active' => ['required', 'boolean'],
        ];
    }
}
