<?php

use App\BookingStatus;
use App\Services\BookingManager;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-01 12:00:00', 'UTC'));
});

it('accepts starts and completes a reservation with persisted timestamps through sessions and tokens', function (string $authentication) {
    $s = bookingScenario();
    $booking = app(BookingManager::class)->create($s['customer'], bookingPayload($s));
    if ($authentication === 'token') {
        $this->withToken($s['carer']->createToken('phone')->plainTextToken);
    } else {
        $this->withHeader('Origin', 'http://localhost:5173')->actingAs($s['carer'], 'web');
    }
    $url = '/api/v1/bookings/'.$booking->id;
    $this->postJson($url.'/accept')->assertOk()->assertJsonPath('data.estado', 'aceptada')
        ->assertJsonPath('data.respondida_en', '2026-11-01T12:00:00.000000Z');
    $this->assertDatabaseHas('bookings', ['id' => $booking->id, 'estado' => 'aceptada', 'respondida_en' => '2026-11-01 12:00:00']);
    $this->travelTo(CarbonImmutable::parse('2026-11-02 14:00:00', 'UTC'));
    $this->postJson($url.'/start')->assertOk()->assertJsonPath('data.estado', 'en_curso')
        ->assertJsonPath('data.iniciada_en', '2026-11-02T14:00:00.000000Z');
    $this->travelTo(CarbonImmutable::parse('2026-11-02 15:00:00', 'UTC'));
    $this->postJson($url.'/complete')->assertOk()->assertJsonPath('data.estado', 'completada')
        ->assertJsonPath('data.completada_en', '2026-11-02T15:00:00.000000Z')->assertJsonPath('data.precio_total', '30.02');
    $this->assertDatabaseHas('bookings', ['id' => $booking->id, 'estado' => 'completada', 'iniciada_en' => '2026-11-02 14:00:00',
        'completada_en' => '2026-11-02 15:00:00', 'duracion_minutos' => 90]);
})->with(['session', 'token']);

it('allows the customer to cancel pending or accepted bookings with an optional reason', function (BookingStatus $state, string $authentication) {
    $s = bookingScenario();
    $manager = app(BookingManager::class);
    $booking = $manager->create($s['customer'], bookingPayload($s));
    if ($state === BookingStatus::Accepted) {
        $manager->transition($s['carer'], (string) $booking->id, 'accept', null);
    }
    if ($authentication === 'token') {
        $this->withToken($s['customer']->createToken('phone')->plainTextToken);
    } else {
        $this->actingAs($s['customer'], 'web');
    }
    $this->postJson('/api/v1/bookings/'.$booking->id.'/cancel', ['motivo_cancelacion' => 'Cambio de planes'])
        ->assertOk()->assertJsonPath('data.estado', 'cancelada')->assertJsonPath('data.motivo_cancelacion', 'Cambio de planes');
    $this->assertDatabaseHas('bookings', ['id' => $booking->id, 'estado' => 'cancelada', 'cancelada_en' => '2026-11-01 12:00:00']);
})->with([BookingStatus::Pending, BookingStatus::Accepted])->with(['session', 'token']);

it('allows a carer to cancel an accepted booking', function () {
    $s = bookingScenario();
    $manager = app(BookingManager::class);
    $booking = $manager->create($s['customer'], bookingPayload($s));
    $manager->transition($s['carer'], (string) $booking->id, 'accept', null);
    $this->actingAs($s['carer'], 'web')->postJson('/api/v1/bookings/'.$booking->id.'/cancel')
        ->assertOk()->assertJsonPath('data.estado', 'cancelada')->assertJsonPath('data.motivo_cancelacion', null);
    $this->assertDatabaseHas('bookings', ['id' => $booking->id, 'estado' => 'cancelada']);
});

it('allows a carer to reject an unanswered booking even after its scheduled start', function () {
    $s = bookingScenario();
    $booking = app(BookingManager::class)->create($s['customer'], bookingPayload($s));
    $this->travelTo(CarbonImmutable::parse('2026-11-03 12:00:00', 'UTC'));
    $this->actingAs($s['carer'], 'web')->postJson('/api/v1/bookings/'.$booking->id.'/reject', ['motivo_rechazo' => 'No disponible'])
        ->assertOk()->assertJsonPath('data.estado', 'rechazada')->assertJsonPath('data.motivo_rechazo', 'No disponible');
    $this->assertDatabaseHas('bookings', ['id' => $booking->id, 'estado' => 'rechazada', 'respondida_en' => '2026-11-03 12:00:00']);
});

it('returns 403 when a customer attempts a carer action', function (string $action) {
    $s = bookingScenario();
    $booking = app(BookingManager::class)->create($s['customer'], bookingPayload($s));
    $this->actingAs($s['customer'], 'web')->postJson('/api/v1/bookings/'.$booking->id.'/'.$action)->assertForbidden();
    expect($booking->fresh()->estado)->toBe(BookingStatus::Pending);
})->with(['accept', 'reject', 'start', 'complete']);

