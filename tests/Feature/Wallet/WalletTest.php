<?php

declare(strict_types=1);

use App\Exceptions\InsufficientFundsException;
use App\Models\User;
use App\Services\Wallet\WalletService;

it('starts a driver on a zero balance', function () {
    $driver = driverAt(500);
    actingAsApi($driver);

    $this->getJson(apiV1('wallet'))
        ->assertOk()
        ->assertJsonPath('data.balance_minor', 0)
        ->assertJsonPath('data.currency', 'USD')
        ->assertJsonCount(0, 'data.transactions');
});

it('credits a driver and keeps a ledger entry per movement', function () {
    $driver = driverAt(500);
    /** @var WalletService $wallets */
    $wallets = app(WalletService::class);

    $wallets->credit($driver, 720, 'trip', 42, 'Earnings for trip #42');
    $wallets->credit($driver, 280, 'bonus', 7, 'Weekly streak bonus');

    actingAsApi($driver);

    $this->getJson(apiV1('wallet'))
        ->assertOk()
        ->assertJsonPath('data.balance_minor', 1000)
        ->assertJsonCount(2, 'data.transactions')
        ->assertJsonPath('data.transactions.0.amount_minor', 280)
        ->assertJsonPath('data.transactions.0.balance_after_minor', 1000)
        ->assertJsonPath('data.transactions.1.type', 'credit');

    $this->assertDatabaseCount('wallet_transactions', 2);
});

it('credits the same reference only once', function () {
    $driver = driverAt(500);
    /** @var WalletService $wallets */
    $wallets = app(WalletService::class);

    $first = $wallets->credit($driver, 720, 'trip', 42, 'Earnings for trip #42');
    $replay = $wallets->credit($driver, 720, 'trip', 42, 'Earnings for trip #42');

    expect($replay->id)->toBe($first->id)
        ->and($driver->wallet->refresh()->balance_minor)->toBe(720);

    $this->assertDatabaseCount('wallet_transactions', 1);
});

it('debits a driver and refuses to go below zero', function () {
    $driver = driverAt(500);
    /** @var WalletService $wallets */
    $wallets = app(WalletService::class);

    $wallets->credit($driver, 500, 'topup', 1, 'Top up');
    $wallets->debit($driver, 200, 'payout', 1, 'Bank payout');

    expect($driver->wallet->refresh()->balance_minor)->toBe(300);

    expect(fn () => $wallets->debit($driver, 400, 'payout', 2, 'Bank payout'))
        ->toThrow(InsufficientFundsException::class);

    expect($driver->wallet->refresh()->balance_minor)->toBe(300);
    $this->assertDatabaseCount('wallet_transactions', 2);
});

it('lists wallet transactions newest first with pagination', function () {
    $driver = driverAt(500);
    /** @var WalletService $wallets */
    $wallets = app(WalletService::class);

    foreach (range(1, 3) as $tripId) {
        $wallets->credit($driver, 100 * $tripId, 'trip', $tripId, "Earnings for trip #{$tripId}");
    }

    actingAsApi($driver);

    $response = $this->getJson(apiV1('wallet/transactions'))
        ->assertOk()
        ->assertJsonCount(3, 'data')
        ->assertJsonPath('meta.total', 3);

    expect($response->json('data.0.amount_minor'))->toBe(300)
        ->and($response->json('data.0.reference'))->toBe(['type' => 'trip', 'id' => 3]);
});

it('does not hand a rider a wallet balance they do not have', function () {
    $user = User::factory()->rider()->create();
    actingAsApi($user);

    $this->getJson(apiV1('wallet'))->assertOk()->assertJsonPath('data.balance_minor', 0);
});
