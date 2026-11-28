<?php

namespace App\Http\Requests;

use App\UserRole;
use Illuminate\Foundation\Http\FormRequest;

class UpdateProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return in_array($this->user()?->role, [UserRole::Customer, UserRole::Carer], true);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $carerOnly = $this->user()->role === UserRole::Carer ? 'sometimes' : 'prohibited';

        return [
            'user_id' => ['prohibited'],
            'id' => ['prohibited'],
            'role' => ['prohibited'],
            'dni' => ['sometimes', 'nullable', 'string', 'max:20'],
            'fecha_nacimiento' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'before:today'],
            'direccion' => ['sometimes', 'nullable', 'string', 'max:255'],
            'ciudad' => ['sometimes', 'nullable', 'string', 'max:100'],
            'codigo_postal' => ['sometimes', 'nullable', 'string', 'max:20'],
            'idiomas' => ['sometimes', 'nullable', 'string', 'max:255'],
            'descripcion_personal' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'preferencias' => ['sometimes', 'nullable', 'string', 'max:255'],
            'area_ocupacional' => [$carerOnly, 'nullable', 'string', 'max:255'],
            'tipo_cuidado' => [$carerOnly, 'nullable', 'string', 'max:255'],
            'experiencia' => [$carerOnly, 'nullable', 'string', 'max:255'],
            'certificaciones' => [$carerOnly, 'nullable', 'string', 'max:255'],
            'descripcion_general_servicio' => [$carerOnly, 'nullable', 'string', 'max:5000'],
        ];
    }
}
