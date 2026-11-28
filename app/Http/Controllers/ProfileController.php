<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateProfileRequest;
use App\Http\Resources\ProfileResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ProfileController extends Controller
{
    public function show(Request $request): ProfileResource
    {
        return new ProfileResource($request->user()->profile()->firstOrFail());
    }

    public function update(UpdateProfileRequest $request): JsonResponse
    {
        $profile = DB::transaction(function () use ($request) {
            $user = User::query()->lockForUpdate()->findOrFail($request->user()->id);

            return $user->profile()->updateOrCreate([], $request->safe()->except(['id', 'user_id', 'role']));
        });

        return (new ProfileResource($profile))->response()
            ->setStatusCode($profile->wasRecentlyCreated ? 201 : 200);
    }
}
