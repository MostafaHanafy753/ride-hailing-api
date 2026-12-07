<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\TripStatus;
use App\Models\Trip;
use App\Models\User;
use App\Models\Zone;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Trip>
 */
class TripFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'rider_id' => User::factory()->rider(),
            'driver_id' => null,
            'zone_id' => Zone::factory(),
            'status' => TripStatus::Requested,
            'pickup_latitude' => 30.0444,
            'pickup_longitude' => 31.2357,
            'dropoff_latitude' => 30.0626,
            'dropoff_longitude' => 31.2497,
            'distance_meters' => 3200,
            'estimated_duration_minutes' => 11,
            'quoted_fare_minor' => 1750,
            'currency' => 'USD',
            'requested_at' => now(),
        ];
    }
}
