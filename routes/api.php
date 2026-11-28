<?php

use App\Http\Controllers\AddressController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\AvailabilitySlotController;
use App\Http\Controllers\BookingController;
use App\Http\Controllers\BookingPaymentController;
use App\Http\Controllers\CareRecipientController;
use App\Http\Controllers\CarerServiceController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ProfileDocumentController;
use App\Http\Controllers\PublicCarerController;
use App\Http\Controllers\RegisterController;
use Illuminate\Support\Facades\Route;

Route::post('/stripe/webhook', [BookingPaymentController::class, 'webhook']);

Route::post('/register', RegisterController::class)->middleware('throttle:5,1')->name('api.register');

Route::post('/login', [AuthController::class, 'login'])->middleware(['web', 'throttle:5,1'])->name('api.login');
Route::post('/tokens', [AuthController::class, 'token'])->middleware('throttle:5,1')->name('api.tokens');

Route::get('/carers', [PublicCarerController::class, 'index'])->middleware('throttle:60,1');
Route::get('/carers/{carer}', [PublicCarerController::class, 'show'])->whereNumber('carer')->middleware('throttle:60,1');

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/user', [AuthController::class, 'user'])->name('api.user');
    Route::post('/logout', [AuthController::class, 'logout'])->name('api.logout');

    Route::middleware('role:carer')->group(function () {
        Route::get('/profile/documents', [ProfileDocumentController::class, 'index']);
        Route::post('/profile/documents', [ProfileDocumentController::class, 'store'])->middleware('throttle:10,1');
        Route::get('/profile/documents/{document}', [ProfileDocumentController::class, 'show']);
        Route::get('/profile/documents/{document}/download', [ProfileDocumentController::class, 'download']);
        Route::delete('/profile/documents/{document}', [ProfileDocumentController::class, 'destroy']);
        Route::post('/profile/services/toggle', [CarerServiceController::class, 'toggle']);
        Route::get('/profile/services', [CarerServiceController::class, 'index']);
        Route::post('/profile/services', [CarerServiceController::class, 'store']);
        Route::get('/profile/services/{service}', [CarerServiceController::class, 'show']);
        Route::patch('/profile/services/{service}', [CarerServiceController::class, 'update']);
        Route::delete('/profile/services/{service}', [CarerServiceController::class, 'destroy']);
        Route::get('/profile/availability-slots', [AvailabilitySlotController::class, 'index']);
        Route::post('/profile/availability-slots', [AvailabilitySlotController::class, 'store']);
        Route::get('/profile/availability-slots/{availabilitySlot}', [AvailabilitySlotController::class, 'show']);
        Route::patch('/profile/availability-slots/{availabilitySlot}', [AvailabilitySlotController::class, 'update']);
        Route::delete('/profile/availability-slots/{availabilitySlot}', [AvailabilitySlotController::class, 'destroy']);
    });

    Route::post('/bookings/{booking}/checkout', [BookingPaymentController::class, 'checkout'])->whereNumber('booking')->middleware(['role:customer', 'throttle:10,1']);
    Route::post('/bookings/{booking}/payment/sync', [BookingPaymentController::class, 'sync'])->whereNumber('booking')->middleware(['role:customer', 'throttle:20,1']);
    Route::post('/bookings', [BookingController::class, 'store'])->middleware(['role:customer', 'throttle:20,1']);
    Route::middleware('role:customer,carer')->group(function () {
        Route::get('/bookings', [BookingController::class, 'index']);
        Route::get('/bookings/{booking}', [BookingController::class, 'show'])->whereNumber('booking');
        Route::post('/bookings/{booking}/{action}', [BookingController::class, 'transition'])
            ->whereNumber('booking')->whereIn('action', ['accept', 'reject', 'cancel', 'start', 'complete']);
        Route::get('/profile/care-recipients', [CareRecipientController::class, 'index']);
        Route::post('/profile/care-recipients', [CareRecipientController::class, 'store']);
        Route::get('/profile/care-recipients/{careRecipient}', [CareRecipientController::class, 'show']);
        Route::patch('/profile/care-recipients/{careRecipient}', [CareRecipientController::class, 'update']);
        Route::delete('/profile/care-recipients/{careRecipient}', [CareRecipientController::class, 'destroy']);
        Route::get('/profile/addresses', [AddressController::class, 'index']);
        Route::post('/profile/addresses', [AddressController::class, 'store']);
        Route::get('/profile/addresses/{address}', [AddressController::class, 'show']);
        Route::patch('/profile/addresses/{address}', [AddressController::class, 'update']);
        Route::delete('/profile/addresses/{address}', [AddressController::class, 'destroy']);
        Route::get('/profile', [ProfileController::class, 'show'])->name('api.profile.show');
        Route::patch('/profile', [ProfileController::class, 'update'])->name('api.profile.update');
    });
});
