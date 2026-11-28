<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

function registrationData(array $overrides = []): array
{
    return array_merge([
        'name' => 'Ana Pérez',
        'email' => 'ana@example.com',
        'password' => 'secure-password',
        'password_confirmation' => 'secure-password',
        'role' => 'customer',
    ], $overrides);
}

it('registers a customer or carer without exposing credentials', function (string $role) {
    $response = $this->postJson('/api/v1/register', registrationData([
        'role' => $role,
        'email_verified_at' => now()->toISOString(),
        'remember_token' => 'injected',
    ]));

    $response->assertCreated()
        ->assertJsonPath('data.email', 'ana@example.com')
        ->assertJsonPath('data.role', $role)
        ->assertJsonPath('data.email_verified_at', null)
        ->assertJsonMissingPath('data.password')
        ->assertJsonMissingPath('data.remember_token');

    $user = User::sole();
    expect(Hash::check('secure-password', $user->password))->toBeTrue()
        ->and($user->remember_token)->toBeNull()
        ->and($user->tokens()->count())->toBe(0);
})->with(['customer', 'carer']);

it('normalizes email before storing it', function () {
    $this->postJson('/api/v1/register', registrationData(['email' => ' ANA@Example.COM ']))
        ->assertCreated()->assertJsonPath('data.email', 'ana@example.com');
});

it('rejects duplicate email addresses after normalization', function () {
    User::factory()->create(['email' => 'ana@example.com']);

    $this->postJson('/api/v1/register', registrationData(['email' => 'ANA@EXAMPLE.COM']))
        ->assertUnprocessable()->assertJsonValidationErrors('email');

    expect(User::count())->toBe(1);
});

it('rejects invalid registration data', function (array $changes, string $field) {
    $this->postJson('/api/v1/register', registrationData($changes))
        ->assertUnprocessable()->assertJsonValidationErrors($field);

    $this->assertDatabaseCount('users', 0);
})->with([
    'admin role' => [['role' => 'admin'], 'role'],
    'unknown role' => [['role' => 'other'], 'role'],
    'missing role' => [['role' => null], 'role'],
    'missing name' => [['name' => ''], 'name'],
    'invalid email' => [['email' => 'invalid'], 'email'],
    'missing confirmation' => [['password_confirmation' => null], 'password'],
    'mismatched confirmation' => [['password_confirmation' => 'different-password'], 'password'],
    'short password' => [['password' => 'short', 'password_confirmation' => 'short'], 'password'],
]);

it('limits repeated registration attempts', function () {
    for ($attempt = 0; $attempt < 5; $attempt++) {
        $this->postJson('/api/v1/register', [])->assertUnprocessable();
    }

    $this->postJson('/api/v1/register', [])->assertTooManyRequests();
});
