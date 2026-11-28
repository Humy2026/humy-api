<?php

use App\Models\User;
use App\UserRole;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('activates only complete services and deactivates active services on the next request', function (string $authentication) {
    $carer = bookingUser(UserRole::Carer);
    $other = bookingUser(UserRole::Carer);
    $complete = $carer->profile->services()->create(['tipo' => 'ninos', 'precio_hora' => '20.00', 'descripcion' => 'Cuidado infantil', 'estado' => 'inactivo']);
    $incomplete = $carer->profile->services()->create(['tipo' => 'mascotas', 'precio_hora' => '12.00', 'descripcion' => '   ', 'estado' => 'inactivo']);
    $foreign = $other->profile->services()->create(['tipo' => 'ninos', 'precio_hora' => '20.00', 'descripcion' => 'Otro cuidador', 'estado' => 'inactivo']);
    if ($authentication === 'token') {
        $this->withToken($carer->createToken('phone')->plainTextToken);
    } else {
        $this->actingAs($carer, 'web');
    }
    $url = '/api/v1/profile/services/toggle';
    $this->postJson($url)->assertOk()->assertJsonPath('message', 'Se activó 1 servicio correctamente.')->assertJsonCount(2, 'data');
    expect($complete->fresh()->estado)->toBe('activo')->and($incomplete->fresh()->estado)->toBe('inactivo')->and($foreign->fresh()->estado)->toBe('inactivo');
    $this->getJson('/api/v1/carers/'.$carer->profile->id)->assertOk();
    $this->postJson($url)->assertOk()->assertJsonPath('message', 'Se desactivó 1 servicio del perfil.');
    expect($complete->fresh()->estado)->toBe('inactivo')->and($foreign->fresh()->estado)->toBe('inactivo');
    $this->getJson('/api/v1/carers/'.$carer->profile->id)->assertNotFound();
})->with(['session', 'token']);

it('rejects activation when no service has both a price and a description', function () {
    $carer = bookingUser(UserRole::Carer);
    $this->actingAs($carer)->postJson('/api/v1/profile/services/toggle')->assertUnprocessable()->assertJsonValidationErrors('services');
    $service = $carer->profile->services()->create(['tipo' => 'ninos', 'precio_hora' => '20.00', 'descripcion' => null, 'estado' => 'inactivo']);
    $this->postJson('/api/v1/profile/services/toggle')->assertUnprocessable()->assertJsonValidationErrors('services');
    expect($service->fresh()->estado)->toBe('inactivo');
});

it('requires authentication and the carer role and an existing profile', function () {
    $url = '/api/v1/profile/services/toggle';
    $this->postJson($url)->assertUnauthorized();
    $this->actingAs(bookingUser(UserRole::Customer))->postJson($url)->assertForbidden();
    $this->actingAs(bookingUser(UserRole::Admin))->postJson($url)->assertForbidden();
    $carer = User::factory()->create();
    $carer->role = UserRole::Carer;
    $carer->save();
    $this->actingAs($carer)->postJson($url)->assertNotFound();
});
