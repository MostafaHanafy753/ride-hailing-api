<?php

declare(strict_types=1);

namespace App\Services\Drivers;

use App\Enums\DriverStatus;
use App\Exceptions\UnauthorizedTripActionException;
use App\Models\DriverLocation;
use App\Models\DriverProfile;
use App\Models\User;
use App\Support\Coordinates;

/**
 * Where a driver is and whether they want work. Matching reads both, so this is
 * the only place either is written.
 */
final class DriverPresenceService
{
    public function report(User $driver, Coordinates $point): DriverLocation
    {
        $profile = $this->profileFor($driver);

        /** @var DriverLocation $location */
        $location = $profile->location()->updateOrCreate(
            [],
            [
                'latitude' => $point->latitude,
                'longitude' => $point->longitude,
                'recorded_at' => now(),
            ],
        );

        return $location;
    }

    public function setStatus(User $driver, DriverStatus $status): DriverProfile
    {
        $profile = $this->profileFor($driver);

        if ($status === DriverStatus::Available && $profile->status === DriverStatus::OnTrip) {
            return $profile;
        }

        $profile->forceFill(['status' => $status])->save();

        return $profile;
    }

    private function profileFor(User $driver): DriverProfile
    {
        if (! $driver->isDriver()) {
            throw UnauthorizedTripActionException::notADriver();
        }

        $profile = $driver->driverProfile;

        if (! $profile instanceof DriverProfile) {
            throw UnauthorizedTripActionException::notADriver();
        }

        return $profile;
    }
}
