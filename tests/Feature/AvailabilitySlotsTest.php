<?php

use App\Models\User;
use App\UserRole;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function availabilityCarer(): User
{
    $user = User::factory()->create();
    $user->role = UserRole::Carer;
    $user->save();
    $user->profile()->create([]);

    return $user;
}

it('supports weekly availability CRUD with session and token authentication', function (string $authentication) {
    $user = availabilityCarer();
    if ($authentication === 'token') {
        $this->withToken($user->createToken('phone')->plainTextToken);
    } else {
        $this->withHeader('Origin', 'http://localhost:5173')->actingAs($user, 'web');
    }
    $url = '/api/v1/profile/availability-slots';
    $this->getJson($url)->assertExactJson(['data' => []]);
    $id = $this->postJson($url, ['dia_semana' => 1, 'hora_inicio' => '08:00', 'hora_fin' => '12:00', 'observaciones' => 'Mañanas'])
        ->assertCreated()->assertJsonPath('data.hora_inicio', '08:00')->assertJsonPath('data.hora_fin', '12:00')
        ->assertJsonPath('data.duracion_minima_minutos', 60)->assertJsonPath('data.aviso_previo_horas', 0)
        ->assertJsonPath('data.zona_horaria', 'America/Bogota')
        ->assertJsonMissingPath('data.profile_id')->assertJsonMissingPath('data.user')->json('data.id');
    $this->getJson("$url/$id")->assertOk()->assertJsonPath('data.dia_semana', 1);
    $this->patchJson("$url/$id", ['hora_inicio' => '09:30', 'duracion_minima_minutos' => 90, 'aviso_previo_horas' => 24, 'observaciones' => null])
        ->assertOk()->assertJsonPath('data.hora_inicio', '09:30')->assertJsonPath('data.hora_fin', '12:00')
        ->assertJsonPath('data.observaciones', null)->assertJsonPath('data.duracion_minima_minutos', 90);
    $this->assertDatabaseHas('availability_slots', ['id' => $id, 'profile_id' => $user->profile->id, 'hora_inicio' => '09:30:00', 'aviso_previo_horas' => 24]);
    $this->getJson($url)->assertOk()->assertJsonCount(1, 'data');
    $this->deleteJson("$url/$id")->assertNoContent();
    $this->assertDatabaseMissing('availability_slots', ['id' => $id]);
    $this->getJson("$url/$id")->assertNotFound();
})->with(['session', 'token']);

it('rejects overlapping blocks on the same weekday with 422', function (string $start, string $end) {
    $user = availabilityCarer();
    $user->profile->availabilitySlots()->create(['dia_semana' => 1, 'hora_inicio' => '09:00', 'hora_fin' => '12:00']);
    $this->actingAs($user, 'web');
    $this->postJson('/api/v1/profile/availability-slots', ['dia_semana' => 1, 'hora_inicio' => $start, 'hora_fin' => $end])
        ->assertUnprocessable()->assertJsonValidationErrors(['hora_inicio' => 'El bloque se solapa con otra disponibilidad del mismo día.']);
    $this->assertDatabaseCount('availability_slots', 1);
})->with([
    'same interval' => ['09:00', '12:00'],
    'contained interval' => ['10:00', '11:00'],
    'containing interval' => ['08:00', '13:00'],
    'overlap start' => ['08:00', '10:00'],
    'overlap end' => ['11:00', '13:00'],
]);

it('allows adjacent blocks and identical hours on a different weekday', function () {
    $this->actingAs(availabilityCarer(), 'web');
    $url = '/api/v1/profile/availability-slots';
    $this->postJson($url, ['dia_semana' => 1, 'hora_inicio' => '09:00', 'hora_fin' => '12:00'])->assertCreated();
    $this->postJson($url, ['dia_semana' => 1, 'hora_inicio' => '08:00', 'hora_fin' => '09:00'])->assertCreated();
    $this->postJson($url, ['dia_semana' => 1, 'hora_inicio' => '12:00', 'hora_fin' => '13:00'])->assertCreated();
    $this->postJson($url, ['dia_semana' => 7, 'hora_inicio' => '09:00', 'hora_fin' => '12:00'])->assertCreated();
    $this->getJson($url)->assertJsonPath('data.0.hora_inicio', '08:00')->assertJsonPath('data.3.dia_semana', 7);
    $this->assertDatabaseCount('availability_slots', 4);
});

