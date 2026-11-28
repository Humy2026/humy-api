<?php

namespace App\Http\Controllers;

use App\Services\BookingPayments;
use App\Services\StripeGateway;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BookingPaymentController extends Controller
{
    public function checkout(Request $request, string $booking, BookingPayments $payments): JsonResponse
    {
        return response()->json(['data' => ['url' => $payments->checkout($request->user(), (int) $booking)]]);
    }

    public function sync(Request $request, string $booking, BookingPayments $payments): JsonResponse
    {
        return response()->json(['data' => ['status' => $payments->sync($request->user(), (int) $booking)]]);
    }

    public function webhook(Request $request, StripeGateway $stripe, BookingPayments $payments): JsonResponse
    {
        $event = $stripe->verifyEvent($request->getContent(), $request->header('Stripe-Signature', ''));
        if (in_array($event['type'] ?? null, ['checkout.session.completed', 'checkout.session.async_payment_succeeded', 'checkout.session.expired'], true)) {
            $object = $event['data']['object'] ?? null;
            abort_unless(is_array($object), 400);
            $payments->receiveSession($object);
        }

        return response()->json(['received' => true]);
    }
}
