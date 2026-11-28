<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class BookingResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'customer' => ['id' => $this->customer->id, 'nombre' => $this->customer->name],
            'carer' => ['id' => $this->carer->id, 'nombre' => $this->carer->name],
            'carer_profile_id' => $this->carer_profile_id,
            'carer_service_id' => $this->carer_service_id,
            'tipo_servicio' => $this->tipo_servicio,
            'descripcion_servicio' => $this->descripcion_servicio,
            'fecha_servicio' => $this->fecha_servicio->format('Y-m-d'),
            'hora_inicio' => substr($this->hora_inicio, 0, 5),
            'hora_fin' => substr($this->hora_fin, 0, 5),
            'zona_horaria' => $this->zona_horaria,
            'starts_at' => $this->starts_at->toISOString(),
            'ends_at' => $this->ends_at->toISOString(),
            'duracion_minutos' => $this->duracion_minutos,
            'direccion_servicio' => $this->direccion_servicio,
            'notas' => $this->notas,
            'precio_hora' => $this->precio_hora,
            'precio_total' => $this->precio_total,
            'moneda' => $this->moneda,
            'estado' => $this->estado->value,
            'payment_required' => $this->payment_required,
            'payment_status' => $this->payments()->latest('id')->value('status'),
            'respondida_en' => $this->respondida_en?->toISOString(),
            'cancelada_en' => $this->cancelada_en?->toISOString(),
            'iniciada_en' => $this->iniciada_en?->toISOString(),
            'completada_en' => $this->completada_en?->toISOString(),
            'motivo_rechazo' => $this->motivo_rechazo,
            'motivo_cancelacion' => $this->motivo_cancelacion,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
