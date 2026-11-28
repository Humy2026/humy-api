<?php

use App\Models\User;
use App\UserRole;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function addressUser(UserRole $role = UserRole::Customer): User
{
    $user = User::factory()->create();
    $user->role = $role;
    $user->save();
    $user->profile()->create([]);

    return $user;
}

it('supports address CRUD for each allowed role and authentication method', function (UserRole $role, string $authentication) {
    $user = addressUser($role);
    if ($authentication === 'token') {
        $this->withToken($user->createToken('phone')->plainTextToken);
    } else {
        $this->withHeader('Origin', 'http://localhost:5173')->actingAs($user, 'web');
    }

    $url = '/api/v1/profile/addresses';
    $this->getJson($url)->assertOk()->assertExactJson(['data' => []]);
    $id = $this->postJson($url, ['address_line_1' => 'Calle 1', 'label' => 'Casa'])
        ->assertCreated()->assertJsonPath('data.is_default', true)->assertJsonPath('data.type', 'home')
        ->assertJsonMissingPath('data.profile_id')->json('data.id');
    $this->getJson("$url/$id")->assertOk()->assertJsonPath('data.label', 'Casa');
    $this->patchJson("$url/$id", ['label' => null])->assertOk()
        ->assertJsonPath('data.label', null)->assertJsonPath('data.address_line_1', 'Calle 1');
    $this->getJson($url)->assertJsonCount(1, 'data');
    $this->deleteJson("$url/$id")->assertNoContent();
    $this->getJson("$url/$id")->assertNotFound();
    $this->getJson($url)->assertExactJson(['data' => []]);
})->with([UserRole::Customer, UserRole::Carer])->with(['session', 'token']);

it('maintains exactly one default when creating changing and deleting addresses', function () {
    $user = addressUser();
    $this->actingAs($user, 'web');
    $url = '/api/v1/profile/addresses';
    $first = $this->postJson($url, ['address_line_1' => 'Primera', 'is_default' => false])->assertCreated()->assertJsonPath('data.is_default', true)->json('data.id');
    $second = $this->postJson($url, ['address_line_1' => 'Segunda'])->assertCreated()->assertJsonPath('data.is_default', false)->json('data.id');
    $third = $this->postJson($url, ['address_line_1' => 'Tercera', 'is_default' => true])->assertCreated()->json('data.id');
    $this->getJson("$url/$first")->assertJsonPath('data.is_default', false);
    $this->patchJson("$url/$second", ['is_default' => true])->assertOk()->assertJsonPath('data.is_default', true);
    $this->getJson("$url/$third")->assertJsonPath('data.is_default', false);
    $this->patchJson("$url/$second", ['is_default' => true])->assertOk()->assertJsonPath('data.is_default', true);
    $this->patchJson("$url/$second", ['is_default' => false])->assertUnprocessable()->assertJsonValidationErrors('is_default');
    $this->deleteJson("$url/$third")->assertNoContent();
    $this->getJson("$url/$second")->assertJsonPath('data.is_default', true);
    $this->deleteJson("$url/$second")->assertNoContent();
    $this->getJson("$url/$first")->assertJsonPath('data.is_default', true);
    $this->deleteJson("$url/$first")->assertNoContent();
    $this->assertDatabaseCount('addresses', 0);
});

it('hides other owners addresses for all individual operations', function (string $authentication) {
    $owner = addressUser();
    $other = addressUser();
    $address = $other->profile->addresses()->create(['address_line_1' => 'Privada', 'is_default' => true]);
    if ($authentication === 'token') {
        $this->withToken($owner->createToken('phone')->plainTextToken);
    } else {
        $this->actingAs($owner, 'web');
    }
    $url = '/api/v1/profile/addresses';
    $this->getJson($url.'?user_id='.$other->id)->assertExactJson(['data' => []]);
    $this->getJson("$url/{$address->id}")->assertNotFound();
    $this->patchJson("$url/{$address->id}", ['address_line_1' => 'Alterada', 'is_default' => true])->assertNotFound();
    $this->deleteJson("$url/{$address->id}")->assertNotFound();
    expect($address->fresh()->address_line_1)->toBe('Privada');
    expect($address->fresh()->is_default)->toBeTrue();
})->with(['session', 'token']);

it('requires an existing profile without creating one', function () {
    $this->actingAs(User::factory()->create(), 'web');
    $url = '/api/v1/profile/addresses';
    $this->getJson($url)->assertNotFound();
    $this->postJson($url, ['address_line_1' => 'Calle'])->assertNotFound();
    $this->getJson("$url/1")->assertNotFound();
    $this->patchJson("$url/1", ['label' => 'Casa'])->assertNotFound();
    $this->deleteJson("$url/1")->assertNotFound();
    $this->assertDatabaseCount('profiles', 0);
});

it('rejects unauthenticated requests and administrators on every route', function (bool $admin) {
    if ($admin) {
        $this->actingAs(addressUser(UserRole::Admin), 'web');
    }
    $status = $admin ? 403 : 401;
    $url = '/api/v1/profile/addresses';
    $this->getJson($url)->assertStatus($status);
    $this->postJson($url, ['address_line_1' => 'Calle'])->assertStatus($status);
    $this->getJson("$url/1")->assertStatus($status);
    $this->patchJson("$url/1", ['label' => 'Casa'])->assertStatus($status);
    $this->deleteJson("$url/1")->assertStatus($status);
})->with([false, true]);

it('validates creation and partial updates without changing saved data', function (array $data, string $field) {
    $user = addressUser();
    $address = $user->profile->addresses()->create(['address_line_1' => 'Original', 'is_default' => true]);
    $this->actingAs($user, 'web');
    $url = '/api/v1/profile/addresses';
    $this->postJson($url, array_merge(['address_line_1' => 'Nueva'], $data))->assertUnprocessable()->assertJsonValidationErrors($field);
    $this->patchJson("$url/{$address->id}", $data)->assertUnprocessable()->assertJsonValidationErrors($field);
    expect($address->fresh()->address_line_1)->toBe('Original');
    $this->assertDatabaseCount('addresses', 1);
})->with([
    [['address_line_1' => null], 'address_line_1'],
    [['address_line_1' => ''], 'address_line_1'],
    [['address_line_1' => str_repeat('a', 256)], 'address_line_1'],
    [['label' => str_repeat('a', 101)], 'label'],
    [['reference' => str_repeat('a', 1001)], 'reference'],
    [['type' => null], 'type'],
    [['type' => str_repeat('a', 51)], 'type'],
    [['is_default' => null], 'is_default'],
    [['is_default' => 'yes'], 'is_default'],
    [['id' => null], 'id'],
    [['user_id' => 123], 'user_id'],
    [['profile_id' => 123], 'profile_id'],
    [['perfil_id' => 123], 'perfil_id'],
    [['role' => 'admin'], 'role'],
]);

it('requires the street on creation and cascades deletion from user to addresses', function () {
    $user = addressUser();
    $this->actingAs($user, 'web')->postJson('/api/v1/profile/addresses', [])->assertUnprocessable()->assertJsonValidationErrors('address_line_1');
    $user->profile->addresses()->create(['address_line_1' => 'Casa']);
    $user->delete();
    $this->assertDatabaseCount('addresses', 0);
});
