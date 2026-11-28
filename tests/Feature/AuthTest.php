<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Laravel\Sanctum\PersonalAccessToken;

uses(RefreshDatabase::class);

it('logs in with a session and logs out without revoking mobile tokens', function () {
    $user = User::factory()->create();
    $user->createToken('phone');

    $this->withHeader('Origin', 'http://localhost:5173')
        ->postJson('/api/v1/login', ['email' => strtoupper($user->email), 'password' => 'password'])
        ->assertOk()->assertJsonPath('data.id', $user->id)
        ->assertJsonMissingPath('data.password')->assertJsonMissingPath('data.token');

    $this->assertAuthenticatedAs($user, 'web');
    Auth::forgetGuards();
    $this->getJson('/api/v1/user')->assertOk()->assertJsonPath('data.id', $user->id);

    Auth::forgetGuards();
    $this->postJson('/api/v1/logout')->assertNoContent();
    $this->assertGuest('web');
    expect($user->tokens()->count())->toBe(1);

    Auth::forgetGuards();
    $this->getJson('/api/v1/user')->assertUnauthorized();
});

it('issues a mobile token and revokes only that token on logout', function () {
    $user = User::factory()->create();
    $otherToken = $user->createToken('other-phone')->plainTextToken;

    $response = $this->postJson('/api/v1/tokens', [
        'email' => $user->email,
        'password' => 'password',
        'device_name' => 'phone',
    ])->assertCreated()->assertJsonPath('data.token_type', 'Bearer')
        ->assertJsonPath('data.user.id', $user->id)
        ->assertJsonMissingPath('data.user.password');

    $token = $response->json('data.token');
    expect(PersonalAccessToken::findToken($token))->not->toBeNull();
    $this->assertGuest('web');

    Auth::forgetGuards();
    $this->withToken($token)->getJson('/api/v1/user')->assertOk();
    Auth::forgetGuards();
    $this->postJson('/api/v1/logout')->assertNoContent();

    expect(PersonalAccessToken::findToken($token))->toBeNull()
        ->and(PersonalAccessToken::findToken($otherToken))->not->toBeNull();

    Auth::forgetGuards();
    $this->getJson('/api/v1/user')->assertUnauthorized();
    Auth::forgetGuards();
    $this->withToken($otherToken)->getJson('/api/v1/user')->assertOk();
});

it('rejects incorrect credentials with a generic error', function (string $endpoint, bool $existingUser) {
    if ($existingUser) {
        User::factory()->create(['email' => 'ana@example.com']);
    }

    $this->postJson($endpoint, [
        'email' => 'ana@example.com',
        'password' => 'incorrect-password',
        'device_name' => 'phone',
    ])->assertUnprocessable()->assertJsonValidationErrors('email')
        ->assertJsonPath('errors.email.0', 'Las credenciales son incorrectas.');

    $this->assertGuest('web');
    $this->assertDatabaseCount('personal_access_tokens', 0);
})->with(['/api/v1/login', '/api/v1/tokens'])->with([true, false]);

it('validates required login fields', function (string $endpoint) {
    $this->postJson($endpoint, [])->assertUnprocessable()
        ->assertJsonValidationErrors(['email', 'password']);
})->with(['/api/v1/login', '/api/v1/tokens']);

it('requires a device name for mobile tokens', function () {
    $this->postJson('/api/v1/tokens', ['email' => 'ana@example.com', 'password' => 'password'])
        ->assertUnprocessable()->assertJsonValidationErrors('device_name');
});

it('throttles login attempts', function (string $endpoint) {
    for ($attempt = 0; $attempt < 5; $attempt++) {
        $this->postJson($endpoint, [])->assertUnprocessable();
    }

    $this->postJson($endpoint, [])->assertTooManyRequests();
})->with(['/api/v1/login', '/api/v1/tokens']);

it('rejects unauthenticated logout and invalid bearer tokens', function () {
    $this->postJson('/api/v1/logout')->assertUnauthorized();
    $this->withToken('invalid-token')->getJson('/api/v1/user')->assertUnauthorized();
});

it('sets csrf cookies and permits credentialed requests from the web origin', function () {
    $this->withHeader('Origin', 'http://localhost:5173')->get('/sanctum/csrf-cookie')
        ->assertNoContent()->assertCookie('XSRF-TOKEN')
        ->assertHeader('Access-Control-Allow-Origin', 'http://localhost:5173')
        ->assertHeader('Access-Control-Allow-Credentials', 'true');
});

it('requires csrf protection for browser login and logout', function () {
    $this->app['env'] = 'local';

    $this->withHeader('Origin', 'http://localhost:5173')
        ->postJson('/api/v1/login', ['email' => 'ana@example.com', 'password' => 'password'])
        ->assertStatus(419);

    $this->postJson('/api/v1/logout')->assertStatus(419);
});
