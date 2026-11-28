<?php

namespace App\Services;

use App\BookingStatus;
use App\Models\Booking;
use App\Models\BookingPayment;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class BookingPayments
{
    public function __construct(private StripeGateway $stripe) {}

    public function checkout(User $actor, int $id): string
    {
        $key = config('services.stripe.secret');
        if (! is_string($key) || ! str_starts_with($key, 'sk_test_')) {
            throw ValidationException::withMessages(['payment' => 'Los pagos de prueba todavía no están configurados.']);
        }
        $attempt = DB::transaction(function () use ($actor, $id) {
            $booking = Booking::query()->where('customer_user_id', $actor->id)->lockForUpdate()->findOrFail($id);
            $this->ensurePayable($booking);
            $payment = $booking->payments()->latest('id')->first();
            if ($payment && in_array($payment->status, ['paid', 'refund_pending', 'refunded', 'refund_failed'], true)) {
                throw ValidationException::withMessages(['payment' => 'Esta reserva ya tiene un pago registrado.']);
            }
            if (! $payment || $payment->status === 'expired') {
                $payment = $booking->payments()->create([
                    'idempotency_key' => (string) Str::uuid(),
                    'amount' => $this->cents($booking->precio_total),
                    'currency' => strtolower($booking->moneda),
                ]);
            }

            return $payment->id;
        }, 3);

        $result = DB::transaction(function () use ($actor, $id, $attempt) {
            $booking = Booking::query()->where('customer_user_id', $actor->id)->lockForUpdate()->findOrFail($id);
            $this->ensurePayable($booking);
            $payment = BookingPayment::query()->where('booking_id', $id)->lockForUpdate()->findOrFail($attempt);
            if ($payment->status === 'paid') {
                throw ValidationException::withMessages(['payment' => 'Esta reserva ya está pagada.']);
            }
            if (! $payment->stripe_session_id && $payment->created_at->lt(now()->subHours(23))) {
                throw ValidationException::withMessages(['payment' => 'El intento anterior requiere revisión antes de reintentarse.']);
            }
            if ($payment->stripe_session_id) {
                $session = $this->stripe->request('GET', 'checkout/sessions/'.$payment->stripe_session_id);
            } else {
                $frontend = rtrim(config('services.frontend_url'), '/');
                $session = $this->stripe->request('POST', 'checkout/sessions', [
                    'mode' => 'payment',
                    'payment_method_types' => ['card'],
                    'client_reference_id' => (string) $booking->id,
                    'metadata' => ['booking_payment_id' => (string) $payment->id],
                    'line_items' => [[
                        'quantity' => 1,
                        'price_data' => [
                            'currency' => $payment->currency,
                            'unit_amount' => $payment->amount,
                            'product_data' => ['name' => 'Reserva TQIDO #'.$booking->id],
                        ],
                    ]],
                    'expires_at' => min($payment->created_at->copy()->addHours(24)->timestamp, $booking->starts_at->timestamp),
                    'success_url' => $frontend.'/reservas?payment=return&booking='.$booking->id,
                    'cancel_url' => $frontend.'/reservas?payment=cancelled',
                ], $payment->idempotency_key);
            }
            $this->apply($booking, $payment, $session);
            if ($payment->status !== 'open') {
                return ['url' => null, 'status' => $payment->status];
            }
            $url = $session['url'] ?? '';
            abort_unless(is_string($url) && str_starts_with($url, 'https://checkout.stripe.com/'), 502);

            return ['url' => $url, 'status' => 'open'];
        });
        if ($result['status'] === 'expired') {
            return $this->checkout($actor, $id);
        }
        if ($result['url'] === null) {
            throw ValidationException::withMessages(['payment' => 'Esta reserva ya tiene un pago registrado.']);
        }

        return $result['url'];
    }

    public function sync(User $actor, int $id): string
    {
        return DB::transaction(function () use ($actor, $id) {
            $booking = Booking::query()->where('customer_user_id', $actor->id)->lockForUpdate()->findOrFail($id);
            $payment = $booking->payments()->whereNotNull('stripe_session_id')->latest('id')->lockForUpdate()->firstOrFail();
            $session = $this->stripe->request('GET', 'checkout/sessions/'.$payment->stripe_session_id);
            $this->apply($booking, $payment, $session);

            return $payment->status;
        });
    }

    public function receiveSession(array $session): void
    {
        $id = $session['metadata']['booking_payment_id'] ?? null;
        if (! is_string($id) || ! ctype_digit($id)) {
            return;
        }
        $reference = BookingPayment::query()->find($id);
        if (! $reference) {
            return;
        }
        DB::transaction(function () use ($reference, $session): void {
            $booking = Booking::query()->lockForUpdate()->findOrFail($reference->booking_id);
            $payment = BookingPayment::query()->lockForUpdate()->findOrFail($reference->id);
            $this->apply($booking, $payment, $session);
        }, 3);
    }

    private function apply(Booking $booking, BookingPayment $payment, array $session): void
    {
        abort_unless(($session['livemode'] ?? null) === false
            && ($session['mode'] ?? null) === 'payment'
            && (string) ($session['client_reference_id'] ?? '') === (string) $booking->id
            && (string) ($session['metadata']['booking_payment_id'] ?? '') === (string) $payment->id
            && ($session['amount_total'] ?? null) === $payment->amount
            && ($session['currency'] ?? null) === $payment->currency
            && is_string($session['id'] ?? null)
            && (! $payment->stripe_session_id || $payment->stripe_session_id === $session['id']), 400);
        $payment->stripe_session_id = $session['id'];
        if (($session['payment_status'] ?? null) === 'paid') {
            abort_unless(is_string($session['payment_intent'] ?? null), 400);
            if (! in_array($payment->status, ['paid', 'refunded', 'refund_pending', 'refund_failed'], true)) {
                $payment->status = 'paid';
                $payment->stripe_payment_intent_id = $session['payment_intent'];
                $payment->paid_at = now();
            }
        } elseif (! in_array($payment->status, ['paid', 'refunded', 'refund_pending', 'refund_failed'], true)) {
            $payment->status = ($session['status'] ?? null) === 'expired' ? 'expired' : 'open';
        }
        $payment->save();
    }

    private function ensurePayable(Booking $booking): void
    {
        if (! $booking->payment_required || ! in_array($booking->estado, [BookingStatus::Pending, BookingStatus::Accepted], true)
            || $booking->starts_at->lte(now()->addMinutes(31))) {
            throw ValidationException::withMessages(['payment' => 'La reserva no admite pagos o comienza en menos de 31 minutos.']);
        }
        $amount = $this->cents($booking->precio_total);
        if ($booking->moneda !== 'EUR' || $amount < 50 || $amount > 99999999) {
            throw ValidationException::withMessages(['payment' => 'El importe debe estar entre 0,50 y 999.999,99 EUR.']);
        }
    }

    private function cents(string $amount): int
    {
        return (int) str_replace('.', '', $amount);
    }
}
