<?php

use App\Models\User;
use App\UserRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;

uses(RefreshDatabase::class);

beforeEach(function () {
    foreach (UserRole::cases() as $role) {
        Route::middleware(['api', 'auth:sanctum', 'role:'.$role->value])
            ->get('/api/v1/test-access/'.$role->value, fn () => response()->noContent());
    }

    Route::middleware(['api', 'auth:sanctum', 'role:customer,carer'])
        ->get('/api/v1/test-access/shared', fn () => response()->noContent());

    Route::middleware(['api', 'auth:sanctum', 'role:unknown'])
        ->get('/api/v1/test-access/unknown', fn () => response()->noContent());
});

it('enforces every role boundary for tokens and web sessions', function (UserRole $actualRole, UserRole $requiredRole, string $authentication) {
    $user = User::factory()->create();
    $user->role = $actualRole;
    $user->save();

    if ($authentication === 'token') {
        $this->withToken($user->createToken('phone')->plainTextToken);
    } else {
        $this->withHeader('Origin', 'http://localhost:5173')->actingAs($user, 'web');
    }

    $response = $this->getJson('/api/v1/test-access/'.$requiredRole->value);

    if ($actualRole === $requiredRole) {
        $response->assertNoContent();
    } else {
        $response->assertForbidden()
            ->assertJsonPath('message', 'No tienes permiso para realizar esta acción.');
    }
})->with(UserRole::cases())->with(UserRole::cases())->with(['token', 'session']);

it('allows explicitly listed roles on a shared route', function (UserRole $role) {
    $user = User::factory()->create();
    $user->role = $role;
    $user->save();

    $response = $this->withToken($user->createToken('phone')->plainTextToken)
        ->getJson('/api/v1/test-access/shared');

    if ($role === UserRole::Admin) {
        $response->assertForbidden();
    } else {
        $response->assertNoContent();
    }
})->with(UserRole::cases());

it('rejects guests on role-protected routes', function (UserRole $role) {
    $this->getJson('/api/v1/test-access/'.$role->value)
        ->assertUnauthorized()->assertJsonPath('message', 'Unauthenticated.');
})->with(UserRole::cases());

it('does not accept a role supplied by the client', function () {
    $user = User::factory()->create();

    $this->withToken($user->createToken('phone')->plainTextToken)
        ->withHeader('X-Role', 'admin')
        ->getJson('/api/v1/test-access/admin?role=admin')
        ->assertForbidden();
});

it('denies access if a route specifies an unknown role', function () {
    $this->actingAs(User::factory()->create(), 'web')
        ->getJson('/api/v1/test-access/unknown')->assertForbidden();
});
