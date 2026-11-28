<?php

use App\BookingStatus;
use App\Services\BookingManager;
use App\UserRole;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-01 12:00:00', 'UTC'));
});

it('creates and lists private bookings through a web session or mobile token', function (string $authentication) {
    $s = bookingScenario();
    if ($authentication === 'token') {
        $this->withToken($s['customer']->createToken('phone')->plainTextToken);
    } else {
        $this->withHeader('Origin', 'http://localhost:5173')->actingAs($s['customer'], 'web');
    }
    $url = '/api/v1/bookings';
    $id = $this->postJson($url, bookingPayload($s))->assertCreated()
        ->assertJsonPath('data.estado', 'pendiente')->assertJsonPath('data.precio_hora', '20.01')
        ->assertJsonPath('data.precio_total', '30.02')->assertJsonPath('data.moneda', 'EUR')
        ->assertJsonPath('data.hora_fin', '10:30')->assertJsonPath('data.zona_horaria', 'America/Bogota')
        ->assertJsonPath('data.starts_at', '2026-11-02T14:00:00.000000Z')
        ->assertJsonPath('data.ends_at', '2026-11-02T15:30:00.000000Z')
        ->assertJsonPath('data.customer.id', $s['customer']->id)->assertJsonMissingPath('data.customer.email')
        ->assertJsonMissingPath('data.carer.email')->assertJsonMissingPath('data.carer.profile')->json('data.id');
    $this->assertDatabaseHas('bookings', ['id' => $id, 'customer_user_id' => $s['customer']->id, 'carer_user_id' => $s['carer']->id,
        'precio_total' => '30.02', 'starts_at' => '2026-11-02 14:00:00', 'notas' => 'Instrucciones privadas']);
    $this->getJson("$url/$id")->assertOk()->assertJsonPath('data.direccion_servicio', 'Dirección privada del servicio');
    $this->getJson($url)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('meta.total', 1);
})->with(['session', 'token']);

it('calculates rounded offer prices and preserves snapshots after editing or deleting the service', function () {
    $s = bookingScenario();
    $s['service']->update(['oferta_activa' => true, 'precio_oferta' => '16.67']);
    $this->actingAs($s['customer'], 'web');
    $id = $this->postJson('/api/v1/bookings', bookingPayload($s))->assertCreated()
        ->assertJsonPath('data.precio_hora', '16.67')->assertJsonPath('data.precio_total', '25.01')->json('data.id');
    $s['service']->update(['precio_hora' => 100, 'precio_oferta' => 90, 'descripcion' => 'Nueva descripción']);
    $this->getJson('/api/v1/bookings/'.$id)->assertJsonPath('data.precio_hora', '16.67')
        ->assertJsonPath('data.precio_total', '25.01')->assertJsonPath('data.descripcion_servicio', 'Acompañamiento');
    $s['service']->delete();
    $s['carer']->profile->delete();
    $this->getJson('/api/v1/bookings/'.$id)->assertOk()->assertJsonPath('data.carer_service_id', null)
        ->assertJsonPath('data.carer_profile_id', null)->assertJsonPath('data.tipo_servicio', 'ninos')->assertJsonPath('data.precio_total', '25.01');
    $this->assertDatabaseCount('bookings', 1);
});

it('ignores disabled offers and uses exact integer rounding at tariff boundaries', function (string $price, int $duration, string $total) {
    $s = bookingScenario();
    $s['service']->update(['precio_hora' => $price, 'precio_oferta' => '0.01', 'oferta_activa' => false]);
    $s['slot']->update(['hora_inicio' => '00:00', 'hora_fin' => '23:59', 'duracion_minima_minutos' => 1]);
    $this->actingAs($s['customer'], 'web')->postJson('/api/v1/bookings', bookingPayload($s, ['hora_inicio' => '00:00', 'duracion_minutos' => $duration]))
        ->assertCreated()->assertJsonPath('data.precio_hora', $price)->assertJsonPath('data.precio_total', $total);
    $this->assertDatabaseHas('bookings', ['precio_total' => $total]);
})->with([
    ['0.01', 30, '0.01'], ['20.01', 30, '10.01'], ['99999999.99', 1439, '2398333333.09'],
]);

