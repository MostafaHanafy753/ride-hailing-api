<?php

declare(strict_types=1);

namespace App\Exceptions;

final class DriverUnavailableException extends DomainException
{
    public static function notAvailable(): self
    {
        return new self('The driver is not available to take a trip.', 409, 'driver_unavailable');
    }
}
