<?php

use App\Models\User;
use App\UserRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as GoogleUser;

uses(RefreshDatabase::class);

function fakeGoogleIdentity(string $id = 'google-123', string $email = 'google@example.com', bool $verified = true): void
{
    $google = (new GoogleUser)->setRaw(['email_verified' => $verified])->map(['id' => $id, 'email' => $email, 'name' => 'Google User']);
    $provider = Mockery::mock();
    $provider->shouldReceive('user')->once()->andReturn($google);
    Socialite::shouldReceive('driver')->once()->with('google')->andReturn($provider);
}

it('does not start Google login without credentials', function () {
    config(['services.google.client_id' => null, 'services.google.client_secret' => null]);
    $this->get('/auth/google/redirect')->assertRedirect('http://localhost:5173/login?google_error=not_configured');
});

it('validates the OAuth state instead of accepting a forged callback', function () {
    config(['services.google.client_id' => 'client', 'services.google.client_secret' => 'secret']);
    $this->withSession(['google_intent' => ['role' => null, 'link_user_id' => null], 'state' => 'expected'])
        ->get('/auth/google/callback?state=forged&code=bad')
        ->assertRedirect('http://localhost:5173/login?google_error=cancelled');
    $this->assertGuest();
});

it('creates a Google account with the selected public role', function () {
    fakeGoogleIdentity();
    $this->withSession(['google_intent' => ['role' => 'carer', 'link_user_id' => null]])
        ->get('/auth/google/callback')->assertRedirect('http://localhost:5173/panel');
    $user = User::where('google_id', 'google-123')->firstOrFail();
    expect($user->role)->toBe(UserRole::Carer)->and($user->email_verified_at)->not->toBeNull();
    $this->assertAuthenticatedAs($user);
});

it('requires an explicit role for a new Google login and consumes the pending identity', function () {
    fakeGoogleIdentity();
    $this->withSession(['google_intent' => ['role' => null, 'link_user_id' => null]])
        ->get('/auth/google/callback')->assertRedirect('http://localhost:5173/register?google=choose_role');
    $this->assertGuest();
    $this->postJson('/auth/google/complete', ['role' => 'admin'])->assertUnprocessable();
    $this->postJson('/auth/google/complete', ['role' => 'customer'])->assertOk();
    $this->assertAuthenticatedAs(User::where('google_id', 'google-123')->firstOrFail());
    $this->postJson('/auth/google/complete', ['role' => 'customer'])->assertUnprocessable();
});

it('rejects unverified Google email and does not link an existing account by email', function () {
    $existing = User::factory()->create(['email' => 'google@example.com']);
    fakeGoogleIdentity(verified: false);
    $this->withSession(['google_intent' => ['role' => 'customer', 'link_user_id' => null]])
        ->get('/auth/google/callback')->assertRedirect('http://localhost:5173/login?google_error=unverified');
    $this->assertNull($existing->fresh()->google_id);
});

it('does not link existing accounts by email', function () {
    $existing = User::factory()->create(['email' => 'google@example.com']);
    fakeGoogleIdentity();
    $this->withSession(['google_intent' => ['role' => null, 'link_user_id' => null]])
        ->get('/auth/google/callback')->assertRedirect('http://localhost:5173/login?google_error=existing_account');
    $this->assertGuest();
    expect($existing->fresh()->google_id)->toBeNull();
});

it('logs in to an existing Google account by its identifier even if its email has changed', function () {
    $existing = User::factory()->create();
    $existing->google_id = 'google-123';
    $existing->save();
    fakeGoogleIdentity(email: 'changed@example.com');
    $this->withSession(['google_intent' => ['role' => null]])
        ->get('/auth/google/callback')->assertRedirect('http://localhost:5173/panel');
    $this->assertAuthenticatedAs($existing);
});

it('does not expose an endpoint to link a Google account', function () {
    $this->post('/auth/google/link')->assertNotFound();
});

it('rejects expired pending registrations', function () {
    $this->withSession(['google_pending' => ['id' => 'id', 'email' => 'a@example.com', 'name' => 'A', 'created_at' => now()->subMinutes(11)->timestamp]])
        ->postJson('/auth/google/complete', ['role' => 'customer'])->assertUnprocessable();
    $this->assertGuest();
});
