<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProfileResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'dni' => $this->dni,
            'fecha_nacimiento' => $this->fecha_nacimiento?->format('Y-m-d'),
            'direccion' => $this->direccion,
            'ciudad' => $this->ciudad,
            'codigo_postal' => $this->codigo_postal,
            'idiomas' => $this->idiomas,
            'descripcion_personal' => $this->descripcion_personal,
            'preferencias' => $this->preferencias,
            'area_ocupacional' => $this->area_ocupacional,
            'tipo_cuidado' => $this->tipo_cuidado,
            'experiencia' => $this->experiencia,
            'certificaciones' => $this->certificaciones,
            'descripcion_general_servicio' => $this->descripcion_general_servicio,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
