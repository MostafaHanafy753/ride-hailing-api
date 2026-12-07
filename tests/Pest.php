<?php

declare(strict_types=1);

use App\Enums\DriverStatus;
use App\Models\DriverLocation;
use App\Models\DriverProfile;
use App\Models\User;
use App\Models\Zone;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Helpers
|--------------------------------------------------------------------------
|
| The tests below describe the API the way a client uses it: real HTTP calls,
| real tokens, real coordinates. These helpers keep the payloads honest and
| stop the suites from repeating themselves.
|
*/

function apiV1(string $path = ''): string
{
    return '/api/v1'.($path === '' ? '' : '/'.ltrim($path, '/'));
}

/**
 * A trip from the centre of the seeded zone to a point `$meters` north of it.
 * One degree of latitude is a fixed number of meters, so the fixture distance
 * is exact and the expected fare can be worked out by hand.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function tripPayload(int $meters = 1000, array $overrides = []): array
{
    $origin = cairo();

    return array_merge([
        'pickup_latitude' => $origin['latitude'],
        'pickup_longitude' => $origin['longitude'],
        'dropoff_latitude' => $origin['latitude'] + metersToLatitude($meters),
        'dropoff_longitude' => $origin['longitude'],
    ], $overrides);
}

/**
 * @return array{latitude: float, longitude: float}
 */
function cairo(): array
{
    return ['latitude' => 30.0444, 'longitude' => 31.2357];
}

function metersToLatitude(int $meters): float
{
    return $meters / 111320;
}

/**
 * A driver with a vehicle, a position and a status.
 */
function driverAt(int $metersNorth, DriverStatus $status = DriverStatus::Available): User
{
    $origin = cairo();

    /** @var User $driver */
    $driver = User::factory()->driver()->create();

    /** @var DriverProfile $profile */
    $profile = DriverProfile::factory()->for($driver)->create(['status' => $status]);

    DriverLocation::query()->create([
        'driver_profile_id' => $profile->id,
        'latitude' => $origin['latitude'] + metersToLatitude($metersNorth),
        'longitude' => $origin['longitude'],
        'recorded_at' => now(),
    ]);

    return $driver;
}

function rider(): User
{
    /** @var User $user */
    $user = User::factory()->rider()->create();

    return $user;
}

/**
 * The standard service zone: a 15 km circle over the centre of Cairo.
 *
 * @param  array<string, mixed>  $overrides
 */
function cairoZone(array $overrides = []): Zone
{
    $origin = cairo();

    return Zone::factory()->create(array_merge([
        'name' => 'Cairo',
        'center_latitude' => $origin['latitude'],
        'center_longitude' => $origin['longitude'],
        'radius_meters' => 15000,
        'base_fare_minor' => 500,
        'per_kilometer_minor' => 250,
        'per_minute_minor' => 50,
        'multiplier_bp' => 10000,
        'currency' => 'USD',
        'is_active' => true,
    ], $overrides));
}

function actingAsApi(User $user): User
{
    Sanctum::actingAs($user);

    return $user;
}

/**
 * Sign a webhook body the way the provider does: hex HMAC-SHA256 over
 * "{timestamp}.{body}".
 *
 * @param  array<string, mixed>  $payload
 * @return array{0: string, 1: array<string, string>}
 */
function signedWebhookPayload(array $payload, ?int $timestamp = null): array
{
    $timestamp ??= now()->getTimestamp();
    $body = (string) json_encode($payload);
    $secret = (string) config('ride.payments.webhook_secret');

    return [$body, [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_ACCEPT' => 'application/json',
        'HTTP_X_PAYMENT_TIMESTAMP' => (string) $timestamp,
        'HTTP_X_PAYMENT_SIGNATURE' => hash_hmac('sha256', $timestamp.'.'.$body, $secret),
    ]];
}