it('validates future time using Bogota even when the UTC calendar is on the next day', function () {
    $s = bookingScenario();
    $this->travelTo(CarbonImmutable::parse('2026-11-03 01:00:00', 'UTC'));
    $s['slot']->update(['hora_fin' => '23:59']);
    $this->actingAs($s['customer'], 'web')->postJson('/api/v1/bookings', bookingPayload($s, ['hora_inicio' => '21:00']))
        ->assertCreated()->assertJsonPath('data.starts_at', '2026-11-03T02:00:00.000000Z');
});

it('rejects invalid intervals minimum duration and insufficient notice without storing a booking', function (array $changes, array $slotChanges, string $field) {
    $s = bookingScenario();
    $s['slot']->forceFill($slotChanges)->save();
    $this->actingAs($s['customer'], 'web')->postJson('/api/v1/bookings', bookingPayload($s, $changes))
        ->assertUnprocessable()->assertJsonValidationErrors($field);
    $this->assertDatabaseCount('bookings', 0);
})->with([
    'past date' => [['fecha_servicio' => '2026-10-26'], [], 'fecha_servicio'],
    'wrong weekday' => [['fecha_servicio' => '2026-11-03'], [], 'hora_inicio'],
    'before block' => [['hora_inicio' => '07:30'], [], 'hora_inicio'],
    'after block' => [['hora_inicio' => '19:00'], [], 'hora_inicio'],
    'minimum duration' => [['duracion_minutos' => 30], [], 'duracion_minutos'],
    'notice' => [[], ['aviso_previo_horas' => 27], 'fecha_servicio'],
    'overnight' => [['hora_inicio' => '23:00'], [], 'duracion_minutos'],
    'timezone mismatch' => [[], ['zona_horaria' => 'UTC'], 'hora_inicio'],
]);

it('accepts the exact notice and availability boundaries', function () {
    $s = bookingScenario();
    $s['slot']->update(['aviso_previo_horas' => 24]);
    $this->travelTo(CarbonImmutable::parse('2026-11-01 13:00:00', 'UTC'));
    $this->actingAs($s['customer'], 'web')->postJson('/api/v1/bookings', bookingPayload($s, ['hora_inicio' => '08:00', 'duracion_minutos' => 720]))
        ->assertCreated()->assertJsonPath('data.hora_fin', '20:00');
});

it('rejects a request spanning two adjacent availability blocks', function () {
    $s = bookingScenario();
    $s['slot']->update(['hora_fin' => '10:00']);
    $s['carer']->profile->availabilitySlots()->create(['dia_semana' => 1, 'hora_inicio' => '10:00', 'hora_fin' => '12:00']);
    $this->actingAs($s['customer'], 'web')->postJson('/api/v1/bookings', bookingPayload($s))
        ->assertUnprocessable()->assertJsonValidationErrors('hora_inicio');
    $this->assertDatabaseCount('bookings', 0);
});

it('returns 422 for invalid booking fields', function (array $changes, string $field) {
    $s = bookingScenario();
    $this->actingAs($s['customer'], 'web')->postJson('/api/v1/bookings', bookingPayload($s, $changes))
        ->assertUnprocessable()->assertJsonValidationErrors($field);
    $this->assertDatabaseCount('bookings', 0);
})->with([
    [['carer_profile_id' => null], 'carer_profile_id'], [['carer_service_id' => null], 'carer_service_id'],
    [['fecha_servicio' => '2026-02-30'], 'fecha_servicio'], [['fecha_servicio' => 'tomorrow'], 'fecha_servicio'],
    [['hora_inicio' => '9:00'], 'hora_inicio'], [['hora_inicio' => '24:00'], 'hora_inicio'],
    [['duracion_minutos' => 29], 'duracion_minutos'], [['duracion_minutos' => 1440], 'duracion_minutos'],
    [['duracion_minutos' => 90.5], 'duracion_minutos'], [['direccion_servicio' => null], 'direccion_servicio'],
    [['direccion_servicio' => str_repeat('a', 256)], 'direccion_servicio'], [['notas' => str_repeat('a', 1001)], 'notas'],
]);

