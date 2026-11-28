<?php

use App\Models\Booking;
use App\Services\StripeGateway;
use App\UserRole;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-01 12:00:00', 'UTC'));
    config(['services.stripe.required' => true, 'services.stripe.secret' => 'sk_test_example', 'services.stripe.webhook_secret' => 'whsec_test']);
});

function stripeSessionFor(Booking $booking, array $data, string $status = 'open', string $paymentStatus = 'unpaid'): array
{
    return [
        'id' => 'cs_test_123', 'url' => 'https://checkout.stripe.com/c/pay/cs_test_123',
        'livemode' => false, 'mode' => 'payment', 'status' => $status,
        'payment_status' => $paymentStatus, 'payment_intent' => $paymentStatus === 'paid' ? 'pi_test_123' : null,
        'amount_total' => 3002, 'currency' => 'eur', 'client_reference_id' => (string) $booking->id,
        'metadata' => ['booking_payment_id' => $data['metadata']['booking_payment_id']],
    ];
}

it('creates and reuses checkout from a server-calculated amount and blocks unpaid acceptance', function () {
    $scenario = bookingScenario();
    $id = $this->actingAs($scenario['customer'])->postJson('/api/v1/bookings', bookingPayload($scenario))->assertCreated()->json('data.id');
    $booking = Booking::findOrFail($id);
    $this->actingAs($scenario['carer'])->postJson("/api/v1/bookings/$id/accept")->assertUnprocessable()->assertJsonValidationErrors('payment');
    $stripe = Mockery::mock(StripeGateway::class);
    $session = null;
    $stripe->shouldReceive('request')->twice()->andReturnUsing(function ($method, $path, $data = [], $key = null) use ($booking, &$session) {
        if ($method === 'POST') {
            expect($data['line_items'][0]['price_data']['unit_amount'])->toBe(3002)->and($key)->not->toBeNull();

            return $session = stripeSessionFor($booking, $data);
        }

        return $session;
    });
    $this->app->instance(StripeGateway::class, $stripe);
    $this->actingAs($scenario['customer'])->postJson("/api/v1/bookings/$id/checkout")->assertOk()->assertJsonPath('data.url', 'https://checkout.stripe.com/c/pay/cs_test_123');
    $this->postJson("/api/v1/bookings/$id/checkout")->assertOk();
    $this->assertDatabaseCount('booking_payments', 1);
    $this->postJson("/api/v1/bookings/$id/cancel")->assertUnprocessable()->assertJsonValidationErrors('payment');
});

it('confirms a signed webhook and lets the caregiver accept a paid booking', function () {
    $scenario = bookingScenario();
    $id = $this->actingAs($scenario['customer'])->postJson('/api/v1/bookings', bookingPayload($scenario))->assertCreated()->json('data.id');
    $booking = Booking::findOrFail($id);
    $session = null;
    $stripe = Mockery::mock(StripeGateway::class)->makePartial();
    $stripe->shouldReceive('request')->once()->andReturnUsing(function ($method, $path, $data) use ($booking, &$session) {
        return $session = stripeSessionFor($booking, $data);
    });
    $this->app->instance(StripeGateway::class, $stripe);
    $this->postJson("/api/v1/bookings/$id/checkout")->assertOk();
    $session['payment_status'] = 'paid';
    $session['payment_intent'] = 'pi_test_123';
    $session['status'] = 'complete';
    $body = json_encode(['livemode' => false, 'type' => 'checkout.session.completed', 'data' => ['object' => $session]]);
    $timestamp = time();
    $signature = hash_hmac('sha256', $timestamp.'.'.$body, 'whsec_test');
    $this->call('POST', '/api/v1/stripe/webhook', [], [], [], ['HTTP_STRIPE_SIGNATURE' => "t=$timestamp,v1=$signature", 'CONTENT_TYPE' => 'application/json'], $body)->assertOk();
    $this->call('POST', '/api/v1/stripe/webhook', [], [], [], ['HTTP_STRIPE_SIGNATURE' => "t=$timestamp,v1=$signature", 'CONTENT_TYPE' => 'application/json'], $body)->assertOk();
    $this->assertDatabaseHas('booking_payments', ['booking_id' => $id, 'status' => 'paid']);
    $this->actingAs($scenario['carer'])->postJson("/api/v1/bookings/$id/accept")->assertOk();
});

it('does not expose another customer booking to checkout', function () {
    $scenario = bookingScenario();
    $id = $this->actingAs($scenario['customer'])->postJson('/api/v1/bookings', bookingPayload($scenario))->assertCreated()->json('data.id');
    $other = bookingUser(UserRole::Customer);
    $this->actingAs($other)->postJson("/api/v1/bookings/$id/checkout")->assertNotFound();
});

it('confirms payment from Stripe when the customer returns even without a webhook', function () {
    $scenario = bookingScenario();
    $id = $this->actingAs($scenario['customer'])->postJson('/api/v1/bookings', bookingPayload($scenario))->assertCreated()->json('data.id');
    $booking = Booking::findOrFail($id);
    $session = null;
    $stripe = Mockery::mock(StripeGateway::class);
    $stripe->shouldReceive('request')->twice()->andReturnUsing(function ($method, $path, $data = []) use ($booking, &$session) {
        if ($method === 'POST') {
            return $session = stripeSessionFor($booking, $data);
        }
        $session['payment_status'] = 'paid';
        $session['payment_intent'] = 'pi_test_123';
        $session['status'] = 'complete';

        return $session;
    });
    $this->app->instance(StripeGateway::class, $stripe);
    $this->postJson("/api/v1/bookings/$id/checkout")->assertOk();
    $this->postJson("/api/v1/bookings/$id/payment/sync")->assertOk()->assertJsonPath('data.status', 'paid');
    $this->getJson("/api/v1/bookings/$id")->assertJsonPath('data.payment_status', 'paid');
});

it('rejects a Stripe session with the wrong amount without marking it paid', function () {
    $scenario = bookingScenario();
    $id = $this->actingAs($scenario['customer'])->postJson('/api/v1/bookings', bookingPayload($scenario))->assertCreated()->json('data.id');
    $booking = Booking::findOrFail($id);
    $stripe = Mockery::mock(StripeGateway::class);
    $stripe->shouldReceive('request')->once()->andReturnUsing(function ($method, $path, $data) use ($booking) {
        $session = stripeSessionFor($booking, $data, 'complete', 'paid');
        $session['amount_total'] = 1;

        return $session;
    });
    $this->app->instance(StripeGateway::class, $stripe);
    $this->postJson("/api/v1/bookings/$id/checkout")->assertBadRequest();
    $this->assertDatabaseMissing('booking_payments', ['booking_id' => $id, 'status' => 'paid']);
});
