<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'dni', 'fecha_nacimiento', 'direccion', 'ciudad', 'codigo_postal',
    'idiomas', 'descripcion_personal', 'preferencias', 'area_ocupacional',
    'tipo_cuidado', 'experiencia', 'certificaciones', 'descripcion_general_servicio',
])]
class Profile extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['fecha_nacimiento' => 'date'];
    }

    /** @return HasMany<Address, $this> */
    public function addresses(): HasMany
    {
        return $this->hasMany(Address::class);
    }

    /** @return HasMany<CareRecipient, $this> */
    public function careRecipients(): HasMany
    {
        return $this->hasMany(CareRecipient::class);
    }

    /** @return HasMany<CarerService, $this> */
    public function services(): HasMany
    {
        return $this->hasMany(CarerService::class);
    }

    /** @return HasMany<AvailabilitySlot, $this> */
    public function availabilitySlots(): HasMany
    {
        return $this->hasMany(AvailabilitySlot::class);
    }

    /** @return HasMany<ProfileDocument, $this> */
    public function documents(): HasMany
    {
        return $this->hasMany(ProfileDocument::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
