<?php

use App\Models\ProfileDocument;
use App\Models\User;
use App\UserRole;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

function documentCarer(UserRole $role = UserRole::Carer): User
{
    $user = User::factory()->create();
    $user->role = $role;
    $user->save();
    $user->profile()->create([]);

    return $user;
}

function storedDocument(User $user, string $type = 'certificado'): ProfileDocument
{
    $path = 'profiles/'.$user->profile->id.'/'.fake()->uuid().'.pdf';
    Storage::disk('documents')->put($path, '%PDF-1.4 prueba privada');
    $document = $user->profile->documents()->make();
    $document->tipo = $type;
    $document->path = $path;
    $document->mime_type = 'application/pdf';
    $document->size = 24;
    $document->save();

    return $document;
}

it('supports private uploads metadata downloads and deletion for sessions and tokens', function (string $authentication, string $type) {
    Storage::fake('documents');
    Storage::fake('public');
    $user = documentCarer();
    if ($authentication === 'token') {
        $this->withToken($user->createToken('phone')->plainTextToken);
    } else {
        $this->withHeader('Origin', 'http://localhost:5173')->actingAs($user, 'web');
    }
    $url = '/api/v1/profile/documents';
    $this->getJson($url)->assertExactJson(['data' => []]);
    $id = $this->postJson($url, ['tipo' => $type, 'archivo' => UploadedFile::fake()->image('documento.png')])
        ->assertCreated()->assertJsonPath('data.tipo', $type)->assertJsonPath('data.mime_type', 'image/png')
        ->assertJsonMissingPath('data.path')->assertJsonMissingPath('data.profile_id')->assertJsonMissingPath('data.disk')->json('data.id');
    $document = $user->profile->documents()->findOrFail($id);
    Storage::disk('documents')->assertExists($document->path);
    Storage::disk('public')->assertDirectoryEmpty('/');
    $this->assertDatabaseHas('profile_documents', ['id' => $id, 'profile_id' => $user->profile->id]);
    $this->getJson("$url/$id")->assertOk()->assertJsonPath('data.id', $id);
    $this->getJson($url)->assertJsonCount(1, 'data');
    $download = $this->get("$url/$id/download")->assertOk()->assertDownload('documento-'.$id.'.png')
        ->assertHeader('X-Content-Type-Options', 'nosniff')->assertHeader('Content-Type', 'image/png');
    expect($download->headers->get('Cache-Control'))->toContain('private')->toContain('no-store');
    expect($download->streamedContent())->toBe(Storage::disk('documents')->get($document->path));
    $this->get('/storage/'.$document->path)->assertForbidden();
    $this->get('/storage/documents/'.$document->path)->assertForbidden();
    $this->deleteJson("$url/$id")->assertNoContent();
    $this->assertModelMissing($document);
    Storage::disk('documents')->assertMissing($document->path);
    $this->getJson("$url/$id/download")->assertNotFound();
})->with(['session', 'token'])->with(['dni_frontal', 'dni_trasera', 'certificado']);

it('accepts PDF and JPEG uploads after inspecting their content', function (string $format) {
    Storage::fake('documents');
    $file = $format === 'pdf'
        ? UploadedFile::fake()->createWithContent('certificado.pdf', "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF")
        : UploadedFile::fake()->image('certificado.jpg');
    $this->actingAs(documentCarer(), 'web')->postJson('/api/v1/profile/documents', ['tipo' => 'certificado', 'archivo' => $file])
        ->assertCreated()->assertJsonPath('data.mime_type', $format === 'pdf' ? 'application/pdf' : 'image/jpeg');
    $this->assertDatabaseCount('profile_documents', 1);
})->with(['pdf', 'jpeg']);

it('returns 401 on every document operation without authentication', function () {
    $url = '/api/v1/profile/documents';
    $this->getJson($url)->assertUnauthorized();
    $this->postJson($url, [])->assertUnauthorized();
    $this->getJson("$url/1")->assertUnauthorized();
    $this->getJson("$url/1/download")->assertUnauthorized();
    $this->deleteJson("$url/1")->assertUnauthorized();
});

it('returns 403 for other roles for every document operation', function (UserRole $role, string $authentication) {
    $user = documentCarer($role);
    if ($authentication === 'token') {
        $this->withToken($user->createToken('phone')->plainTextToken);
    } else {
        $this->actingAs($user, 'web');
    }
    $url = '/api/v1/profile/documents';
    $this->getJson($url)->assertForbidden();
    $this->postJson($url, [])->assertForbidden();
    $this->getJson("$url/1")->assertForbidden();
    $this->getJson("$url/1/download")->assertForbidden();
    $this->deleteJson("$url/1")->assertForbidden();
    $this->assertDatabaseCount('profile_documents', 0);
})->with([UserRole::Customer, UserRole::Admin])->with(['session', 'token']);

