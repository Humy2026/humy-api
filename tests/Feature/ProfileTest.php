<?php

use App\Models\User;
use App\UserRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;

uses(RefreshDatabase::class);

it('creates and reads the authenticated user profile', function (UserRole $role, string $authentication) {
    $user = User::factory()->create();
    $user->role = $role;
    $user->save();

    if ($authentication === 'token') {
        $this->withToken($user->createToken('phone')->plainTextToken);
    } else {
        $this->withHeader('Origin', 'http://localhost:5173')->actingAs($user, 'web');
    }

    $this->patchJson('/api/v1/profile', [
        'dni' => '12345678',
        'fecha_nacimiento' => '1995-05-10',
        'ciudad' => 'Bogotá',
        'idiomas' => 'Español',
    ])->assertCreated()->assertJsonPath('data.user_id', $user->id)
        ->assertJsonPath('data.fecha_nacimiento', '1995-05-10');

    $this->getJson('/api/v1/profile')->assertOk()->assertJsonPath('data.ciudad', 'Bogotá');
    expect($user->profile->user->is($user))->toBeTrue();
})->with([UserRole::Customer, UserRole::Carer])->with(['token', 'session']);

it('updates partially without creating another profile and allows clearing fields', function () {
    $user = User::factory()->create();
    $user->profile()->create(['ciudad' => 'Bogotá', 'idiomas' => 'Español']);

    $this->actingAs($user, 'web')->patchJson('/api/v1/profile', ['ciudad' => 'Medellín'])
        ->assertOk()->assertJsonPath('data.ciudad', 'Medellín')->assertJsonPath('data.idiomas', 'Español');

    $this->patchJson('/api/v1/profile', ['idiomas' => null])
        ->assertOk()->assertJsonPath('data.idiomas', null);

    $this->assertDatabaseCount('profiles', 1);
});

it('returns not found for an uncreated profile without creating it on read', function () {
    $this->actingAs(User::factory()->create(), 'web')->getJson('/api/v1/profile')->assertNotFound();
    $this->assertDatabaseCount('profiles', 0);
});

it('supports carer information and rejects it for customers', function (UserRole $role) {
    $user = User::factory()->create();
    $user->role = $role;
    $user->save();

    $response = $this->actingAs($user, 'web')->patchJson('/api/v1/profile', [
        'area_ocupacional' => 'Enfermería',
        'experiencia' => '5 años',
        'certificaciones' => 'Primeros auxilios',
        'descripcion_general_servicio' => 'Cuidado a domicilio',
    ]);

    if ($role === UserRole::Carer) {
        $response->assertCreated()->assertJsonPath('data.experiencia', '5 años');
    } else {
        $response->assertUnprocessable()->assertJsonValidationErrors('experiencia');
        $this->assertDatabaseCount('profiles', 0);
    }
})->with([UserRole::Customer, UserRole::Carer]);

it('does not allow reading or editing another user profile', function () {
    $owner = User::factory()->create();
    $other = User::factory()->create();
    $profile = $other->profile()->create(['ciudad' => 'Privada']);

    $this->actingAs($owner, 'web')->getJson('/api/v1/profile?user_id='.$other->id)->assertNotFound();
    $this->patchJson('/api/v1/profile', ['user_id' => $other->id, 'ciudad' => 'Alterada'])
        ->assertUnprocessable()->assertJsonValidationErrors('user_id');
    $this->patchJson('/api/v1/profile', ['id' => $profile->id, 'ciudad' => 'Alterada'])
        ->assertUnprocessable()->assertJsonValidationErrors('id');
    $this->patchJson('/api/v1/profile', ['ciudad' => 'Propia'])->assertCreated();

    expect($profile->fresh()->ciudad)->toBe('Privada');

    Auth::forgetGuards();
    $this->actingAs($other, 'web')->getJson('/api/v1/profile')->assertOk()
        ->assertJsonPath('data.ciudad', 'Privada');
});

it('rejects invalid profile values without changing stored data', function (array $data, string $field) {
    $user = User::factory()->create();
    $profile = $user->profile()->create(['ciudad' => 'Bogotá']);

    $this->actingAs($user, 'web')->patchJson('/api/v1/profile', $data)
        ->assertUnprocessable()->assertJsonValidationErrors($field);

    expect($profile->fresh()->ciudad)->toBe('Bogotá');
})->with([
    'invalid date' => [['fecha_nacimiento' => 'invalid'], 'fecha_nacimiento'],
    'future date' => [['fecha_nacimiento' => '2999-01-01'], 'fecha_nacimiento'],
    'long city' => [['ciudad' => str_repeat('a', 101)], 'ciudad'],
    'invalid languages' => [['idiomas' => ['es']], 'idiomas'],
    'role change' => [['role' => 'admin'], 'role'],
]);

it('requires authentication for profile endpoints', function () {
    $this->getJson('/api/v1/profile')->assertUnauthorized();
    $this->patchJson('/api/v1/profile', ['ciudad' => 'Bogotá'])->assertUnauthorized();
});

it('denies administrators access to customer and carer profiles', function () {
    $admin = User::factory()->create();
    $admin->role = UserRole::Admin;
    $admin->save();

    $this->actingAs($admin, 'web')->getJson('/api/v1/profile')->assertForbidden();
    $this->patchJson('/api/v1/profile', ['ciudad' => 'Bogotá'])->assertForbidden();
    $this->assertDatabaseCount('profiles', 0);
});

it('deletes the profile when its owner is deleted', function () {
    $user = User::factory()->create();
    $user->profile()->create(['ciudad' => 'Bogotá']);
    $user->delete();

    $this->assertDatabaseCount('profiles', 0);
});
