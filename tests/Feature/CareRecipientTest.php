<?php

use App\Models\User;
use App\UserRole;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function careRecipientUser(UserRole $role = UserRole::Customer): User
{
    $user = User::factory()->create();
    $user->role = $role;
    $user->save();
    $user->profile()->create([]);

    return $user;
}

it('supports private beneficiary CRUD for both roles and authentication methods', function (UserRole $role, string $authentication) {
    $user = careRecipientUser($role);
    if ($authentication === 'token') {
        $this->withToken($user->createToken('phone')->plainTextToken);
    } else {
        $this->withHeader('Origin', 'http://localhost:5173')->actingAs($user, 'web');
    }
    $url = '/api/v1/profile/care-recipients';
    $this->getJson($url)->assertOk()->assertExactJson(['data' => []]);
    $id = $this->postJson($url, [
        'nombre' => 'Ana', 'tipo_cuidado' => 'adultos_mayores', 'edad' => 80,
        'rol' => 'Madre', 'movilidad' => 'Asistencia', 'medicacion' => 'Indicaciones privadas',
        'alergias' => 'Polen', 'diagnostico' => 'Información privada',
        'contacto_emergencia' => 'Familiar: 3001234567', 'especificacion' => 'Cuidado en casa',
    ])->assertCreated()->assertJsonPath('data.edad', 80)
        ->assertJsonMissingPath('data.profile_id')->assertJsonMissingPath('data.user')
        ->assertJsonMissingPath('data.profile')->json('data.id');
    $this->getJson("$url/$id")->assertOk()->assertJsonPath('data.nombre', 'Ana');
    $this->patchJson("$url/$id", ['medicacion' => null, 'nombre' => 'Ana María'])
        ->assertOk()->assertJsonPath('data.medicacion', null)->assertJsonPath('data.edad', 80)
        ->assertJsonPath('data.alergias', 'Polen')->assertJsonPath('data.tipo_cuidado', 'adultos_mayores');
    $this->getJson($url)->assertJsonCount(1, 'data')->assertJsonPath('data.0.nombre', 'Ana María');
    expect($user->profile->careRecipients()->findOrFail($id)->profile->is($user->profile))->toBeTrue();
    $this->deleteJson("$url/$id")->assertNoContent();
    $this->getJson("$url/$id")->assertNotFound();
    $this->getJson($url)->assertExactJson(['data' => []]);
})->with([UserRole::Customer, UserRole::Carer])->with(['session', 'token']);

it('supports each care category without requiring health details or age', function (string $category) {
    $this->actingAs(careRecipientUser(), 'web');
    $url = '/api/v1/profile/care-recipients';
    $id = $this->postJson($url, ['nombre' => 'Beneficiario', 'tipo_cuidado' => $category])
        ->assertCreated()->assertJsonPath('data.tipo_cuidado', $category)
        ->assertJsonPath('data.edad', null)->assertJsonPath('data.diagnostico', null)->json('data.id');
    $this->patchJson("$url/$id", ['edad' => 0])->assertOk()->assertJsonPath('data.edad', 0);
    $this->patchJson("$url/$id", ['edad' => 150])->assertOk()->assertJsonPath('data.edad', 150);
    $this->patchJson("$url/$id", ['edad' => null])->assertOk()->assertJsonPath('data.edad', null);
})->with(['adultos_mayores', 'ninos', 'mascotas']);

it('does not expose or mutate another owners beneficiaries', function (string $authentication) {
    $owner = careRecipientUser();
    $other = careRecipientUser();
    $recipient = $other->profile->careRecipients()->create(['nombre' => 'Privado', 'tipo_cuidado' => 'ninos']);
    if ($authentication === 'token') {
        $this->withToken($owner->createToken('phone')->plainTextToken);
    } else {
        $this->actingAs($owner, 'web');
    }
    $url = '/api/v1/profile/care-recipients';
    $this->getJson($url.'?user_id='.$other->id.'&profile_id='.$other->profile->id)->assertExactJson(['data' => []]);
    $this->getJson("$url/{$recipient->id}")->assertNotFound();
    $this->patchJson("$url/{$recipient->id}", ['nombre' => 'Alterado'])->assertNotFound();
    $this->deleteJson("$url/{$recipient->id}")->assertNotFound();
    expect($recipient->fresh()->nombre)->toBe('Privado');
})->with(['session', 'token']);