it('returns 404 and preserves files belonging to another owner', function (string $authentication) {
    Storage::fake('documents');
    $owner = documentCarer();
    $other = documentCarer();
    $record = storedDocument($other);
    if ($authentication === 'token') {
        $this->withToken($owner->createToken('phone')->plainTextToken);
    } else {
        $this->actingAs($owner, 'web');
    }
    $url = '/api/v1/profile/documents';
    $this->getJson($url.'?profile_id='.$other->profile->id)->assertExactJson(['data' => []]);
    $this->getJson("$url/{$record->id}")->assertNotFound();
    $this->getJson("$url/{$record->id}/download")->assertNotFound();
    $this->deleteJson("$url/{$record->id}")->assertNotFound();
    $this->assertModelExists($record);
    Storage::disk('documents')->assertExists($record->path);
})->with(['session', 'token']);

it('requires an existing profile without storing a file', function () {
    Storage::fake('documents');
    $user = User::factory()->create();
    $user->role = UserRole::Carer;
    $user->save();
    $this->actingAs($user, 'web');
    $url = '/api/v1/profile/documents';
    $this->getJson($url)->assertNotFound();
    $this->postJson($url, ['tipo' => 'certificado', 'archivo' => UploadedFile::fake()->image('a.png')])->assertNotFound();
    $this->getJson("$url/1")->assertNotFound();
    $this->getJson("$url/1/download")->assertNotFound();
    $this->deleteJson("$url/1")->assertNotFound();
    $this->assertDatabaseCount('profiles', 0);
    Storage::disk('documents')->assertDirectoryEmpty('/');
});

it('rejects client controlled ownership storage and metadata fields even when null', function (string $field) {
    Storage::fake('documents');
    $this->actingAs(documentCarer(), 'web')->postJson('/api/v1/profile/documents', [
        'tipo' => 'certificado', 'archivo' => UploadedFile::fake()->image('a.png'), $field => null,
    ])->assertUnprocessable()->assertJsonValidationErrors($field);
    $this->assertDatabaseCount('profile_documents', 0);
    Storage::disk('documents')->assertDirectoryEmpty('/');
})->with(['id', 'user_id', 'profile_id', 'perfil_id', 'role', 'path', 'disk', 'mime_type', 'size', 'original_name']);

it('rejects invalid or disguised files and excessive sizes with 422', function (string $case) {
    Storage::fake('documents');
    $source = UploadedFile::fake()->createWithContent('archivo.pdf', '<?php echo 1;');
    $file = match ($case) {
        'text' => UploadedFile::fake()->createWithContent('archivo.txt', 'texto'),
        'disguised' => new UploadedFile($source->getPathname(), 'archivo.pdf', null, null, true),
        'html' => UploadedFile::fake()->createWithContent('archivo.html', '<html><script>alert(1)</script></html>'),
        'extension' => UploadedFile::fake()->image('archivo.png.php'),
        'large' => UploadedFile::fake()->image('archivo.png')->size(5121),
        'path string' => '../../etc/passwd',
        'missing' => null,
    };
    $this->actingAs(documentCarer(), 'web')->postJson('/api/v1/profile/documents', ['tipo' => 'certificado', 'archivo' => $file])
        ->assertUnprocessable()->assertJsonValidationErrors('archivo');
    $this->assertDatabaseCount('profile_documents', 0);
    Storage::disk('documents')->assertDirectoryEmpty('/');
})->with(['text', 'disguised', 'html', 'extension', 'large', 'path string', 'missing']);

it('rejects invalid document categories with 422', function () {
    Storage::fake('documents');
    $this->actingAs(documentCarer(), 'web')->postJson('/api/v1/profile/documents', ['tipo' => 'otro', 'archivo' => UploadedFile::fake()->image('a.png')])
        ->assertUnprocessable()->assertJsonValidationErrors('tipo');
    $this->assertDatabaseCount('profile_documents', 0);
});

it('requires removal before replacing an identity side and permits multiple certificates', function () {
    Storage::fake('documents');
    $user = documentCarer();
    $front = storedDocument($user, 'dni_frontal');
    $this->actingAs($user, 'web');
    $url = '/api/v1/profile/documents';
    $this->postJson($url, ['tipo' => 'dni_frontal', 'archivo' => UploadedFile::fake()->image('a.png')])->assertUnprocessable()->assertJsonValidationErrors('tipo');
    $this->postJson($url, ['tipo' => 'certificado', 'archivo' => UploadedFile::fake()->image('b.png')])->assertCreated();
    $this->postJson($url, ['tipo' => 'certificado', 'archivo' => UploadedFile::fake()->image('c.png')])->assertCreated();
    $this->deleteJson("$url/{$front->id}")->assertNoContent();
    $this->postJson($url, ['tipo' => 'dni_frontal', 'archivo' => UploadedFile::fake()->image('d.png')])->assertCreated();
    $this->assertDatabaseCount('profile_documents', 3);
});