$invalidTransitions = [];
$allowed = [
    'accept' => ['pendiente'], 'reject' => ['pendiente'], 'cancel' => ['aceptada'],
    'start' => ['aceptada'], 'complete' => ['en_curso'],
];
foreach ($allowed as $action => $states) {
    foreach (BookingStatus::cases() as $state) {
        if (! in_array($state->value, $states, true)) {
            $invalidTransitions[$action.' from '.$state->value] = [$action, $state];
        }
    }
}

it('returns 422 for every invalid carer transition without changing state', function (string $action, BookingStatus $state) {
    $s = bookingScenario();
    $booking = app(BookingManager::class)->create($s['customer'], bookingPayload($s));
    $booking->estado = $state;
    $booking->save();
    $this->actingAs($s['carer'], 'web')->postJson('/api/v1/bookings/'.$booking->id.'/'.$action)
        ->assertUnprocessable()->assertJsonValidationErrors('estado');
    expect($booking->fresh()->estado)->toBe($state);
    expect($booking->fresh()->respondida_en)->toBeNull();
})->with($invalidTransitions);

it('returns 422 when a customer cancels a final or ongoing reservation', function (BookingStatus $state) {
    $s = bookingScenario();
    $booking = app(BookingManager::class)->create($s['customer'], bookingPayload($s));
    $booking->estado = $state;
    $booking->save();
    $this->actingAs($s['customer'], 'web')->postJson('/api/v1/bookings/'.$booking->id.'/cancel')
        ->assertUnprocessable()->assertJsonValidationErrors('estado');
    expect($booking->fresh()->estado)->toBe($state);
})->with([BookingStatus::Rejected, BookingStatus::Cancelled, BookingStatus::InProgress, BookingStatus::Completed]);

it('enforces the time boundaries for accepting and cancelling', function (string $action, string $time) {
    $s = bookingScenario();
    $manager = app(BookingManager::class);
    $booking = $manager->create($s['customer'], bookingPayload($s));
    if ($action !== 'accept') {
        $manager->transition($s['carer'], (string) $booking->id, 'accept', null);
    }
    $before = $booking->fresh()->estado;
    $this->travelTo(CarbonImmutable::parse($time, 'UTC'));
    $this->actingAs($s['carer'], 'web')->postJson('/api/v1/bookings/'.$booking->id.'/'.$action)
        ->assertUnprocessable()->assertJsonValidationErrors('estado');
    expect($booking->fresh()->estado)->toBe($before);
})->with([
    ['accept', '2026-11-02 14:00:00'], ['cancel', '2026-11-02 14:00:00'],
]);

it('temporarily allows starting an accepted booking outside its scheduled interval', function (string $time) {
    $scenario = bookingScenario();
    $manager = app(BookingManager::class);
    $booking = $manager->create($scenario['customer'], bookingPayload($scenario));
    $manager->transition($scenario['carer'], (string) $booking->id, 'accept', null);
    $this->travelTo(CarbonImmutable::parse($time, 'UTC'));

    $this->actingAs($scenario['carer'], 'web')->postJson('/api/v1/bookings/'.$booking->id.'/start')
        ->assertOk()->assertJsonPath('data.estado', 'en_curso');
})->with(['2026-11-02 13:59:59', '2026-11-02 15:30:00']);

it('preserves an existing reservation when the caregiver changes service or availability', function () {
    $s = bookingScenario();
    $booking = app(BookingManager::class)->create($s['customer'], bookingPayload($s));
    $s['slot']->delete();
    $s['service']->update(['estado' => 'inactivo', 'precio_hora' => 100]);
    $this->actingAs($s['carer'], 'web')->postJson('/api/v1/bookings/'.$booking->id.'/accept')
        ->assertOk()->assertJsonPath('data.estado', 'aceptada')->assertJsonPath('data.precio_total', '30.02');
});

it('rechecks conflicting reservations when accepting', function () {
    $s = bookingScenario();
    $manager = app(BookingManager::class);
    $booking = $manager->create($s['customer'], bookingPayload($s));
    $copy = $booking->replicate();
    $copy->estado = BookingStatus::Accepted;
    $copy->save();
    $this->actingAs($s['carer'], 'web')->postJson('/api/v1/bookings/'.$booking->id.'/accept')
        ->assertUnprocessable()->assertJsonValidationErrors('hora_inicio');
    expect($booking->fresh()->estado)->toBe(BookingStatus::Pending);
});

it('rejects payload overrides on transition endpoints', function (string $action, array $payload, string $field) {
    $s = bookingScenario();
    $booking = app(BookingManager::class)->create($s['customer'], bookingPayload($s));
    $this->actingAs($s['carer'], 'web')->postJson('/api/v1/bookings/'.$booking->id.'/'.$action, $payload)
        ->assertUnprocessable()->assertJsonValidationErrors($field);
    expect($booking->fresh()->estado)->toBe(BookingStatus::Pending);
})->with([
    ['accept', ['estado' => 'completada'], 'estado'], ['accept', ['precio_total' => 1], 'precio_total'],
    ['reject', ['motivo_rechazo' => str_repeat('a', 501)], 'motivo_rechazo'],
    ['cancel', ['motivo_cancelacion' => str_repeat('a', 501)], 'motivo_cancelacion'],
    ['complete', ['completada_en' => null], 'completada_en'], ['start', ['customer_user_id' => null], 'customer_user_id'],
]);
