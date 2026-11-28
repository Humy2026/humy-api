<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PublicCarerResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'nombre' => $this->user->name,
            'ciudad' => $this->ciudad,
            'idiomas' => $this->idiomas,
            'descripcion_personal' => $this->descripcion_personal,
            'area_ocupacional' => $this->area_ocupacional,
            'experiencia' => $this->experiencia,
            'descripcion_general_servicio' => $this->descripcion_general_servicio,
            'services' => $this->services->map(fn ($service) => [
                'id' => $service->id,
                'tipo' => $service->tipo,
                'descripcion' => $service->descripcion,
                'precio_hora' => $service->precio_hora,
                'oferta_activa' => $service->oferta_activa,
                'precio_oferta' => $service->oferta_activa ? $service->precio_oferta : null,
                'precio_efectivo' => $service->oferta_activa ? $service->precio_oferta : $service->precio_hora,
            ])->values()->all(),
            'availability' => $this->availabilitySlots->map(fn ($slot) => [
                'dia_semana' => $slot->dia_semana,
                'hora_inicio' => substr($slot->hora_inicio, 0, 5),
                'hora_fin' => substr($slot->hora_fin, 0, 5),
                'duracion_minima_minutos' => $slot->duracion_minima_minutos,
                'aviso_previo_horas' => $slot->aviso_previo_horas,
                'zona_horaria' => $slot->zona_horaria,
            ])->values()->all(),
        ];
    }
}
