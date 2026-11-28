<?php

namespace App\Http\Requests;

use App\UserRole;
use Illuminate\Foundation\Http\FormRequest;

class StoreBookingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->role === UserRole::Customer;
    }

    public function rules(): array
    {
        $rules = [
            'carer_profile_id' => ['required', 'integer', 'min:1'],
            'carer_service_id' => ['required', 'integer', 'min:1'],
            'fecha_servicio' => ['required', 'date_format:Y-m-d'],
            'hora_inicio' => ['required', 'date_format:H:i'],
            'duracion_minutos' => ['required', 'integer', 'between:30,1439'],
            'direccion_servicio' => ['required', 'string', 'max:255'],
            'notas' => ['sometimes', 'nullable', 'string', 'max:1000'],
        ];
        foreach (['id', 'user_id', 'profile_id', 'customer_user_id', 'carer_user_id', 'estado',
            'precio_hora', 'precio_total', 'moneda', 'zona_horaria', 'tipo_servicio', 'descripcion_servicio',
            'starts_at', 'ends_at', 'hora_fin', 'respondida_en', 'cancelada_en', 'iniciada_en',
            'completada_en', 'payment_required', 'paid_at', 'motivo_cancelacion', 'motivo_rechazo'] as $field) {
            $rules[$field] = ['missing'];
        }

        return $rules;
    }
}
