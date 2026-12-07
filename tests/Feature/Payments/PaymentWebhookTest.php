<?php

declare(strict_types=1);

use App\Enums\TripStatus;
use App\Models\PaymentEvent;
use App\Models\Trip;

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function paymentPayload(int $tripId, array $overrides = []): array
{
    return array_merge([
        'id' => 'evt_'.uniqid(),
        'type' => 'payment.succeeded',
        'data' => [
            'trip_id' => $tripId,
            'status' => 'succeeded',
            'amount_minor' => 900,
            'currency' => 'USD',
        ],
    ], $overrides);
}

function completedTripWithDriver(): array
{
    cairoZone();
    $rider = rider();
    $driver = driverAt(500);

    $trip = Trip::factory()->create([
        'rider_id' => $rider->id,
        'driver_id' => $driver->id,
        'status' => TripStatus::Completed,
        'fare_minor' => 900,
        'commission_minor' => 180,
        'driver_earnings_minor' => 720,
        'completed_at' => now(),
    ]);

    return [$trip, $driver];
}

it('credits the driver when a signed payment succeeds', function () {
    [$trip, $driver] = completedTripWithDriver();

    $payload = paymentPayload($trip->id);
    [$body, $headers] = signedWebhookPayload($payload);

    $this->call('POST', apiV1('webhooks/payments'), [], [], [], $headers, $body)
        ->assertStatus(202)
        ->assertJsonPath('data.event_id', $payload['id'])
        ->assertJsonPath('data.trip_id', $trip->id);

    expect($driver->wallet->refresh()->balance_minor)->toBe(720)
        ->and($trip->refresh()->paid_at)->not->toBeNull();

    $this->assertDatabaseHas('wallet_transactions', [
        'reference_type' => 'trip',
        'reference_id' => $trip->id,
        'amount_minor' => 720,
    ]);
});

it('processes the same event only once, however often the provider retries', function () {
    [$trip, $driver] = completedTripWithDriver();

    $payload = paymentPayload($trip->id);

    foreach (range(1, 3) as $attempt) {
        [$body, $headers] = signedWebhookPayload($payload);

        $this->call('POST', apiV1('webhooks/payments'), [], [], [], $headers, $body)
            ->assertStatus(202);
    }

    expect($driver->wallet->refresh()->balance_minor)->toBe(720);
    $this->assertDatabaseCount('payment_events', 1);
    $this->assertDatabaseCount('wallet_transactions', 1);
});

it('does not pay twice when a second event carries the same trip', function () {
    [$trip, $driver] = completedTripWithDriver();

    foreach ([paymentPayload($trip->id), paymentPayload($trip->id)] as $payload) {
        [$body, $headers] = signedWebhookPayload($payload);

        $this->call('POST', apiV1('webhooks/payments'), [], [], [], $headers, $body)
            ->assertStatus(202);
    }

    expect($driver->wallet->refresh()->balance_minor)->toBe(720);
    $this->assertDatabaseCount('payment_events', 2);
    $this->assertDatabaseCount('wallet_transactions', 1);
});

it('holds the payout until the trip is completed', function () {
    cairoZone();
    $rider = rider();
    $driver = driverAt(500);

    $trip = Trip::factory()->create([
        'rider_id' => $rider->id,
        'driver_id' => $driver->id,
        'status' => TripStatus::Started,
        'started_at' => now(),
        'quoted_fare_minor' => 900,
    ]);

    $payload = paymentPayload($trip->id);
    [$body, $headers] = signedWebhookPayload($payload);

    $this->call('POST', apiV1('webhooks/payments'), [], [], [], $headers, $body)->assertStatus(202);

    expect($trip->refresh()->paid_at)->not->toBeNull()
        ->and($driver->wallet()->value('balance_minor'))->toBeNull();

    // Completing the trip settles the earnings that arrived early.
    actingAsApi($driver);
    $this->postJson(apiV1("trips/{$trip->id}/complete"))->assertOk();

    expect($trip->refresh()->driver_earnings_minor)->toBe(720)
        ->and($driver->wallet()->value('balance_minor'))->toBe(720);
});

it('rejects a webhook with a bad signature', function () {
    [$trip] = completedTripWithDriver();

    [$body, $headers] = signedWebhookPayload(paymentPayload($trip->id));
    $headers['HTTP_X_PAYMENT_SIGNATURE'] = str_repeat('0', 64);

    $this->call('POST', apiV1('webhooks/payments'), [], [], [], $headers, $body)
        ->assertStatus(401)
        ->assertJsonPath('error', 'invalid_signature');

    $this->assertDatabaseCount('payment_events', 0);
});

it('rejects a webhook with no signature at all', function () {
    [$trip] = completedTripWithDriver();

    $this->postJson(apiV1('webhooks/payments'), paymentPayload($trip->id))
        ->assertStatus(401)
        ->assertJsonPath('error', 'invalid_signature');
});

it('rejects a replayed webhook outside the tolerance window', function () {
    [$trip] = completedTripWithDriver();

    [$body, $headers] = signedWebhookPayload(paymentPayload($trip->id), now()->subHour()->getTimestamp());

    $this->call('POST', apiV1('webhooks/payments'), [], [], [], $headers, $body)
        ->assertStatus(401)
        ->assertJsonPath('error', 'stale_webhook');
});

it('rejects a signed webhook with an unknown trip', function () {
    [$body, $headers] = signedWebhookPayload(paymentPayload(424242));

    $this->call('POST', apiV1('webhooks/payments'), [], [], [], $headers, $body)
        ->assertNotFound()
        ->assertJsonPath('error', 'trip_not_found');

    expect(PaymentEvent::query()->count())->toBe(0);
});
