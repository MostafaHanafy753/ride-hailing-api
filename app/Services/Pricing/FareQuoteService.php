<?php

declare(strict_types=1);

namespace App\Services\Pricing;

use App\Models\Zone;
use App\Support\Coordinates;

/**
 * Prices a trip from a zone tariff.
 *
 * fare = max(minimum, (base + per_km * km + per_minute * minutes) * surge)
 *
 * Duration is estimated from distance and an assumed average speed rather than
 * from a routing provider, which keeps quoting deterministic and offline. A
 * production build swaps the estimate for a real route matrix and keeps the
 * rest of this class unchanged.
 */
final class FareQuoteService
{
    public function quote(Zone $zone, Coordinates $pickup, Coordinates $dropoff): FareQuote
    {
        $distanceMeters = (int) round($pickup->distanceInMetersTo($dropoff));
        $durationMinutes = $this->estimateDurationMinutes($distanceMeters);

        $distanceComponent = (int) round($zone->per_kilometer_minor * ($distanceMeters / 1000));
        $timeComponent = $zone->per_minute_minor * $durationMinutes;
        $subtotal = $zone->base_fare_minor + $distanceComponent + $timeComponent;
        $surged = (int) round($subtotal * $zone->multiplier());

        $minimum = (int) config('ride.pricing.minimum_fare_minor');
        $fare = max($surged, $minimum);

        return new FareQuote(
            zoneId: $zone->id,
            distanceMeters: $distanceMeters,
            durationMinutes: $durationMinutes,
            fareMinor: $fare,
            currency: $zone->currency,
            breakdown: [
                'base_fare_minor' => $zone->base_fare_minor,
                'distance_component_minor' => $distanceComponent,
                'time_component_minor' => $timeComponent,
                'subtotal_minor' => $subtotal,
                'surge_multiplier_bp' => $zone->multiplier_bp,
                'minimum_fare_applied' => $surged < $minimum ? 1 : 0,
            ],
        );
    }

    public function estimateDurationMinutes(int $distanceMeters): int
    {
        $speedKmh = max(1.0, (float) config('ride.pricing.average_speed_kmh'));
        $hours = ($distanceMeters / 1000) / $speedKmh;

        return max(1, (int) ceil($hours * 60));
    }
}
