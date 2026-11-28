<?php

namespace App\Http\Controllers;

use App\Http\Requests\AddressRequest;
use App\Http\Resources\AddressResource;
use App\Models\Profile;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AddressController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        return AddressResource::collection($request->user()->profile()->firstOrFail()->addresses()->orderBy('id')->get());
    }

    public function show(Request $request, string $address): AddressResource
    {
        return new AddressResource($request->user()->profile()->firstOrFail()->addresses()->findOrFail($address));
    }

    public function store(AddressRequest $request): JsonResponse
    {
        $address = DB::transaction(function () use ($request) {
            $profile = $this->lockedProfile($request);
            $data = $request->validated();
            $data['is_default'] = ! $profile->addresses()->exists() || (bool) ($data['is_default'] ?? false);
            if ($data['is_default']) {
                $profile->addresses()->where('is_default', true)->update(['is_default' => false]);
            }

            return $profile->addresses()->create($data)->refresh();
        });

        return (new AddressResource($address))->response()->setStatusCode(201);
    }

    public function update(AddressRequest $request, string $address): AddressResource
    {
        $address = DB::transaction(function () use ($request, $address) {
            $profile = $this->lockedProfile($request);
            $record = $profile->addresses()->findOrFail($address);
            $data = $request->validated();
            if ($record->is_default && array_key_exists('is_default', $data) && ! (bool) $data['is_default']) {
                throw ValidationException::withMessages(['is_default' => 'Marca otra dirección como principal antes de cambiar esta.']);
            }
            if ((bool) ($data['is_default'] ?? false)) {
                $profile->addresses()->whereKeyNot($record->id)->where('is_default', true)->update(['is_default' => false]);
            }
            $record->fill($data)->save();

            return $record->refresh();
        });

        return new AddressResource($address);
    }

    public function destroy(Request $request, string $address): Response
    {
        DB::transaction(function () use ($request, $address) {
            $profile = $this->lockedProfile($request);
            $record = $profile->addresses()->findOrFail($address);
            $wasDefault = $record->is_default;
            $record->delete();
            if ($wasDefault) {
                $profile->addresses()->orderBy('id')->first()?->update(['is_default' => true]);
            }
        });

        return response()->noContent();
    }

    private function lockedProfile(Request $request): Profile
    {
        return User::query()->lockForUpdate()->findOrFail($request->user()->id)->profile()->firstOrFail();
    }
}
