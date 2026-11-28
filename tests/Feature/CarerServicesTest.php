<?php

use App\Models\User;
use App\UserRole;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function serviceCarer(UserRole $role = UserRole::Carer): User
{
    $user = User::factory()->create();
    $user->role = $role;
    $user->save();
    $user->profile()->create([]);

    return $user;
}

it('supports service CRUD and partial updates with session or token authentication', function (string $authentication) {
    $user = serviceCarer();
    if ($authentication === 'token') {
        $this->withToken($user->createToken('phone')->plainTextToken);
    } else {
        $this->withHeader('Origin', 'http://localhost:5173')->actingAs($user, 'web');
    }
    $url = '/api/v1/profile/services';
    $this->getJson($url)->assertExactJson(['data' => []]);
    $id = $this->postJson($url, ['tipo' => 'ninos', 'precio_hora' => '20000.50', 'descripcion' => 'Cuidado'])
        ->assertCreated()->assertJsonPath('data.precio_hora', '20000.50')
        ->assertJsonPath('data.estado', 'inactivo')->assertJsonPath('data.oferta_activa', false)
        ->assertJsonMissingPath('data.profile_id')->assertJsonMissingPath('data.user')->json('data.id');
    $this->assertDatabaseHas('carer_services', ['id' => $id, 'profile_id' => $user->profile->id, 'precio_hora' => '20000.50']);
    $this->getJson("$url/$id")->assertOk()->assertJsonPath('data.tipo', 'ninos');
    $this->patchJson("$url/$id", ['estado' => 'activo', 'oferta_activa' => true, 'precio_oferta' => 18000])
        ->assertOk()->assertJsonPath('data.precio_oferta', '18000.00')->assertJsonPath('data.precio_hora', '20000.50');
    $this->patchJson("$url/$id", ['descripcion' => null])->assertOk()->assertJsonPath('data.descripcion', null)
        ->assertJsonPath('data.oferta_activa', true)->assertJsonPath('data.estado', 'activo');
    $this->patchJson("$url/$id", ['oferta_activa' => false, 'precio_oferta' => null, 'estado' => 'inactivo'])->assertOk();
    $this->assertDatabaseHas('carer_services', ['id' => $id, 'oferta_activa' => false, 'precio_oferta' => null, 'descripcion' => null]);
    $this->getJson($url)->assertOk()->assertJsonCount(1, 'data');
    $this->deleteJson("$url/$id")->assertNoContent();
    $this->assertDatabaseMissing('carer_services', ['id' => $id]);
    $this->getJson("$url/$id")->assertNotFound();
})->with(['session', 'token']);

it('allows the three distinct categories and rejects duplicates with 422', function () {
    $user = serviceCarer();
    $this->actingAs($user, 'web');
    $url = '/api/v1/profile/services';
    foreach (['adultos_mayores', 'ninos', 'mascotas'] as $category) {
        $this->postJson($url, ['tipo' => $category, 'precio_hora' => 100])->assertCreated();
    }
    $this->postJson($url, ['tipo' => 'ninos', 'precio_hora' => 120])->assertUnprocessable()
        ->assertJsonValidationErrors(['tipo' => 'Ya existe un servicio para esta categoría.']);
    $id = $user->profile->services()->where('tipo', 'mascotas')->firstOrFail()->id;
    $this->patchJson("$url/$id", ['tipo' => 'ninos'])->assertUnprocessable()->assertJsonValidationErrors('tipo');
    $this->assertDatabaseCount('carer_services', 3);
    $this->assertDatabaseHas('carer_services', ['id' => $id, 'tipo' => 'mascotas']);
    $this->patchJson("$url/$id", ['tipo' => 'mascotas'])->assertOk();
});

it('validates offers against the merged service state on PATCH with 422', function () {
    $user = serviceCarer();
    $service = $user->profile->services()->create(['tipo' => 'mascotas', 'precio_hora' => 100, 'precio_oferta' => 80, 'oferta_activa' => true]);
    $this->actingAs($user, 'web');
    $url = "/api/v1/profile/services/{$service->id}";
    $this->patchJson($url, ['precio_hora' => 50])->assertUnprocessable()->assertJsonValidationErrors('precio_oferta');
    $this->patchJson($url, ['precio_oferta' => null])->assertUnprocessable()->assertJsonValidationErrors('precio_oferta');
    $this->assertDatabaseHas('carer_services', ['id' => $service->id, 'precio_hora' => 100, 'precio_oferta' => 80]);
    $this->patchJson($url, ['precio_hora' => 50, 'precio_oferta' => 40])->assertOk();
    $this->assertDatabaseHas('carer_services', ['id' => $service->id, 'precio_hora' => 50, 'precio_oferta' => 40]);
});

it('returns 422 for invalid service data without creating records', function (array $changes, string $field) {
    $this->actingAs(serviceCarer(), 'web');
    $this->postJson('/api/v1/profile/services', array_replace(['tipo' => 'ninos', 'precio_hora' => 100], $changes))
        ->assertUnprocessable()->assertJsonValidationErrors($field);
    $this->assertDatabaseCount('carer_services', 0);
})->with([
    'invalid category' => [['tipo' => 'otro'], 'tipo'],
    'missing category' => [['tipo' => null], 'tipo'],
    'missing price' => [['precio_hora' => null], 'precio_hora'],
    'zero price' => [['precio_hora' => 0], 'precio_hora'],
    'negative price' => [['precio_hora' => -1], 'precio_hora'],
    'price precision' => [['precio_hora' => '1.001'], 'precio_hora'],
    'price overflow' => [['precio_hora' => '100000000'], 'precio_hora'],
    'invalid offer flag' => [['oferta_activa' => 'yes'], 'oferta_activa'],
    'null offer flag' => [['oferta_activa' => null], 'oferta_activa'],
    'offer without price' => [['oferta_activa' => true], 'precio_oferta'],
    'offer exceeds price' => [['precio_oferta' => 101], 'precio_oferta'],
    'negative offer' => [['precio_oferta' => -1], 'precio_oferta'],
    'offer precision' => [['precio_oferta' => '80.001'], 'precio_oferta'],
    'invalid status' => [['estado' => 'publicado'], 'estado'],
    'null status' => [['estado' => null], 'estado'],
    'long description' => [['descripcion' => str_repeat('a', 5001)], 'descripcion'],
]);

