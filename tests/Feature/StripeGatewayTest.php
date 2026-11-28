<?php

use App\Services\StripeGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

uses(RefreshDatabase::class);

it('refuses live Stripe keys before making a request', function () {
    config(['services.stripe.secret' => 'sk_live_example']);
    Http::fake();
    try {
        app(StripeGateway::class)->request('POST', 'checkout/sessions');
        $this->fail('Expected rejection of the live key.');
    } catch (ValidationException) {
        Http::assertNothingSent();
    }
});

it('sends test requests with the supplied idempotency key', function () {
    config(['services.stripe.secret' => 'sk_test_example']);
    Http::fake(['api.stripe.com/*' => Http::response(['id' => 'cs_test_123'], 200)]);
    expect(app(StripeGateway::class)->request('POST', 'checkout/sessions', ['mode' => 'payment'], 'attempt-123'))
        ->toMatchArray(['id' => 'cs_test_123']);
    Http::assertSent(fn ($request) => $request->hasHeader('Idempotency-Key', 'attempt-123')
        && $request->hasHeader('Authorization', 'Bearer sk_test_example')
        && $request['mode'] === 'payment');
});

it('accepts signed test events and rejects forged, expired, or live events', function () {
    config(['services.stripe.webhook_secret' => 'whsec_example']);
    $gateway = app(StripeGateway::class);
    $body = json_encode(['livemode' => false, 'type' => 'checkout.session.completed']);
    $timestamp = time();
    $signature = hash_hmac('sha256', $timestamp.'.'.$body, 'whsec_example');
    expect($gateway->verifyEvent($body, 't='.$timestamp.',v1='.$signature)['type'])->toBe('checkout.session.completed');
    foreach ([
        [$body, 't='.$timestamp.',v1=invalid'],
        [$body, 't='.($timestamp - 301).',v1='.hash_hmac('sha256', ($timestamp - 301).'.'.$body, 'whsec_example')],
        [$live = json_encode(['livemode' => true]), 't='.$timestamp.',v1='.hash_hmac('sha256', $timestamp.'.'.$live, 'whsec_example')],
    ] as [$payload, $header]) {
        try {
            $gateway->verifyEvent($payload, $header);
            $this->fail('Expected invalid webhook rejection.');
        } catch (HttpException $exception) {
            expect($exception->getStatusCode())->toBe(400);
        }
    }
});
