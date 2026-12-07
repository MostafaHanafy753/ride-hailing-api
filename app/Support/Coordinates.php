<?php

declare(strict_types=1);

namespace App\Support;

/**
 * A point on the earth. Distances use the haversine formula on a spherical
 * earth, which is accurate to about 0.5% and cheap enough to run in SQL.
 */
final readonly class Coordinates
{
    private const EARTH_RADIUS_METERS = 6371000.0;

    private const METERS_PER_DEGREE_LATITUDE = 111320.0;

    public function __construct(
        public float $latitude,
        public float $longitude,
    ) {}

    public function distanceInMetersTo(self $other): float
    {
        $latFrom = deg2rad($this->latitude);
        $latTo = deg2rad($other->latitude);
        $latDelta = deg2rad($other->latitude - $this->latitude);
        $lngDelta = deg2rad($other->longitude - $this->longitude);

        $a = sin($latDelta / 2) ** 2
            + cos($latFrom) * cos($latTo) * sin($lngDelta / 2) ** 2;

        return 2 * self::EARTH_RADIUS_METERS * asin(min(1.0, sqrt($a)));
    }

    /**
     * A square around this point, used as a cheap indexable pre-filter before
     * the exact haversine comparison runs.
     *
     * @return array{min_lat: float, max_lat: float, min_lng: float, max_lng: float}
     */
    public function boundingBox(float $radiusMeters): array
    {
        $latDelta = $radiusMeters / self::METERS_PER_DEGREE_LATITUDE;
        $cosine = cos(deg2rad($this->latitude));
        $lngDelta = $cosine > 0.000001
            ? $radiusMeters / (self::METERS_PER_DEGREE_LATITUDE * $cosine)
            : 180.0;

        return [
            'min_lat' => $this->latitude - $latDelta,
            'max_lat' => $this->latitude + $latDelta,
            'min_lng' => $this->longitude - $lngDelta,
            'max_lng' => $this->longitude + $lngDelta,
        ];
    }

    public function __toString(): string
    {
        return sprintf('%s,%s', $this->latitude, $this->longitude);
    }
}