it('requires an existing profile for every beneficiary operation', function () {
    $this->actingAs(User::factory()->create(), 'web');
    $url = '/api/v1/profile/care-recipients';
    $this->getJson($url)->assertNotFound();
    $this->postJson($url, ['nombre' => 'Ana', 'tipo_cuidado' => 'ninos'])->assertNotFound();
    $this->getJson("$url/1")->assertNotFound();
    $this->patchJson("$url/1", ['nombre' => 'Ana'])->assertNotFound();
    $this->deleteJson("$url/1")->assertNotFound();
    $this->assertDatabaseCount('profiles', 0);
});

it('rejects guests and administrators on every beneficiary route', function (string $authentication) {
    if ($authentication === 'session') {
        $this->actingAs(careRecipientUser(UserRole::Admin), 'web');
    } elseif ($authentication === 'token') {
        $this->withToken(careRecipientUser(UserRole::Admin)->createToken('admin')->plainTextToken);
    }
    $status = $authentication === 'guest' ? 401 : 403;
    $url = '/api/v1/profile/care-recipients';
    $this->getJson($url)->assertStatus($status);
    $this->postJson($url, ['nombre' => 'Ana', 'tipo_cuidado' => 'ninos'])->assertStatus($status);
    $this->getJson("$url/1")->assertStatus($status);
    $this->patchJson("$url/1", ['nombre' => 'Ana'])->assertStatus($status);
    $this->deleteJson("$url/1")->assertStatus($status);
})->with(['guest', 'session', 'token']);

it('validates fields on create and update without altering the beneficiary', function (string $field, mixed $value) {
    $user = careRecipientUser();
    $recipient = $user->profile->careRecipients()->create(['nombre' => 'Original', 'tipo_cuidado' => 'mascotas']);
    $this->actingAs($user, 'web');
    $url = '/api/v1/profile/care-recipients';
    $this->postJson($url, array_merge(['nombre' => 'Nuevo', 'tipo_cuidado' => 'ninos'], [$field => $value]))
        ->assertUnprocessable()->assertJsonValidationErrors($field);
    $this->patchJson("$url/{$recipient->id}", [$field => $value])->assertUnprocessable()->assertJsonValidationErrors($field);
    expect($recipient->fresh()->nombre)->toBe('Original');
    $this->assertDatabaseCount('care_recipients', 1);
})->with([
    ['nombre', null], ['nombre', ''], ['nombre', str_repeat('a', 256)], ['nombre', ['Ana']],
    ['tipo_cuidado', null], ['tipo_cuidado', 'otro'], ['tipo_cuidado', ['ninos']],
    ['edad', -1], ['edad', 151], ['edad', 2.5], ['edad', 'desconocida'],
    ['rol', str_repeat('a', 101)], ['especificacion', str_repeat('a', 256)],
    ['movilidad', str_repeat('a', 2001)], ['medicacion', str_repeat('a', 2001)],
    ['alergias', str_repeat('a', 2001)], ['diagnostico', str_repeat('a', 2001)],
    ['contacto_emergencia', str_repeat('a', 256)], ['contacto_emergencia', ['telefono' => '123']],
    ['id', null], ['user_id', 123], ['profile_id', 123], ['perfil_id', 123], ['role', 'admin'],
]);

it('requires name and care type and cascades profile and user deletion', function (bool $deleteUser) {
    $user = careRecipientUser();
    $this->actingAs($user, 'web')->postJson('/api/v1/profile/care-recipients', [])->assertUnprocessable()
        ->assertJsonValidationErrors(['nombre', 'tipo_cuidado']);
    $user->profile->careRecipients()->create(['nombre' => 'Mascota', 'tipo_cuidado' => 'mascotas']);
    if ($deleteUser) {
        $user->delete();
    } else {
        $user->profile->delete();
    }
    $this->assertDatabaseCount('care_recipients', 0);
})->with([false, true]);