it('checks partial weekday and hour edits against other blocks and the minimum duration', function () {
    $user = availabilityCarer();
    $first = $user->profile->availabilitySlots()->create(['dia_semana' => 1, 'hora_inicio' => '09:00', 'hora_fin' => '12:00']);
    $second = $user->profile->availabilitySlots()->create(['dia_semana' => 2, 'hora_inicio' => '10:00', 'hora_fin' => '13:00']);
    $this->actingAs($user, 'web');
    $url = '/api/v1/profile/availability-slots';
    $this->patchJson("$url/{$first->id}", ['hora_inicio' => '09:00'])->assertOk();
    $this->patchJson("$url/{$second->id}", ['dia_semana' => 1])->assertUnprocessable()->assertJsonValidationErrors('hora_inicio');
    $this->patchJson("$url/{$second->id}", ['dia_semana' => 1, 'hora_inicio' => '12:00'])->assertOk();
    $this->patchJson("$url/{$first->id}", ['hora_fin' => '12:30'])->assertUnprocessable()->assertJsonValidationErrors('hora_inicio');
    $this->patchJson("$url/{$first->id}", ['hora_fin' => '09:30'])->assertUnprocessable()->assertJsonValidationErrors('duracion_minima_minutos');
    $this->patchJson("$url/{$first->id}", ['hora_inicio' => '13:00'])->assertUnprocessable()->assertJsonValidationErrors('hora_fin');
    $this->assertDatabaseHas('availability_slots', ['id' => $first->id, 'hora_inicio' => '09:00:00', 'hora_fin' => '12:00:00']);
    $this->patchJson("$url/{$first->id}", ['hora_fin' => '09:30', 'duracion_minima_minutos' => 30])->assertOk();
    $this->assertDatabaseHas('availability_slots', ['id' => $first->id, 'duracion_minima_minutos' => 30]);
});

it('returns 422 for invalid availability without creating a block', function (array $changes, string $field) {
    $this->actingAs(availabilityCarer(), 'web');
    $this->postJson('/api/v1/profile/availability-slots', array_replace(['dia_semana' => 1, 'hora_inicio' => '08:00', 'hora_fin' => '12:00'], $changes))
        ->assertUnprocessable()->assertJsonValidationErrors($field);
    $this->assertDatabaseCount('availability_slots', 0);
})->with([
    'weekday missing' => [['dia_semana' => null], 'dia_semana'],
    'weekday zero' => [['dia_semana' => 0], 'dia_semana'],
    'weekday eight' => [['dia_semana' => 8], 'dia_semana'],
    'weekday fraction' => [['dia_semana' => 1.5], 'dia_semana'],
    'start missing' => [['hora_inicio' => null], 'hora_inicio'],
    'end missing' => [['hora_fin' => null], 'hora_fin'],
    'start format' => [['hora_inicio' => '8:00'], 'hora_inicio'],
    'end format' => [['hora_fin' => '24:00'], 'hora_fin'],
    'seconds disallowed' => [['hora_fin' => '12:00:00'], 'hora_fin'],
    'equal hours' => [['hora_fin' => '08:00'], 'hora_fin'],
    'overnight' => [['hora_inicio' => '22:00', 'hora_fin' => '06:00'], 'hora_fin'],
    'duration zero' => [['duracion_minima_minutos' => 0], 'duracion_minima_minutos'],
    'duration null' => [['duracion_minima_minutos' => null], 'duracion_minima_minutos'],
    'duration fraction' => [['duracion_minima_minutos' => 1.5], 'duracion_minima_minutos'],
    'duration exceeds interval' => [['duracion_minima_minutos' => 241], 'duracion_minima_minutos'],
    'duration too large' => [['duracion_minima_minutos' => 1440], 'duracion_minima_minutos'],
    'notice negative' => [['aviso_previo_horas' => -1], 'aviso_previo_horas'],
    'notice null' => [['aviso_previo_horas' => null], 'aviso_previo_horas'],
    'notice fraction' => [['aviso_previo_horas' => 0.5], 'aviso_previo_horas'],
    'notice exceeds year' => [['aviso_previo_horas' => 8761], 'aviso_previo_horas'],
    'long notes' => [['observaciones' => str_repeat('a', 2001)], 'observaciones'],
    'client timezone' => [['zona_horaria' => 'UTC'], 'zona_horaria'],
]);

it('accepts a one minute block with an explicit one minute minimum', function () {
    $user = availabilityCarer();
    $this->actingAs($user, 'web')->postJson('/api/v1/profile/availability-slots', [
        'dia_semana' => 7, 'hora_inicio' => '23:58', 'hora_fin' => '23:59', 'duracion_minima_minutos' => 1,
    ])->assertCreated()->assertJsonPath('data.duracion_minima_minutos', 1);
    $this->assertDatabaseHas('availability_slots', ['profile_id' => $user->profile->id, 'duracion_minima_minutos' => 1]);
});
