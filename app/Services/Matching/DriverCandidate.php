<?php

declare(strict_types=1);

namespace App\Services\Matching;

/**
 * A driver as the matching query sees them: enough to rank and to render, and
 * nothing that would leak the driver's account details.
 */
final readonly class DriverCandidate
{
    public function __construct(
        public int $driverProfileId,
        public int $userId,
        public string $name,
        public string $vehicleModel,
        public string $vehiclePlate,
        public float $rating,
        public int $distanceMeters,
        public float $latitude,
        public float $longitude,
    ) {}
}
