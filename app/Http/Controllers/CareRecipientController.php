<?php

namespace App\Http\Controllers;

use App\Http\Requests\CareRecipientRequest;
use App\Http\Resources\CareRecipientResource;
use App\Models\Profile;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

class CareRecipientController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        return CareRecipientResource::collection($request->user()->profile()->firstOrFail()->careRecipients()->orderBy('id')->get());
    }

    public function show(Request $request, string $careRecipient): CareRecipientResource
    {
        return new CareRecipientResource($request->user()->profile()->firstOrFail()->careRecipients()->findOrFail($careRecipient));
    }

    public function store(CareRecipientRequest $request): JsonResponse
    {
        $recipient = DB::transaction(function () use ($request) {
            return $this->lockedProfile($request)->careRecipients()->create($request->validated())->refresh();
        });

        return (new CareRecipientResource($recipient))->response()->setStatusCode(201);
    }

    public function update(CareRecipientRequest $request, string $careRecipient): CareRecipientResource
    {
        $recipient = DB::transaction(function () use ($request, $careRecipient) {
            $record = $this->lockedProfile($request)->careRecipients()->findOrFail($careRecipient);
            $record->fill($request->validated())->save();

            return $record->refresh();
        });

        return new CareRecipientResource($recipient);
    }

    public function destroy(Request $request, string $careRecipient): Response
    {
        DB::transaction(function () use ($request, $careRecipient) {
            $this->lockedProfile($request)->careRecipients()->findOrFail($careRecipient)->delete();
        });

        return response()->noContent();
    }

    private function lockedProfile(Request $request): Profile
    {
        return User::query()->lockForUpdate()->findOrFail($request->user()->id)->profile()->firstOrFail();
    }
}
