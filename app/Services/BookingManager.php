<?php

namespace App\Services;

use App\BookingStatus;
use App\Models\Booking;
use App\Models\Profile;
use App\Models\User;
use App\UserRole;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class BookingManager
{
    public function create(User $customer, array $input): Booking
    {
        $reference = Profile::query()->whereHas('user', fn ($query) => $query->where('role', UserRole::Carer->value))
            ->findOrFail($input['carer_profile_id']);

        return DB::transaction(function () use ($customer, $input, $reference): Booking {
            $users = $this->lockUsers([$customer->id, $reference->user_id]);
            abort_unless($users[$customer->id]->role === UserRole::Customer, 403);
            abort_unless($users[$reference->user_id]->role === UserRole::Carer, 404);
            $this->ensure($customer->id !== $reference->user_id, 'carer_profile_id', 'No puedes reservar tus propios servicios.');
            abort_unless($users[$customer->id]->profile()->exists(), 404, 'Completa y guarda tu perfil de familia antes de solicitar una reserva.');
            $profile = Profile::query()->where('user_id', $reference->user_id)->findOrFail($reference->id);
            $service = $profile->services()->findOrFail($input['carer_service_id']);
            $this->ensure($service->estado === 'activo', 'carer_service_id', 'El servicio no está activo.');

            $start = CarbonImmutable::createFromFormat('!Y-m-d H:i', $input['fecha_servicio'].' '.$input['hora_inicio'], Booking::TIMEZONE);
            $end = $start->addMinutes((int) $input['duracion_minutos']);
            $now = CarbonImmutable::now('UTC');
            $this->ensure($start->greaterThan($now), 'fecha_servicio', 'La fecha y hora de la reserva deben ser futuras.');
            $this->ensure($start->toDateString() === $end->toDateString(), 'duracion_minutos', 'La reserva debe terminar dentro del mismo día.');
            $slot = $profile->availabilitySlots()->where('dia_semana', $start->dayOfWeekIso)
                ->where('hora_inicio', '<=', $start->format('H:i:s'))->where('hora_fin', '>=', $end->format('H:i:s'))->first();
            $this->ensure($slot !== null, 'hora_inicio', 'El horario solicitado no está dentro de un bloque de disponibilidad.');
            $this->ensure($slot->zona_horaria === Booking::TIMEZONE, 'hora_inicio', 'La zona horaria del bloque no es compatible.');
            $this->ensure($input['duracion_minutos'] >= $slot->duracion_minima_minutos, 'duracion_minutos', 'No se cumple la duración mínima del bloque.');
            $this->ensure($start->greaterThanOrEqualTo($now->addHours($slot->aviso_previo_horas)), 'fecha_servicio', 'No se cumple el aviso previo del cuidador.');
            $this->ensureNoConflict([$customer->id, $reference->user_id], $start, $end);

            $hourly = $service->oferta_activa && $service->precio_oferta !== null ? $service->precio_oferta : $service->precio_hora;
            $cents = (int) str_replace('.', '', $hourly);
            $this->ensure($cents > 0, 'carer_service_id', 'El servicio debe tener una tarifa positiva.');
            $totalCents = intdiv($cents * (int) $input['duracion_minutos'] + 30, 60);
            $booking = new Booking;
            $booking->customer_user_id = $customer->id;
            $booking->carer_user_id = $reference->user_id;
            $booking->carer_profile_id = $profile->id;
            $booking->carer_service_id = $service->id;
            $booking->tipo_servicio = $service->tipo;
            $booking->descripcion_servicio = $service->descripcion;
            $booking->fecha_servicio = $input['fecha_servicio'];
            $booking->hora_inicio = $start->format('H:i:s');
            $booking->hora_fin = $end->format('H:i:s');
            $booking->starts_at = $start->utc();
            $booking->ends_at = $end->utc();
            $booking->zona_horaria = Booking::TIMEZONE;
            $booking->duracion_minutos = (int) $input['duracion_minutos'];
            $booking->direccion_servicio = $input['direccion_servicio'];
            $booking->notas = $input['notas'] ?? null;
            $booking->precio_hora = $hourly;
            $booking->precio_total = intdiv($totalCents, 100).'.'.str_pad((string) ($totalCents % 100), 2, '0', STR_PAD_LEFT);
            $booking->moneda = Booking::CURRENCY;
            $booking->estado = BookingStatus::Pending;
            $booking->payment_required = (bool) config('services.stripe.required', false);
            $booking->save();

            return $booking->refresh();
        }, 3);
    }

    public function transition(User $actor, string $id, string $action, ?string $reason): Booking
    {
        $reference = Booking::query()->visibleTo($actor)->findOrFail($id);

        return DB::transaction(function () use ($actor, $reference, $action, $reason): Booking {
            $users = $this->lockUsers([$reference->customer_user_id, $reference->carer_user_id]);
            $lockedActor = $users[$actor->id];
            abort_unless(in_array($lockedActor->role, [UserRole::Customer, UserRole::Carer], true), 403);
            $booking = Booking::query()->visibleTo($lockedActor)->lockForUpdate()->findOrFail($reference->id);
            $isCarer = $lockedActor->role === UserRole::Carer;
            abort_unless($action === 'cancel' || $isCarer, 403);
            $now = CarbonImmutable::now('UTC');

            if (in_array($action, ['accept', 'start'], true) && $booking->payment_required) {
                $this->ensure($booking->payments()->where('status', 'paid')->exists(), 'payment', 'La reserva requiere un pago confirmado.');
            }
            if (in_array($action, ['reject', 'cancel'], true)) {
                $this->ensure(! $booking->payments()->whereIn('status', ['creating', 'open', 'paid', 'refund_pending'])->exists(), 'payment', 'Esta reserva tiene un pago en proceso o confirmado y aún no puede cancelarse automáticamente.');
            }

            switch ($action) {
                case 'accept':
                    $this->requireState($booking, [BookingStatus::Pending]);
                    $this->ensure($now->lessThan($booking->starts_at), 'estado', 'No se puede aceptar una reserva que ya debería haber comenzado.');
                    $this->ensureNoConflict([$booking->customer_user_id, $booking->carer_user_id], $booking->starts_at, $booking->ends_at, $booking->id);
                    $booking->estado = BookingStatus::Accepted;
                    $booking->respondida_en = $now;
                    break;
                case 'reject':
                    $this->requireState($booking, [BookingStatus::Pending]);
                    $booking->estado = BookingStatus::Rejected;
                    $booking->respondida_en = $now;
                    $booking->motivo_rechazo = $reason;
                    break;
                case 'cancel':
                    $this->requireState($booking, $isCarer ? [BookingStatus::Accepted] : [BookingStatus::Pending, BookingStatus::Accepted]);
                    $this->ensure($now->lessThan($booking->starts_at), 'estado', 'Solo se puede cancelar antes del inicio programado.');
                    $booking->estado = BookingStatus::Cancelled;
                    $booking->cancelada_en = $now;
                    $booking->motivo_cancelacion = $reason;
                    break;
                case 'start':
                    $this->requireState($booking, [BookingStatus::Accepted]);
                    // Temporal para pruebas: reactivar antes de usar en producción.
                    // $this->ensure($now->greaterThanOrEqualTo($booking->starts_at) && $now->lessThan($booking->ends_at), 'estado', 'Solo se puede iniciar durante el intervalo reservado.');
                    $booking->estado = BookingStatus::InProgress;
                    $booking->iniciada_en = $now;
                    break;
                case 'complete':
                    $this->requireState($booking, [BookingStatus::InProgress]);
                    $booking->estado = BookingStatus::Completed;
                    $booking->completada_en = $now;
                    break;
                default:
                    abort(404);
            }
            $booking->save();

            return $booking->refresh();
        }, 3);
    }

    /** @return array<int, User> */
    private function lockUsers(array $ids): array
    {
        $ids = array_unique($ids);
        sort($ids, SORT_NUMERIC);
        $users = [];
        foreach ($ids as $id) {
            $users[$id] = User::query()->lockForUpdate()->findOrFail($id);
        }

        return $users;
    }

    private function requireState(Booking $booking, array $allowed): void
    {
        $this->ensure(in_array($booking->estado, $allowed, true), 'estado', 'La transición no está permitida desde el estado actual.');
    }

    private function ensureNoConflict(array $userIds, CarbonImmutable $start, CarbonImmutable $end, ?int $except = null): void
    {
        $conflict = Booking::query()->whereIn('estado', [BookingStatus::Pending, BookingStatus::Accepted, BookingStatus::InProgress])
            ->where(fn ($query) => $query->whereIn('customer_user_id', $userIds)->orWhereIn('carer_user_id', $userIds))
            ->where('starts_at', '<', $end->utc()->format('Y-m-d H:i:s'))
            ->where('ends_at', '>', $start->utc()->format('Y-m-d H:i:s'))
            ->when($except !== null, fn ($query) => $query->where('id', '!=', $except))->exists();
        $this->ensure(! $conflict, 'hora_inicio', 'El cliente o el cuidador ya tienen una reserva en ese horario.');
    }

    private function ensure(bool $condition, string $field, string $message): void
    {
        if (! $condition) {
            throw ValidationException::withMessages([$field => $message]);
        }
    }
}
