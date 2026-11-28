<?php

namespace App\Http\Requests;

use App\UserRole;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CareRecipientRequest extends FormRequest
{
    public function authorize(): bool
    {
        return in_array($this->user()?->role, [UserRole::Customer, UserRole::Carer], true);
    }

    public function rules(): array
    {
        $presence = $this->isMethod('POST') ? 'required' : 'sometimes';

        return [
            'id' => ['missing'],
            'user_id' => ['missing'],
            'profile_id' => ['missing'],
            'perfil_id' => ['missing'],
            'role' => ['missing'],
            'nombre' => [$presence, 'required', 'string', 'max:255'],
            'tipo_cuidado' => [$presence, 'required', Rule::in(['adultos_mayores', 'ninos', 'mascotas'])],
            'rol' => ['sometimes', 'nullable', 'string', 'max:100'],
            'especificacion' => ['sometimes', 'nullable', 'string', 'max:255'],
            'edad' => ['sometimes', 'nullable', 'integer', 'between:0,150'],
            'movilidad' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'medicacion' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'alergias' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'diagnostico' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'contacto_emergencia' => ['sometimes', 'nullable', 'string', 'max:255'],
        ];
    }
}
