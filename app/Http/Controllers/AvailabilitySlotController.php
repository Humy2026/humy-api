<?php

namespace App\Http\Controllers;

use App\Http\Requests\AvailabilitySlotRequest;
use App\Http\Resources\AvailabilitySlotResource;
use App\Models\AvailabilitySlot;
use App\Models\Profile;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AvailabilitySlotController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        return AvailabilitySlotResource::collection($request->user()->profile()->firstOrFail()->availabilitySlots()->orderBy('dia_semana')->orderBy('hora_inicio')->orderBy('id')->get());
    }

    public function show(Request $request, string $availabilitySlot): AvailabilitySlotResource
    {
        return new AvailabilitySlotResource($request->user()->profile()->firstOrFail()->availabilitySlots()->findOrFail($availabilitySlot));
    }

    public function store(AvailabilitySlotRequest $request): JsonResponse
    {
        return (new AvailabilitySlotResource($this->persist($request)))->response()->setStatusCode(201);
    }

    public function update(AvailabilitySlotRequest $request, string $availabilitySlot): AvailabilitySlotResource
    {
        return new AvailabilitySlotResource($this->persist($request, $availabilitySlot));
    }

    public function destroy(Request $request, string $availabilitySlot): Response
    {
        DB::transaction(function () use ($request, $availabilitySlot) {
            $this->lockedProfile($request)->availabilitySlots()->findOrFail($availabilitySlot)->delete();
        });

        return response()->noContent();
    }

    private function persist(AvailabilitySlotRequest $request, ?string $id = null): AvailabilitySlot
    {
        return DB::transaction(function () use ($request, $id) {
            $profile = $this->lockedProfile($request);
            $record = $id === null ? $profile->availabilitySlots()->make(['duracion_minima_minutos' => 60, 'aviso_previo_horas' => 0]) : $profile->availabilitySlots()->findOrFail($id);
            $record->fill($request->validated());
            $this->validateState($profile, $record);
            $record->save();

            return $record->refresh();
        });
    }

    private function validateState(Profile $profile, AvailabilitySlot $record): void
    {

        $start = substr($record->hora_inicio, 0, 5);
        $end = substr($record->hora_fin, 0, 5);
        if ($end <= $start) {
            throw ValidationException::withMessages(['hora_fin' => 'La hora final debe ser posterior a la inicial dentro del mismo día.']);
        }
        $minutes = fn (string $time): int => ((int) substr($time, 0, 2)) * 60 + (int) substr($time, 3, 2);
        if ($record->duracion_minima_minutos > $minutes($end) - $minutes($start)) {
            throw ValidationException::withMessages(['duracion_minima_minutos' => 'La duración mínima no puede superar la duración del bloque.']);
        }
        if ($profile->availabilitySlots()->where('dia_semana', $record->dia_semana)
            ->where('hora_inicio', '<', $end.':00')->where('hora_fin', '>', $start.':00')
            ->when($record->exists, fn ($query) => $query->where('id', '!=', $record->id))->exists()) {
            throw ValidationException::withMessages(['hora_inicio' => 'El bloque se solapa con otra disponibilidad del mismo día.']);
        }
    }

    private function lockedProfile(Request $request): Profile
    {
        return User::query()->lockForUpdate()->findOrFail($request->user()->id)->profile()->firstOrFail();
    }
}
