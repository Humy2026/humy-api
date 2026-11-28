<?php

namespace App\Http\Requests;

use App\UserRole;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CarerServiceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->role === UserRole::Carer;
    }

    public function rules(): array
    {
        $presence = $this->isMethod('POST') ? 'required' : 'sometimes';

        return [
            'id' => ['missing'], 'user_id' => ['missing'], 'profile_id' => ['missing'],
            'perfil_id' => ['missing'], 'role' => ['missing'], 'precio' => ['missing'],
            'tipo' => [$presence, 'required', Rule::in(['adultos_mayores', 'ninos', 'mascotas'])],
            'precio_hora' => [$presence, 'required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:99999999.99'],
            'precio_oferta' => ['sometimes', 'nullable', 'numeric', 'decimal:0,2', 'min:0.01', 'max:99999999.99'],
            'oferta_activa' => ['sometimes', 'required', 'boolean'],
            'descripcion' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'estado' => ['sometimes', 'required', Rule::in(['activo', 'inactivo'])],
        ];
    }
}
