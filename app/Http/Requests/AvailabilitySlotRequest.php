<?php

namespace App\Http\Requests;

use App\UserRole;
use Illuminate\Foundation\Http\FormRequest;

class AvailabilitySlotRequest extends FormRequest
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
            'perfil_id' => ['missing'], 'role' => ['missing'], 'zona_horaria' => ['missing'],
            'dia_semana' => [$presence, 'required', 'integer', 'between:1,7'],
            'hora_inicio' => [$presence, 'required', 'date_format:H:i'],
            'hora_fin' => [$presence, 'required', 'date_format:H:i'],
            'duracion_minima_minutos' => ['sometimes', 'required', 'integer', 'between:1,1439'],
            'aviso_previo_horas' => ['sometimes', 'required', 'integer', 'between:0,8760'],
            'observaciones' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ];
    }
}
