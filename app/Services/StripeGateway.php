<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

class StripeGateway
{
    public function request(string $method, string $path, array $data = [], ?string $idempotencyKey = null): array
    {
        $key = config('services.stripe.secret');
        if (! is_string($key) || ! str_starts_with($key, 'sk_test_')) {
            throw ValidationException::withMessages(['payment' => 'Los pagos de prueba todavía no están configurados.']);
        }

        try {
            $response = Http::withToken($key)->asForm()->acceptJson()
                ->connectTimeout(5)->timeout(20)
                ->withHeaders(array_filter([
                    'Stripe-Version' => '2025-02-24.acacia',
                    'Idempotency-Key' => $idempotencyKey,
                ]))
                ->send($method, 'https://api.stripe.com/v1/'.$path,
                    $method === 'GET' ? ['query' => $data] : ['form_params' => $data]);
        } catch (ConnectionException) {
            throw ValidationException::withMessages(['payment' => 'No pudimos conectar con Stripe. Inténtalo nuevamente.']);
        }

        if (! $response->successful()) {
            // Do not expose credentials, provider payloads or card details to the browser/logs.
            throw ValidationException::withMessages(['payment' => 'Stripe no pudo procesar la operación. Inténtalo nuevamente.']);
        }

        return $response->json();
    }

    public function verifyEvent(string $body, string $signature): array
    {
        $secret = config('services.stripe.webhook_secret');
        abort_unless(is_string($secret) && str_starts_with($secret, 'whsec_'), 503);
        $timestamp = null;
        $signatures = [];
        foreach (explode(',', $signature) as $part) {
            [$key, $value] = array_pad(explode('=', trim($part), 2), 2, '');
            if ($key === 't' && ctype_digit($value)) {
                $timestamp = (int) $value;
            }
            if ($key === 'v1') {
                $signatures[] = $value;
            }
        }
        abort_unless($timestamp !== null && abs(time() - $timestamp) <= 300, 400);
        $expected = hash_hmac('sha256', $timestamp.'.'.$body, $secret);
        abort_unless(collect($signatures)->contains(fn ($value) => hash_equals($expected, $value)), 400);
        $event = json_decode($body, true);
        abort_unless(is_array($event) && ($event['livemode'] ?? null) === false, 400);

        return $event;
    }
}
