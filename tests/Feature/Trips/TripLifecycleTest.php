<?php

declare(strict_types=1);

use App\Enums\DriverStatus;
use App\Enums\TripStatus;
use App\Models\Trip;

beforeEach(function () {
    cairoZone();
    $this->rider = rider();
    $this->driver = driverAt(600);
});

it('lets a rider request a trip priced from the quote', function () {
    actingAsApi($this->rider);

    $response = $this->postJson(apiV1('trips'), tripPayload())
        ->assertCreated()
        ->assertJsonPath('data.status', 'requested')
        ->assertJsonPath('data.rider_id', $this->rider->id)
        ->assertJsonPath('data.driver_id', null)
        ->assertJsonPath('data.fare.quoted_minor', 900);

    $trip = Trip::query()->findOrFail($response->json('data.id'));

    expect($trip->status)->toBe(TripStatus::Requested)
        ->and($trip->distance_meters)->toBeGreaterThanOrEqual(995)
        ->and($trip->requested_at)->not->toBeNull();
});

it('stops a driver from requesting a trip', function () {
    actingAsApi($this->driver);

    $this->postJson(apiV1('trips'), tripPayload())
        ->assertForbidden()
        ->assertJsonPath('error', 'not_a_rider');
});

it('walks a trip from requested to completed and pays the driver', function () {
    actingAsApi($this->rider);
    $tripId = $this->postJson(apiV1('trips'), tripPayload())->json('data.id');

    actingAsApi($this->driver);
    $this->postJson(apiV1("trips/{$tripId}/accept"))
        ->assertOk()
        ->assertJsonPath('data.status', 'accepted')
        ->assertJsonPath('data.driver_id', $this->driver->id)
        ->assertJsonPath('data.timeline.accepted_at', fn ($value) => $value !== null);

    expect($this->driver->driverProfile->refresh()->status)->toBe(DriverStatus::OnTrip);

    $this->postJson(apiV1("trips/{$tripId}/start"))
        ->assertOk()
        ->assertJsonPath('data.status', 'started');

    $this->postJson(apiV1("trips/{$tripId}/complete"))
        ->assertOk()
        ->assertJsonPath('data.status', 'completed')
        ->assertJsonPath('data.fare.final_minor', 900)
        ->assertJsonPath('data.fare.commission_minor', 180)
        ->assertJsonPath('data.fare.driver_earnings_minor', 720);

    $profile = $this->driver->driverProfile->refresh();
    expect($profile->status)->toBe(DriverStatus::Available)
        ->and($profile->completed_trips)->toBe(1);
});

it('refuses to accept a trip that is no longer open', function () {
    actingAsApi($this->rider);
    $tripId = $this->postJson(apiV1('trips'), tripPayload())->json('data.id');

    actingAsApi($this->driver);
    $this->postJson(apiV1("trips/{$tripId}/accept"))->assertOk();

    $other = driverAt(700);
    actingAsApi($other);

    $this->postJson(apiV1("trips/{$tripId}/accept"))
        ->assertStatus(409)
        ->assertJsonPath('error', 'invalid_trip_transition');
});

it('refuses a trip from a driver who is offline or already busy', function (DriverStatus $status) {
    $busy = driverAt(400, $status);

    actingAsApi($this->rider);
    $tripId = $this->postJson(apiV1('trips'), tripPayload())->json('data.id');

    actingAsApi($busy);
    $this->postJson(apiV1("trips/{$tripId}/accept"))
        ->assertStatus(409)
        ->assertJsonPath('error', 'driver_unavailable');
})->with([
    'offline' => [DriverStatus::Offline],
    'on trip' => [DriverStatus::OnTrip],
]);

it('refuses actions from a driver the trip is not assigned to', function () {
    actingAsApi($this->rider);
    $tripId = $this->postJson(apiV1('trips'), tripPayload())->json('data.id');

    actingAsApi($this->driver);
    $this->postJson(apiV1("trips/{$tripId}/accept"))->assertOk();

    actingAsApi(driverAt(900));

    $this->postJson(apiV1("trips/{$tripId}/start"))
        ->assertForbidden()
        ->assertJsonPath('error', 'not_the_assigned_driver');

    $this->postJson(apiV1("trips/{$tripId}/cancel"))
        ->assertForbidden()
        ->assertJsonPath('error', 'not_the_rider');
});

it('enforces the order of the lifecycle', function () {
    actingAsApi($this->rider);
    $tripId = $this->postJson(apiV1('trips'), tripPayload())->json('data.id');

    actingAsApi($this->driver);
    $this->postJson(apiV1("trips/{$tripId}/accept"))->assertOk();

    // Completing before starting is not an edge in the lifecycle graph.
    $this->postJson(apiV1("trips/{$tripId}/complete"))
        ->assertStatus(409)
        ->assertJsonPath('error', 'invalid_trip_transition');
});

it('lets the rider cancel and frees the driver', function () {
    actingAsApi($this->rider);
    $tripId = $this->postJson(apiV1('trips'), tripPayload())->json('data.id');

    actingAsApi($this->driver);
    $this->postJson(apiV1("trips/{$tripId}/accept"))->assertOk();

    actingAsApi($this->rider);
    $this->postJson(apiV1("trips/{$tripId}/cancel"), ['reason' => 'Plans changed'])
        ->assertOk()
        ->assertJsonPath('data.status', 'cancelled')
        ->assertJsonPath('data.cancellation_reason', 'Plans changed');

    expect($this->driver->driverProfile->refresh()->status)->toBe(DriverStatus::Available);

    actingAsApi($this->driver);
    $this->postJson(apiV1("trips/{$tripId}/start"))
        ->assertStatus(409)
        ->assertJsonPath('error', 'invalid_trip_transition');
});

it('shows a trip only to the people on it', function () {
    actingAsApi($this->rider);
    $tripId = $this->postJson(apiV1('trips'), tripPayload())->json('data.id');

    $this->getJson(apiV1("trips/{$tripId}"))->assertOk()->assertJsonPath('data.id', $tripId);

    actingAsApi($this->driver);
    $this->getJson(apiV1("trips/{$tripId}"))->assertForbidden();

    actingAsApi(driverAt(500));
    $this->getJson(apiV1("trips/{$tripId}"))->assertForbidden();
});

it('lists only the trips the caller is part of', function () {
    actingAsApi($this->rider);
    $this->postJson(apiV1('trips'), tripPayload())->assertCreated();
    $this->postJson(apiV1('trips'), tripPayload(2000))->assertCreated();

    $someoneElse = rider();
    actingAsApi($someoneElse);
    $this->postJson(apiV1('trips'), tripPayload(3000))->assertCreated();

    actingAsApi($this->rider);
    $this->getJson(apiV1('trips'))
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('meta.total', 2);

    actingAsApi($this->driver);
    $this->getJson(apiV1('trips'))->assertOk()->assertJsonCount(0, 'data');
});

it('returns 404 for a trip that does not exist', function () {
    actingAsApi($this->rider);

    $this->getJson(apiV1('trips/999999'))->assertNotFound();
});
