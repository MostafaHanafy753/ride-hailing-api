<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\Trip;
use App\Services\Matching\DriverMatchingService;
use App\Support\Coordinates;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

/**
 * Fans a new trip request out to the drivers who could actually take it.
 *
 * Queued because a rider must not wait on push delivery to every nearby
 * driver, and because the fan-out is worth retrying on its own.
 */
final class NotifyNearbyDrivers implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public readonly int $tripId) {}

    public function handle(DriverMatchingService $matching): void
    {
        $trip = Trip::query()->find($this->tripId);

        if ($trip === null) {
            return;
        }

        $radius = (int) config('ride.matching.default_radius_meters');
        $drivers = $matching->nearby(
            new Coordinates($trip->pickup_latitude, $trip->pickup_longitude),
            $radius,
            (int) config('ride.matching.max_per_page'),
        );

        Log::info('Trip offer fanned out.', [
            'trip_id' => $trip->id,
            'radius_meters' => $radius,
            'driver_count' => $drivers->total(),
        ]);
    }
}
