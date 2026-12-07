<?php

declare(strict_types=1);

namespace App\Exceptions;

final class UnauthorizedTripActionException extends DomainException
{
    public static function notTheAssignedDriver(): self
    {
        return new self('Only the assigned driver can do that.', 403, 'not_the_assigned_driver');
    }

    public static function notTheRider(): self
    {
        return new self('Only the rider who requested the trip can do that.', 403, 'not_the_rider');
    }

    public static function notARider(): self
    {
        return new self('Only a rider can request a trip.', 403, 'not_a_rider');
    }

    public static function notADriver(): self
    {
        return new self('This account is not a driver.', 403, 'not_a_driver');
    }
}
