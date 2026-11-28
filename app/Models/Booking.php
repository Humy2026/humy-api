<?php

namespace App\Models;

use App\BookingStatus;
use App\UserRole;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Booking extends Model
{
    public const TIMEZONE = 'America/Bogota';

    public const CURRENCY = 'EUR';

    protected function casts(): array
    {
        return [
            'estado' => BookingStatus::class,
            'payment_required' => 'boolean',
            'fecha_servicio' => 'immutable_date',
            'starts_at' => 'immutable_datetime', 'ends_at' => 'immutable_datetime',
            'respondida_en' => 'immutable_datetime', 'cancelada_en' => 'immutable_datetime',
            'iniciada_en' => 'immutable_datetime', 'completada_en' => 'immutable_datetime',
            'duracion_minutos' => 'integer', 'precio_hora' => 'decimal:2', 'precio_total' => 'decimal:2',
        ];
    }

    public function payments(): HasMany
    {
        return $this->hasMany(BookingPayment::class);
    }

    public function scopeVisibleTo(Builder $query, User $user): void
    {
        $query->where($user->role === UserRole::Customer ? 'customer_user_id' : 'carer_user_id', $user->id);
    }

    /** @return BelongsTo<User, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function carer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'carer_user_id');
    }

    /** @return BelongsTo<CarerService, $this> */
    public function service(): BelongsTo
    {
        return $this->belongsTo(CarerService::class, 'carer_service_id');
    }

    /** @return BelongsTo<Profile, $this> */
    public function carerProfile(): BelongsTo
    {
        return $this->belongsTo(Profile::class, 'carer_profile_id');
    }
}
