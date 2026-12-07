<?php

declare(strict_types=1);

namespace App\Exceptions;

use App\Enums\TripStatus;

final class InvalidTripTransitionException extends DomainException
{
    public static function between(TripStatus $from, TripStatus $to): self
    {
        return new self(
            sprintf('A trip cannot move from %s to %s.', $from->value, $to->value),
            409,
            'invalid_trip_transition',
        );
    }
}
