<?php

declare(strict_types=1);

/**
 * The fixture zone charges 500 base + 250/km + 50/min with no surge, and the
 * trip payload is exactly 1 km long, which at the configured 28 km/h average
 * speed is 3 minutes:
 *
 *   500 + round(250 * 1.0) + 50 * 3 = 900
 *
 * Every expectation below is that arithmetic, not the implementation echoed
 * back.
 */
beforeEach(function () {
    actingAsApi(rider());
});

it('prices a trip from the zone tariff', function () {
    $zone = cairoZone();

    $response = $this->getJson(apiV1('fare-quotes?'.http_build_query(tripPayload())))
        ->assertOk()
        ->assertJsonPath('data.zone_id', $zone->id);

    // The fixture is 1 km long to within the precision of the haversine maths.
    expect($response->json('data.distance_meters'))
        ->toBeGreaterThanOrEqual(995)
        ->toBeLessThanOrEqual(1005);

    $response
        ->assertJsonPath('data.estimated_duration_minutes', 3)
        ->assertJsonPath('data.fare_minor', 900)
        ->assertJsonPath('data.currency', 'USD')
        ->assertJsonPath('data.breakdown.base_fare_minor', 500)
        ->assertJsonPath('data.breakdown.distance_component_minor', 250)
        ->assertJsonPath('data.breakdown.time_component_minor', 150)
        ->assertJsonPath('data.breakdown.surge_multiplier_bp', 10000)
        ->assertJsonPath('data.breakdown.minimum_fare_applied', 0);
});

it('applies the zone surge multiplier', function () {
    cairoZone(['multiplier_bp' => 15000]);

    // 900 * 1.5 = 1350
    $this->getJson(apiV1('fare-quotes?'.http_build_query(tripPayload())))
        ->assertOk()
        ->assertJsonPath('data.fare_minor', 1350);
});

it('never quotes below the platform minimum fare', function () {
    cairoZone([
        'base_fare_minor' => 100,
        'per_kilometer_minor' => 10,
        'per_minute_minor' => 1,
    ]);

    // 100 + 10 + 3 = 113, so the 500 minimum wins.
    $this->getJson(apiV1('fare-quotes?'.http_build_query(tripPayload())))
        ->assertOk()
        ->assertJsonPath('data.fare_minor', 500)
        ->assertJsonPath('data.breakdown.minimum_fare_applied', 1);
});

it('prefers the smallest zone that covers the pickup', function () {
    cairoZone(['name' => 'Greater Cairo', 'radius_meters' => 20000, 'base_fare_minor' => 900]);

    $downtown = cairoZone([
        'name' => 'Downtown',
        'radius_meters' => 3000,
        'base_fare_minor' => 300,
    ]);

    $response = $this->getJson(apiV1('fare-quotes?'.http_build_query(tripPayload())))
        ->assertOk()
        ->assertJsonPath('data.zone_id', $downtown->id);

    // 300 + 250 + 150
    expect($response->json('data.fare_minor'))->toBe(700);
});

it('refuses to quote a point outside every zone', function () {
    cairoZone();

    $this->getJson(apiV1('fare-quotes?'.http_build_query([
        'pickup_latitude' => 51.5074,
        'pickup_longitude' => -0.1278,
        'dropoff_latitude' => 51.5154,
        'dropoff_longitude' => -0.1419,
    ])))
        ->assertStatus(422)
        ->assertJsonPath('error', 'zone_not_served');
});

it('ignores inactive zones', function () {
    cairoZone(['is_active' => false]);

    $this->getJson(apiV1('fare-quotes?'.http_build_query(tripPayload())))
        ->assertStatus(422)
        ->assertJsonPath('error', 'zone_not_served');
});

it('validates the coordinates', function () {
    cairoZone();

    $this->getJson(apiV1('fare-quotes?'.http_build_query([
        'pickup_latitude' => 130,
        'pickup_longitude' => 31.2357,
        'dropoff_latitude' => 30.06,
        'dropoff_longitude' => 31.24,
    ])))->assertStatus(422)->assertJsonValidationErrors(['pickup_latitude']);
});
