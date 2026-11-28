<?php

use App\Models\User;
use App\UserRole;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('assigns the customer role by default', function () {
    $user = User::factory()->create();

    expect($user->role)->toBe(UserRole::Customer)
        ->and($user->fresh()->role)->toBe(UserRole::Customer);

    $this->assertDatabaseHas('users', ['id' => $user->id, 'role' => 'customer']);
});

it('persists each role and authenticates using a Sanctum token', function (UserRole $role) {
    $user = User::factory()->create();
    $user->role = $role;
    $user->save();

    expect($user->fresh()->role)->toBe($role);

    $token = $user->createToken('test-device')->plainTextToken;

    $this->withToken($token)->getJson('/api/v1/user')
        ->assertOk()
        ->assertJsonPath('data.id', $user->id)
        ->assertJsonPath('data.role', $role->value)
        ->assertJsonMissingPath('data.password');
})->with(UserRole::cases());

it('does not allow mass assignment to elevate the role', function () {
    $user = User::factory()->create();
    $user->fill(['name' => 'Updated name', 'role' => 'admin'])->save();

    expect($user->fresh()->role)->toBe(UserRole::Customer);
});

it('rejects unauthenticated requests', function () {
    $this->getJson('/api/v1/user')->assertUnauthorized();
});
