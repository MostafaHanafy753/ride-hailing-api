<?php

declare(strict_types=1);

namespace App\Exceptions;

final class TripNotFoundException extends DomainException
{
    public static function withId(int|string $id): self
    {
        return new self(sprintf('No trip exists with id %s.', $id), 404, 'trip_not_found');
    }
}
