<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CareRecipientResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'nombre' => $this->nombre,
            'tipo_cuidado' => $this->tipo_cuidado,
            'rol' => $this->rol,
            'especificacion' => $this->especificacion,
            'edad' => $this->edad,
            'movilidad' => $this->movilidad,
            'medicacion' => $this->medicacion,
            'alergias' => $this->alergias,
            'diagnostico' => $this->diagnostico,
            'contacto_emergencia' => $this->contacto_emergencia,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
