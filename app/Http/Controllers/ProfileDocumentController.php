<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreProfileDocumentRequest;
use App\Http\Resources\ProfileDocumentResource;
use App\Models\Profile;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class ProfileDocumentController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        return ProfileDocumentResource::collection($request->user()->profile()->firstOrFail()->documents()->orderBy('id')->get());
    }

    public function show(Request $request, string $document): ProfileDocumentResource
    {
        return new ProfileDocumentResource($request->user()->profile()->firstOrFail()->documents()->findOrFail($document));
    }

    public function store(StoreProfileDocumentRequest $request): JsonResponse
    {
        $path = null;
        try {
            $document = DB::transaction(function () use ($request, &$path) {
                $profile = $this->lockedProfile($request);
                $tipo = $request->validated('tipo');
                if ($profile->documents()->count() >= 20) {
                    throw ValidationException::withMessages(['archivo' => 'El perfil admite hasta 20 documentos.']);
                }
                if ($tipo !== 'certificado' && $profile->documents()->where('tipo', $tipo)->exists()) {
                    throw ValidationException::withMessages(['tipo' => 'Elimina el documento anterior antes de subir otro de este tipo.']);
                }
                $file = $request->file('archivo');
                $path = $file->store('profiles/'.$profile->id, 'documents');
                abort_unless(is_string($path) && $path !== '', 503, 'No se pudo guardar el documento.');
                $document = $profile->documents()->make();
                $document->tipo = $tipo;
                $document->path = $path;
                $document->mime_type = $file->getMimeType();
                $document->size = $file->getSize();
                $document->save();

                return $document->refresh();
            });
        } catch (Throwable $exception) {
            if (is_string($path) && $path !== '') {
                try {
                    Storage::disk('documents')->delete($path);
                } catch (Throwable $cleanupException) {
                    report($cleanupException);
                }
            }
            throw $exception;
        }

        return (new ProfileDocumentResource($document))->response()->setStatusCode(201);
    }

    public function download(Request $request, string $document): StreamedResponse
    {
        $record = $request->user()->profile()->firstOrFail()->documents()->findOrFail($document);
        $disk = Storage::disk('documents');
        abort_unless($disk->exists($record->path), 404);
        $extension = match ($record->mime_type) {
            'application/pdf' => 'pdf',
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
        };

        return $disk->download($record->path, 'documento-'.$record->id.'.'.$extension, [
            'Content-Type' => $record->mime_type,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function destroy(Request $request, string $document): Response
    {
        DB::transaction(function () use ($request, $document): void {
            $this->lockedProfile($request)->documents()->findOrFail($document)->delete();
        });

        return response()->noContent();
    }

    private function lockedProfile(Request $request): Profile
    {
        return User::query()->lockForUpdate()->findOrFail($request->user()->id)->profile()->firstOrFail();
    }
}