it('rejects client controlled identities totals states and timestamps even with null', function (string $field) {
    $s = bookingScenario();
    $this->actingAs($s['customer'], 'web')->postJson('/api/v1/bookings', bookingPayload($s, [$field => null]))
        ->assertUnprocessable()->assertJsonValidationErrors($field);
    $this->assertDatabaseCount('bookings', 0);
})->with(['id', 'user_id', 'profile_id', 'customer_user_id', 'carer_user_id', 'estado', 'precio_hora', 'precio_total', 'moneda',
    'zona_horaria', 'tipo_servicio', 'descripcion_servicio', 'starts_at', 'ends_at', 'hora_fin', 'respondida_en',
    'cancelada_en', 'iniciada_en', 'completada_en', 'payment_required', 'paid_at', 'motivo_cancelacion', 'motivo_rechazo']);

it('returns 404 for absent profiles services or mismatched service ownership', function (string $case) {
    $s = bookingScenario();
    $payload = bookingPayload($s);
    match ($case) {
        'profile' => $payload['carer_profile_id'] = 999999,
        'service' => $payload['carer_service_id'] = 999999,
        'owner' => $payload['carer_profile_id'] = bookingScenario()['carer']->profile->id,
        'customer profile' => $s['customer']->profile->delete(),
        'wrong role' => $s['carer']->forceFill(['role' => UserRole::Customer])->save(),
    };
    $this->actingAs($s['customer'], 'web')->postJson('/api/v1/bookings', $payload)->assertNotFound();
    $this->assertDatabaseCount('bookings', 0);
})->with(['profile', 'service', 'owner', 'customer profile', 'wrong role']);

it('returns 422 for an inactive service', function () {
    $s = bookingScenario();
    $s['service']->update(['estado' => 'inactivo']);
    $this->actingAs($s['customer'], 'web')->postJson('/api/v1/bookings', bookingPayload($s))->assertUnprocessable()->assertJsonValidationErrors('carer_service_id');
    $this->assertDatabaseCount('bookings', 0);
});

it('returns 401 for all booking operations without authentication', function () {
    $this->getJson('/api/v1/bookings')->assertUnauthorized();
    $this->postJson('/api/v1/bookings', [])->assertUnauthorized();
    $this->getJson('/api/v1/bookings/1')->assertUnauthorized();
    foreach (['accept', 'reject', 'cancel', 'start', 'complete'] as $action) {
        $this->postJson('/api/v1/bookings/1/'.$action)->assertUnauthorized();
    }
});

it('allows only customers to create and denies administrators any booking access', function (UserRole $role) {
    $s = bookingScenario();
    $user = bookingUser($role);
    $this->actingAs($user, 'web')->postJson('/api/v1/bookings', bookingPayload($s))->assertForbidden();
    if ($role === UserRole::Admin) {
        $this->getJson('/api/v1/bookings')->assertForbidden();
        $this->getJson('/api/v1/bookings/1')->assertForbidden();
        $this->postJson('/api/v1/bookings/1/accept')->assertForbidden();
    }
    $this->assertDatabaseCount('bookings', 0);
})->with([UserRole::Carer, UserRole::Admin]);

it('lists only the current participants bookings and hides unrelated booking details', function (UserRole $role, string $authentication) {
    $s = bookingScenario();
    $booking = app(BookingManager::class)->create($s['customer'], bookingPayload($s));
    $actor = $role === UserRole::Customer ? $s['customer'] : $s['carer'];
    $other = bookingUser($role);
    $this->actingAs($other, 'web');
    $this->getJson('/api/v1/bookings?customer_user_id='.$actor->id)->assertJsonCount(0, 'data');
    $this->getJson('/api/v1/bookings/'.$booking->id)->assertNotFound();
    foreach (['accept', 'reject', 'cancel', 'start', 'complete'] as $action) {
        $this->postJson('/api/v1/bookings/'.$booking->id.'/'.$action)->assertNotFound();
    }
    app('auth')->forgetGuards();
    if ($authentication === 'token') {
        $this->withToken($actor->createToken('phone')->plainTextToken);
    } else {
        $this->actingAs($actor, 'web');
    }
    $this->getJson('/api/v1/bookings')->assertOk()->assertJsonCount(1, 'data');
    $this->getJson('/api/v1/bookings/'.$booking->id)->assertOk();
    expect($booking->fresh()->estado)->toBe(BookingStatus::Pending);
})->with([UserRole::Customer, UserRole::Carer])->with(['session', 'token']);

