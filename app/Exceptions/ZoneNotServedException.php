<?php

declare(strict_types=1);

namespace App\Exceptions;

final class ZoneNotServedException extends DomainException
{
    public static function forPoint(float $latitude, float $longitude): self
    {
        return new self(
            sprintf('No active service zone covers %s,%s.', $latitude, $longitude),
            422,
            'zone_not_served',
        );
    }
}
