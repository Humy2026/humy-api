<?php

namespace App\Http\Controllers;

use App\Http\Requests\SearchCarersRequest;
use App\Http\Resources\PublicCarerResource;
use App\Models\Profile;
use App\UserRole;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class PublicCarerController extends Controller
{
    private function visibleCarers(): Builder
    {
        return Profile::query()
            ->select(['id', 'user_id', 'ciudad', 'idiomas', 'descripcion_personal', 'area_ocupacional', 'experiencia', 'descripcion_general_servicio'])
            ->whereHas('user', fn (Builder $query) => $query->where('role', UserRole::Carer->value))
            ->whereHas('services', fn (Builder $query) => $query->where('estado', 'activo'))
            ->with([
                'user:id,name',
                'services' => fn ($query) => $query->where('estado', 'activo')->orderBy('id'),
                'availabilitySlots' => fn ($query) => $query->orderBy('dia_semana')->orderBy('hora_inicio')->orderBy('id'),
            ]);
    }

    public function index(SearchCarersRequest $request): AnonymousResourceCollection
    {
        $filters = $request->validated();
        $query = $this->visibleCarers();
        if (isset($filters['ciudad'])) {
            $query->where('ciudad', $filters['ciudad']);
        }
        $query->whereHas('services', function (Builder $query) use ($filters): void {
            $query->where('estado', 'activo');
            if (isset($filters['tipo'])) {
                $query->where('tipo', $filters['tipo']);
            }
            $price = 'CASE WHEN oferta_activa = 1 AND precio_oferta IS NOT NULL THEN precio_oferta ELSE precio_hora END';
            if (isset($filters['precio_min'])) {
                $query->whereRaw($price.' >= ?', [$filters['precio_min']]);
            }
            if (isset($filters['precio_max'])) {
                $query->whereRaw($price.' <= ?', [$filters['precio_max']]);
            }
        });
        if (isset($filters['dia_semana'])) {
            $query->whereHas('availabilitySlots', fn (Builder $query) => $query->where('dia_semana', $filters['dia_semana']));
        }

        return PublicCarerResource::collection($query->orderBy('id')->paginate($filters['per_page'] ?? 15)->appends($filters));
    }

    public function show(string $carer): PublicCarerResource
    {
        return new PublicCarerResource($this->visibleCarers()->findOrFail($carer));
    }
}