it('paginates and filters the own booking list by state in stable date order', function () {
    $s = bookingScenario();
    $manager = app(BookingManager::class);
    $first = $manager->create($s['customer'], bookingPayload($s));
    $second = $manager->create($s['customer'], bookingPayload($s, ['hora_inicio' => '11:00']));
    $manager->transition($s['carer'], (string) $first->id, 'reject', 'No disponible');
    $this->actingAs($s['customer'], 'web');
    $this->getJson('/api/v1/bookings?per_page=1')->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $second->id)->assertJsonPath('meta.total', 2);
    $this->getJson('/api/v1/bookings?per_page=1&page=2')->assertJsonPath('data.0.id', $first->id);
    $this->getJson('/api/v1/bookings?estado=rechazada')->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $first->id);
});

it('returns 422 for invalid list filters', function (string $query, string $field) {
    $this->actingAs(bookingUser(UserRole::Customer), 'web')->getJson('/api/v1/bookings?'.$query)
        ->assertUnprocessable()->assertJsonValidationErrors($field);
})->with([['estado=otro', 'estado'], ['per_page=51', 'per_page'], ['per_page=0', 'per_page'], ['page=0', 'page'], ['page=1.5', 'page']]);

it('blocks overlapping pending accepted and ongoing reservations for either participant', function (BookingStatus $state, string $participant) {
    $s = bookingScenario();
    $manager = app(BookingManager::class);
    $first = $manager->create($s['customer'], bookingPayload($s));
    $first->estado = $state;
    $first->save();
    $next = bookingScenario();
    if ($participant === 'customer') {
        $next['customer'] = $s['customer'];
    } else {
        $next['carer'] = $s['carer'];
        $next['service'] = $s['service'];
    }
    $this->actingAs($next['customer'], 'web')->postJson('/api/v1/bookings', bookingPayload($next, ['hora_inicio' => '10:00']))
        ->assertUnprocessable()->assertJsonValidationErrors('hora_inicio');
    $this->assertDatabaseCount('bookings', 1);
})->with([BookingStatus::Pending, BookingStatus::Accepted, BookingStatus::InProgress])->with(['customer', 'carer']);

it('rejects every shape of overlapping reservation interval', function (string $time, int $duration) {
    $s = bookingScenario();
    app(BookingManager::class)->create($s['customer'], bookingPayload($s));
    $this->actingAs($s['customer'], 'web')->postJson('/api/v1/bookings', bookingPayload($s, ['hora_inicio' => $time, 'duracion_minutos' => $duration]))
        ->assertUnprocessable()->assertJsonValidationErrors('hora_inicio');
    $this->assertDatabaseCount('bookings', 1);
})->with([['09:00', 90], ['08:00', 120], ['08:00', 180], ['09:15', 60], ['10:00', 90]]);

it('allows adjacent reservations and the same local hours on a different date', function () {
    $s = bookingScenario();
    app(BookingManager::class)->create($s['customer'], bookingPayload($s));
    $this->actingAs($s['customer'], 'web');
    $this->postJson('/api/v1/bookings', bookingPayload($s, ['hora_inicio' => '08:00', 'duracion_minutos' => 60]))->assertCreated();
    $this->postJson('/api/v1/bookings', bookingPayload($s, ['hora_inicio' => '10:30']))->assertCreated();
    $this->postJson('/api/v1/bookings', bookingPayload($s, ['fecha_servicio' => '2026-11-09']))->assertCreated();
    $this->assertDatabaseCount('bookings', 4);
});

it('releases the interval after rejection cancellation or completion', function (BookingStatus $state) {
    $s = bookingScenario();
    $first = app(BookingManager::class)->create($s['customer'], bookingPayload($s));
    $first->estado = $state;
    $first->save();
    $this->actingAs($s['customer'], 'web')->postJson('/api/v1/bookings', bookingPayload($s))->assertCreated();
    $this->assertDatabaseCount('bookings', 2);
})->with([BookingStatus::Rejected, BookingStatus::Cancelled, BookingStatus::Completed]);

it('explains when the customer needs to create their profile before booking', function () {
    $scenario = bookingScenario();
    $scenario['customer']->profile()->delete();

    $this->actingAs($scenario['customer'], 'web')
        ->postJson('/api/v1/bookings', bookingPayload($scenario))
        ->assertNotFound()
        ->assertJsonPath('message', 'Completa y guarda tu perfil de familia antes de solicitar una reserva.');
});
