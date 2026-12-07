<?php

declare(strict_types=1);

use App\Enums\DriverStatus;
use App\Models\DriverProfile;

beforeEach(function () {
    actingAsApi(rider());
});

it('returns available drivers inside the radius, nearest first', function () {
    $near = driverAt(500);
    $far = driverAt(2500);
    driverAt(9000);              // outside the default 5 km radius
    driverAt(400, DriverStatus::Offline);
    driverAt(450, DriverStatus::OnTrip);

    $response = $this->getJson(apiV1('drivers/nearby?'.http_build_query(cairo())))
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('meta.total', 2);

    $ids = array_column($response->json('data'), 'user_id');

    expect($ids)->toBe([$near->id, $far->id]);

    $distances = array_column($response->json('data'), 'distance_meters');
    expect($distances[0])->toBeGreaterThan(480)->toBeLessThan(520)
        ->and($distances[1])->toBeGreaterThan(2480)->toBeLessThan(2520);
});

it('honours a caller supplied radius', function () {
    driverAt(500);
    driverAt(2500);
    driverAt(9000);

    $this->getJson(apiV1('drivers/nearby?'.http_build_query(cairo() + ['radius_meters' => 10000])))
        ->assertOk()
        ->assertJsonCount(3, 'data');

    $this->getJson(apiV1('drivers/nearby?'.http_build_query(cairo() + ['radius_meters' => 1000])))
        ->assertOk()
        ->assertJsonCount(1, 'data');
});

it('paginates the result set', function () {
    foreach ([200, 400, 600, 800, 1000] as $meters) {
        driverAt($meters);
    }

    $response = $this->getJson(apiV1('drivers/nearby?'.http_build_query(cairo() + ['per_page' => 2])))
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('meta.total', 5)
        ->assertJsonPath('meta.per_page', 2)
        ->assertJsonPath('meta.last_page', 3);

    $first = array_column($response->json('data'), 'distance_meters');
    expect($first[0])->toBeLessThan($first[1]);

    $pageThree = $this->getJson(apiV1('drivers/nearby?'.http_build_query(cairo() + ['per_page' => 2, 'page' => 3])))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('meta.current_page', 3);

    expect($pageThree->json('data.0.distance_meters'))->toBeGreaterThan(950);
});

it('returns the driver payload a client needs to choose', function () {
    driverAt(500);

    $driver = $this->getJson(apiV1('drivers/nearby?'.http_build_query(cairo())))
        ->assertOk()
        ->json('data.0');

    expect($driver)->toHaveKeys(['driver_profile_id', 'user_id', 'name', 'vehicle', 'rating', 'distance_meters', 'location'])
        ->and($driver['vehicle'])->toHaveKeys(['model', 'plate'])
        ->and($driver['location'])->toHaveKeys(['latitude', 'longitude']);
});

it('validates the search parameters', function () {
    $this->getJson(apiV1('drivers/nearby?'.http_build_query([
        'latitude' => 200,
        'longitude' => 31.2357,
        'radius_meters' => 999999,
    ])))->assertStatus(422)->assertJsonValidationErrors(['latitude', 'radius_meters']);
});

it('ignores drivers whose position was never reported', function () {
    DriverProfile::factory()->create(['status' => DriverStatus::Available]);

    $this->getJson(apiV1('drivers/nearby?'.http_build_query(cairo())))
        ->assertOk()
        ->assertJsonCount(0, 'data');
});