it('returns 401 on every private carer operation without authentication', function (string $path) {
    $url = '/api/v1/profile/'.$path;
    $this->getJson($url)->assertUnauthorized();
    $this->postJson($url, [])->assertUnauthorized();
    $this->getJson("$url/1")->assertUnauthorized();
    $this->patchJson("$url/1", [])->assertUnauthorized();
    $this->deleteJson("$url/1")->assertUnauthorized();
})->with(['services', 'availability-slots']);

it('returns 403 for customers and administrators on every carer operation', function (UserRole $role, string $path, string $authentication) {
    $user = serviceCarer($role);
    if ($authentication === 'token') {
        $this->withToken($user->createToken('phone')->plainTextToken);
    } else {
        $this->actingAs($user, 'web');
    }
    $url = '/api/v1/profile/'.$path;
    $this->getJson($url)->assertForbidden();
    $this->postJson($url, [])->assertForbidden();
    $this->getJson("$url/1")->assertForbidden();
    $this->patchJson("$url/1", [])->assertForbidden();
    $this->deleteJson("$url/1")->assertForbidden();
    $this->assertDatabaseCount('carer_services', 0);
    $this->assertDatabaseCount('availability_slots', 0);
})->with([UserRole::Customer, UserRole::Admin])->with(['services', 'availability-slots'])->with(['session', 'token']);

it('returns 404 for a missing profile without creating it', function (string $path, array $payload) {
    $user = User::factory()->create();
    $user->role = UserRole::Carer;
    $user->save();
    $this->actingAs($user, 'web');
    $url = '/api/v1/profile/'.$path;
    $this->getJson($url)->assertNotFound();
    $this->postJson($url, $payload)->assertNotFound();
    $this->getJson("$url/1")->assertNotFound();
    $this->patchJson("$url/1", $payload)->assertNotFound();
    $this->deleteJson("$url/1")->assertNotFound();
    $this->assertDatabaseCount('profiles', 0);
})->with([
    ['services', ['tipo' => 'ninos', 'precio_hora' => 100]],
    ['availability-slots', ['dia_semana' => 1, 'hora_inicio' => '08:00', 'hora_fin' => '12:00']],
]);

it('rejects ownership fields including null with 422 on create and update', function (string $field, string $path, array $payload, string $relation) {
    $user = serviceCarer();
    $record = $user->profile->{$relation}()->create($payload);
    $this->actingAs($user, 'web');
    $url = '/api/v1/profile/'.$path;
    $this->postJson($url, $payload + [$field => null])->assertUnprocessable()->assertJsonValidationErrors($field);
    $this->patchJson("$url/{$record->id}", [$field => null])->assertUnprocessable()->assertJsonValidationErrors($field);
    $this->assertDatabaseCount($record->getTable(), 1);
})->with(['id', 'user_id', 'profile_id', 'perfil_id', 'role'])->with([
    ['services', ['tipo' => 'ninos', 'precio_hora' => 100], 'services'],
    ['availability-slots', ['dia_semana' => 1, 'hora_inicio' => '08:00', 'hora_fin' => '12:00'], 'availabilitySlots'],
]);

it('isolates carer resources from other owners for both authentication methods', function (string $path, array $payload, string $relation, string $authentication) {
    $owner = serviceCarer();
    $other = serviceCarer();
    $record = $other->profile->{$relation}()->create($payload);
    if ($authentication === 'token') {
        $this->withToken($owner->createToken('phone')->plainTextToken);
    } else {
        $this->actingAs($owner, 'web');
    }
    $url = '/api/v1/profile/'.$path;
    $this->getJson($url.'?profile_id='.$other->profile->id)->assertExactJson(['data' => []]);
    $this->getJson("$url/{$record->id}")->assertNotFound();
    $this->patchJson("$url/{$record->id}", $payload)->assertNotFound();
    $this->deleteJson("$url/{$record->id}")->assertNotFound();
    $this->assertModelExists($record);
    $this->postJson($url, $payload)->assertCreated();
    $this->assertDatabaseHas($record->getTable(), ['profile_id' => $owner->profile->id]);
})->with([
    ['services', ['tipo' => 'ninos', 'precio_hora' => 100], 'services'],
    ['availability-slots', ['dia_semana' => 1, 'hora_inicio' => '08:00', 'hora_fin' => '12:00'], 'availabilitySlots'],
])->with(['session', 'token']);

it('deletes services and weekly availability when their profile or user is deleted', function (string $parent) {
    $user = serviceCarer();
    $service = $user->profile->services()->create(['tipo' => 'ninos', 'precio_hora' => 100]);
    $slot = $user->profile->availabilitySlots()->create(['dia_semana' => 1, 'hora_inicio' => '08:00', 'hora_fin' => '12:00']);
    ($parent === 'user' ? $user : $user->profile)->delete();
    $this->assertModelMissing($service);
    $this->assertModelMissing($slot);
})->with(['profile', 'user']);
