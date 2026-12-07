<?php

declare(strict_types=1);

namespace App\Enums;

enum DriverStatus: string
{
    case Offline = 'offline';
    case Available = 'available';
    case OnTrip = 'on_trip';

    public function canAcceptTrips(): bool
    {
        return $this === self::Available;
    }
}
