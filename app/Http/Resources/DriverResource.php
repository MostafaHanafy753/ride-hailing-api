<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Services\Matching\DriverCandidate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin DriverCandidate
 */
final class DriverResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var DriverCandidate $driver */
        $driver = $this->resource;

        return [
            'driver_profile_id' => $driver->driverProfileId,
            'user_id' => $driver->userId,
            'name' => $driver->name,
            'vehicle' => [
                'model' => $driver->vehicleModel,
                'plate' => $driver->vehiclePlate,
            ],
            'rating' => $driver->rating,
            'distance_meters' => $driver->distanceMeters,
            'location' => [
                'latitude' => $driver->latitude,
                'longitude' => $driver->longitude,
            ],
        ];
    }
}
