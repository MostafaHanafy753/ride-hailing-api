<?php

declare(strict_types=1);

namespace App\Services\Trips;

use App\Enums\DriverStatus;
use App\Enums\TripStatus;
use App\Exceptions\DriverUnavailableException;
use App\Exceptions\InvalidTripTransitionException;
use App\Exceptions\UnauthorizedTripActionException;
use App\Jobs\NotifyNearbyDrivers;
use App\Models\Trip;
use App\Models\User;
use App\Services\Pricing\FareQuote;
use App\Services\Pricing\FareQuoteService;
use App\Services\Wallet\WalletService;
use App\Services\Zones\ZoneResolver;
use App\Support\Coordinates;
use Illuminate\Support\Facades\DB;

/**
 * Owns the trip lifecycle. Controllers translate HTTP into calls here; every
 * rule about who may move a trip, and how, is enforced in one place.
 */
final class TripService
{
    public function __construct(
        private readonly ZoneResolver $zones,
        private readonly FareQuoteService $pricing,
        private readonly WalletService $wallets,
    ) {}

    public function quote(Coordinates $pickup, Coordinates $dropoff): FareQuote
    {
        return $this->pricing->quote($this->zones->forPoint($pickup), $pickup, $dropoff);
    }

    public function request(User $rider, Coordinates $pickup, Coordinates $dropoff): Trip
    {
        $zone = $this->zones->forPoint($pickup);
        $quote = $this->pricing->quote($zone, $pickup, $dropoff);

        $trip = Trip::query()->create([
            'rider_id' => $rider->id,
            'driver_id' => null,
            'zone_id' => $zone->id,
            'status' => TripStatus::Requested,
            'pickup_latitude' => $pickup->latitude,
            'pickup_longitude' => $pickup->longitude,
            'dropoff_latitude' => $dropoff->latitude,
            'dropoff_longitude' => $dropoff->longitude,
            'distance_meters' => $quote->distanceMeters,
            'estimated_duration_minutes' => $quote->durationMinutes,
            'quoted_fare_minor' => $quote->fareMinor,
            'currency' => $quote->currency,
            'requested_at' => now(),
        ]);

        NotifyNearbyDrivers::dispatch($trip->id);

        return $trip;
    }

    public function accept(Trip $trip, User $driver): Trip
    {
        $profile = $driver->driverProfile;

        if (! $driver->isDriver() || $profile === null) {
            throw UnauthorizedTripActionException::notADriver();
        }

        return DB::transaction(function () use ($trip, $driver, $profile): Trip {
            $locked = $this->lock($trip);

            if ($locked->status !== TripStatus::Requested) {
                throw InvalidTripTransitionException::between($locked->status, TripStatus::Accepted);
            }

            $profile->refresh();

            if (! $profile->isAvailable()) {
                throw DriverUnavailableException::notAvailable();
            }

            $locked->forceFill([
                'driver_id' => $driver->id,
                'status' => TripStatus::Accepted,
                'accepted_at' => now(),
            ])->save();

            $profile->forceFill(['status' => DriverStatus::OnTrip])->save();

            return $locked;
        });
    }

    public function start(Trip $trip, User $driver): Trip
    {
        return $this->transition($trip, $driver, TripStatus::Started, ['started_at' => now()]);
    }

    public function complete(Trip $trip, User $driver): Trip
    {
        return DB::transaction(function () use ($trip, $driver): Trip {
            $locked = $this->lock($trip);
            $this->assertAssignedDriver($locked, $driver);

            if (! $locked->status->canTransitionTo(TripStatus::Completed)) {
                throw InvalidTripTransitionException::between($locked->status, TripStatus::Completed);
            }

            $fare = $locked->quoted_fare_minor;
            $commissionBp = (int) config('ride.commission_bp');
            $commission = (int) round($fare * $commissionBp / 10000);

            $locked->forceFill([
                'status' => TripStatus::Completed,
                'fare_minor' => $fare,
                'commission_minor' => $commission,
                'driver_earnings_minor' => $fare - $commission,
                'completed_at' => now(),
            ])->save();

            $profile = $driver->driverProfile;
            if ($profile !== null) {
                $profile->forceFill([
                    'status' => DriverStatus::Available,
                    'completed_trips' => $profile->completed_trips + 1,
                ])->save();
            }

            // Payment may have landed before the trip finished, in which case the
            // webhook marked it paid and left the payout to us. Both paths use the
            // same ledger reference, so whichever runs second is a no-op.
            if ($locked->isPaid() && (int) $locked->driver_earnings_minor > 0) {
                $this->wallets->credit(
                    $driver,
                    (int) $locked->driver_earnings_minor,
                    'trip',
                    $locked->id,
                    sprintf('Earnings for trip #%d', $locked->id),
                );
            }

            return $locked;
        });
    }

    public function cancel(Trip $trip, User $actor, ?string $reason = null): Trip
    {
        return DB::transaction(function () use ($trip, $actor, $reason): Trip {
            $locked = $this->lock($trip);

            $isRider = $locked->rider_id === $actor->id;
            $isAssignedDriver = $locked->driver_id !== null && $locked->driver_id === $actor->id;

            if (! $isRider && ! $isAssignedDriver) {
                throw UnauthorizedTripActionException::notTheRider();
            }

            if (! $locked->status->canTransitionTo(TripStatus::Cancelled)) {
                throw InvalidTripTransitionException::between($locked->status, TripStatus::Cancelled);
            }

            $locked->forceFill([
                'status' => TripStatus::Cancelled,
                'cancelled_at' => now(),
                'cancellation_reason' => $reason,
            ])->save();

            // Whichever side cancels, the assigned driver stops being busy.
            if ($locked->driver_id !== null) {
                $profile = User::query()->find($locked->driver_id)?->driverProfile;

                if ($profile !== null && $profile->status === DriverStatus::OnTrip) {
                    $profile->forceFill(['status' => DriverStatus::Available])->save();
                }
            }

            return $locked;
        });
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function transition(Trip $trip, User $driver, TripStatus $to, array $attributes): Trip
    {
        return DB::transaction(function () use ($trip, $driver, $to, $attributes): Trip {
            $locked = $this->lock($trip);
            $this->assertAssignedDriver($locked, $driver);

            if (! $locked->status->canTransitionTo($to)) {
                throw InvalidTripTransitionException::between($locked->status, $to);
            }

            $locked->forceFill(['status' => $to, ...$attributes])->save();

            return $locked;
        });
    }

    private function lock(Trip $trip): Trip
    {
        /** @var Trip $locked */
        $locked = Trip::query()->whereKey($trip->id)->lockForUpdate()->firstOrFail();

        return $locked;
    }

    private function assertAssignedDriver(Trip $trip, User $driver): void
    {
        if ($trip->driver_id !== $driver->id) {
            throw UnauthorizedTripActionException::notTheAssignedDriver();
        }
    }
}
