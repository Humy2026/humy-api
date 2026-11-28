<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['tipo', 'precio_hora', 'precio_oferta', 'oferta_activa', 'descripcion', 'estado'])]
class CarerService extends Model
{
    protected function casts(): array
    {
        return ['precio_hora' => 'decimal:2', 'precio_oferta' => 'decimal:2', 'oferta_activa' => 'boolean'];
    }

    /** @return BelongsTo<Profile, $this> */
    public function profile(): BelongsTo
    {
        return $this->belongsTo(Profile::class);
    }
}
