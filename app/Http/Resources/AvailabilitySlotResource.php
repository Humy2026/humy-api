<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AvailabilitySlotResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'dia_semana' => $this->dia_semana,
            'hora_inicio' => substr($this->hora_inicio, 0, 5),
            'hora_fin' => substr($this->hora_fin, 0, 5),
            'duracion_minima_minutos' => $this->duracion_minima_minutos,
            'aviso_previo_horas' => $this->aviso_previo_horas,
            'observaciones' => $this->observaciones,
            'zona_horaria' => $this->zona_horaria,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