it('caps each profile at 20 documents', function () {
    Storage::fake('documents');
    $user = documentCarer();
    for ($i = 0; $i < 20; $i++) {
        storedDocument($user);
    }
    $this->actingAs($user, 'web')->postJson('/api/v1/profile/documents', ['tipo' => 'certificado', 'archivo' => UploadedFile::fake()->image('a.png')])
        ->assertUnprocessable()->assertJsonValidationErrors('archivo');
    $this->assertDatabaseCount('profile_documents', 20);
    expect(Storage::disk('documents')->allFiles())->toHaveCount(20);
});

it('returns 404 when a document file is missing', function () {
    Storage::fake('documents');
    $user = documentCarer();
    $record = storedDocument($user);
    Storage::disk('documents')->delete($record->path);
    $this->actingAs($user, 'web')->getJson('/api/v1/profile/documents/'.$record->id.'/download')->assertNotFound();
});

it('removes an uploaded file when its database insert fails', function () {
    Storage::fake('documents');
    $user = documentCarer();
    ProfileDocument::creating(function (): void {
        throw new RuntimeException('Simulated database failure');
    });
    try {
        $this->actingAs($user, 'web')->postJson('/api/v1/profile/documents', ['tipo' => 'certificado', 'archivo' => UploadedFile::fake()->image('a.png')])->assertStatus(500);
        Storage::disk('documents')->assertDirectoryEmpty('profiles/'.$user->profile->id);
        $this->assertDatabaseCount('profile_documents', 0);
    } finally {
        ProfileDocument::clearBootedModels();
        ProfileDocument::flushEventListeners();
    }
});

it('keeps the file and metadata when a document deletion transaction is rolled back', function () {
    Storage::fake('documents');
    $record = storedDocument(documentCarer());
    DB::beginTransaction();
    $record->delete();
    DB::rollBack();
    $this->assertModelExists($record);
    Storage::disk('documents')->assertExists($record->path);
});

it('prunes old orphan files after cascade deletion but retains referenced files and fresh uploads', function (string $parent) {
    Storage::fake('documents');
    $this->freezeTime();
    $user = documentCarer();
    $record = storedDocument($user);
    $retained = storedDocument(documentCarer());
    $disk = Storage::disk('documents');
    touch($disk->path($record->path), now()->subDays(2)->timestamp);
    touch($disk->path($retained->path), now()->subDays(2)->timestamp);
    $disk->put('profiles/fresh.pdf', 'currently uploading');
    ($parent === 'user' ? $user : $user->profile)->delete();
    $this->assertModelMissing($record);
    $this->artisan('documents:prune')->expectsOutput('Archivos eliminados: 1')->assertSuccessful();
    $disk->assertMissing($record->path);
    $disk->assertExists($retained->path);
    $disk->assertExists('profiles/fresh.pdf');
})->with(['user', 'profile']);

it('returns 503 without metadata when storage refuses an upload', function () {
    $user = documentCarer();
    $filesystem = Mockery::mock(FilesystemAdapter::class);
    $filesystem->shouldReceive('putFileAs')->once()->andReturn(false);
    Storage::shouldReceive('disk')->with('documents')->andReturn($filesystem);
    $this->actingAs($user, 'web')->postJson('/api/v1/profile/documents', [
        'tipo' => 'certificado', 'archivo' => UploadedFile::fake()->image('a.png'),
    ])->assertStatus(503);
    $this->assertDatabaseCount('profile_documents', 0);
});

it('retries a failed physical deletion through orphan cleanup after removing download access', function () {
    $disk = Storage::fake('documents');
    $manager = Storage::getFacadeRoot();
    $this->freezeTime();
    $user = documentCarer();
    $document = storedDocument($user);
    touch($disk->path($document->path), now()->subDays(2)->timestamp);
    $filesystem = Mockery::mock(FilesystemAdapter::class);
    $filesystem->shouldReceive('delete')->once()->with($document->path)->andThrow(new RuntimeException('Simulated disk failure'));
    Storage::shouldReceive('disk')->with('documents')->andReturn($filesystem);
    try {
        $this->actingAs($user, 'web')->deleteJson('/api/v1/profile/documents/'.$document->id)->assertNoContent();
        $this->assertModelMissing($document);
        $disk->assertExists($document->path);
        $this->getJson('/api/v1/profile/documents/'.$document->id.'/download')->assertNotFound();
    } finally {
        Storage::swap($manager);
    }
    $this->artisan('documents:prune')->expectsOutput('Archivos eliminados: 1')->assertSuccessful();
    $disk->assertMissing($document->path);
});
