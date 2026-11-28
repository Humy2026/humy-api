<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['dia_semana', 'hora_inicio', 'hora_fin', 'duracion_minima_minutos', 'aviso_previo_horas', 'observaciones'])]
class AvailabilitySlot extends Model
{
    protected function casts(): array
    {
        return ['dia_semana' => 'integer', 'duracion_minima_minutos' => 'integer', 'aviso_previo_horas' => 'integer'];
    }

    /** @return BelongsTo<Profile, $this> */
    public function profile(): BelongsTo
    {
        return $this->belongsTo(Profile::class);
    }
}
