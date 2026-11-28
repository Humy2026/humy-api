<?php

namespace App\Http\Controllers;

use App\Http\Requests\CarerServiceRequest;
use App\Http\Resources\CarerServiceResource;
use App\Models\CarerService;
use App\Models\Profile;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CarerServiceController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        return CarerServiceResource::collection($request->user()->profile()->firstOrFail()->services()->orderBy('id')->get());
    }

    public function toggle(Request $request): JsonResponse
    {
        $result = DB::transaction(function () use ($request): array {
            $profile = $this->lockedProfile($request);
            $services = $profile->services()->lockForUpdate()->get();
            $active = $services->where('estado', 'activo');
            if ($active->isNotEmpty()) {
                $profile->services()->whereIn('id', $active->modelKeys())->update(['estado' => 'inactivo']);
                $count = $active->count();
                $message = $count === 1 ? 'Se desactivó 1 servicio del perfil.' : "Se desactivaron {$count} servicios del perfil.";
            } else {
                $eligible = $services->filter(fn (CarerService $service): bool => filled($service->descripcion) && $service->precio_hora !== null);
                if ($eligible->isEmpty()) {
                    throw ValidationException::withMessages(['services' => 'No hay servicios completos para activar. Agrega precio y detalles primero.']);
                }
                $profile->services()->whereIn('id', $eligible->modelKeys())->update(['estado' => 'activo']);
                $count = $eligible->count();
                $message = $count === 1 ? 'Se activó 1 servicio correctamente.' : "Se activaron {$count} servicios correctamente.";
            }

            return ['message' => $message, 'services' => $profile->services()->orderBy('id')->get()];
        }, 3);

        return response()->json(['message' => $result['message'], 'data' => CarerServiceResource::collection($result['services'])]);
    }

    public function show(Request $request, string $service): CarerServiceResource
    {
        return new CarerServiceResource($request->user()->profile()->firstOrFail()->services()->findOrFail($service));
    }

    public function store(CarerServiceRequest $request): JsonResponse
    {
        return (new CarerServiceResource($this->persist($request)))->response()->setStatusCode(201);
    }

    public function update(CarerServiceRequest $request, string $service): CarerServiceResource
    {
        return new CarerServiceResource($this->persist($request, $service));
    }

    public function destroy(Request $request, string $service): Response
    {
        DB::transaction(function () use ($request, $service) {
            $this->lockedProfile($request)->services()->findOrFail($service)->delete();
        });

        return response()->noContent();
    }

    private function persist(CarerServiceRequest $request, ?string $id = null): CarerService
    {
        return DB::transaction(function () use ($request, $id) {
            $profile = $this->lockedProfile($request);
            $record = $id === null ? $profile->services()->make(['oferta_activa' => false, 'estado' => 'inactivo']) : $profile->services()->findOrFail($id);
            $record->fill($request->validated());
            $this->validateState($profile, $record);
            $record->save();

            return $record->refresh();
        });
    }

    private function validateState(Profile $profile, CarerService $record): void
    {

        if ($profile->services()->where('tipo', $record->tipo)->when($record->exists, fn ($query) => $query->where('id', '!=', $record->id))->exists()) {
            throw ValidationException::withMessages(['tipo' => 'Ya existe un servicio para esta categoría.']);
        }
        if ($record->oferta_activa && $record->precio_oferta === null) {
            throw ValidationException::withMessages(['precio_oferta' => 'Una oferta activa requiere un precio de oferta.']);
        }
        if ($record->precio_oferta !== null && (float) $record->precio_oferta > (float) $record->precio_hora) {
            throw ValidationException::withMessages(['precio_oferta' => 'El precio de oferta no puede superar el precio por hora.']);
        }
    }

    private function lockedProfile(Request $request): Profile
    {
        return User::query()->lockForUpdate()->findOrFail($request->user()->id)->profile()->firstOrFail();
    }
}
