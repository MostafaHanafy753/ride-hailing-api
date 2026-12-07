<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\AcceptTripController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\CancelTripController;
use App\Http\Controllers\Api\V1\CompleteTripController;
use App\Http\Controllers\Api\V1\DriverLocationController;
use App\Http\Controllers\Api\V1\DriverStatusController;
use App\Http\Controllers\Api\V1\FareQuoteController;
use App\Http\Controllers\Api\V1\NearbyDriversController;
use App\Http\Controllers\Api\V1\PaymentWebhookController;
use App\Http\Controllers\Api\V1\StartTripController;
use App\Http\Controllers\Api\V1\TripController;
use App\Http\Controllers\Api\V1\WalletController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {

    Route::post('auth/register', [AuthController::class, 'register'])->name('auth.register');
    Route::post('auth/login', [AuthController::class, 'login'])->name('auth.login');

    // Provider callbacks are authenticated by HMAC signature, not by a token.
    Route::post('webhooks/payments', PaymentWebhookController::class)
        ->middleware('payment.signature')
        ->name('webhooks.payments');

    Route::middleware('auth:sanctum')->group(function (): void {
        Route::get('auth/me', [AuthController::class, 'me'])->name('auth.me');
        Route::post('auth/logout', [AuthController::class, 'logout'])->name('auth.logout');

        Route::get('fare-quotes', FareQuoteController::class)->name('fare-quotes.show');
        Route::get('drivers/nearby', NearbyDriversController::class)->name('drivers.nearby');

        Route::get('trips', [TripController::class, 'index'])->name('trips.index');
        Route::post('trips', [TripController::class, 'store'])->name('trips.store');
        Route::get('trips/{trip}', [TripController::class, 'show'])->name('trips.show');
        Route::post('trips/{trip}/accept', AcceptTripController::class)->name('trips.accept');
        Route::post('trips/{trip}/start', StartTripController::class)->name('trips.start');
        Route::post('trips/{trip}/complete', CompleteTripController::class)->name('trips.complete');
        Route::post('trips/{trip}/cancel', CancelTripController::class)->name('trips.cancel');

        Route::put('driver/location', DriverLocationController::class)->name('driver.location.update');
        Route::put('driver/status', DriverStatusController::class)->name('driver.status.update');

        Route::get('wallet', [WalletController::class, 'show'])->name('wallet.show');
        Route::get('wallet/transactions', [WalletController::class, 'transactions'])->name('wallet.transactions');
    });
});
