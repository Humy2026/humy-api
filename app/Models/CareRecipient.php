<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['nombre', 'tipo_cuidado', 'rol', 'especificacion', 'edad', 'movilidad', 'medicacion', 'alergias', 'diagnostico', 'contacto_emergencia'])]
class CareRecipient extends Model
{
    protected function casts(): array
    {
        return ['edad' => 'integer'];
    }

    /** @return BelongsTo<Profile, $this> */
    public function profile(): BelongsTo
    {
        return $this->belongsTo(Profile::class);
    }
}
