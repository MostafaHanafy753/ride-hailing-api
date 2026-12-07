<?php

declare(strict_types=1);

namespace App\Services\Matching;

use App\Enums\DriverStatus;
use App\Support\Coordinates;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

/**
 * Finds available drivers around a point.
 *
 * The query does three things in order, and the order matters: a bounding box
 * uses the latitude/longitude indexes to cut the candidate set, a haversine
 * expression filters to the true radius, and the same expression orders the
 * survivors by real distance. On a large fleet the next step is PostGIS or
 * Redis GEO; the service boundary means callers do not care.
 *
 * It reads through the query builder rather than the model on purpose: the
 * result is a projection of two tables plus a computed column, not a driver
 * row, and DriverCandidate is the only shape callers see.
 */
final class DriverMatchingService
{
    private const EARTH_RADIUS_METERS = 6371000;

    /**
     * @return LengthAwarePaginator<int, DriverCandidate>
     */
    public function nearby(Coordinates $origin, int $radiusMeters, int $perPage): LengthAwarePaginator
    {
        $box = $origin->boundingBox($radiusMeters);
        $distanceSql = $this->distanceSql();

        $bindings = [$origin->latitude, $origin->latitude, $origin->longitude];

        /** @var \Illuminate\Pagination\LengthAwarePaginator<int, object> $rows */
        $rows = DB::table('driver_profiles')
            ->join('driver_locations', 'driver_locations.driver_profile_id', '=', 'driver_profiles.id')
            ->join('users', 'users.id', '=', 'driver_profiles.user_id')
            ->where('driver_profiles.status', DriverStatus::Available->value)
            ->whereBetween('driver_locations.latitude', [$box['min_lat'], $box['max_lat']])
            ->whereBetween('driver_locations.longitude', [$box['min_lng'], $box['max_lng']])
            ->select([
                'driver_profiles.id as driver_profile_id',
                'users.id as user_id',
                'users.name as name',
                'driver_profiles.vehicle_model as vehicle_model',
                'driver_profiles.vehicle_plate as vehicle_plate',
                'driver_profiles.rating as rating',
                'driver_locations.latitude as latitude',
                'driver_locations.longitude as longitude',
            ])
            ->selectRaw($distanceSql.' as distance_meters', $bindings)
            ->whereRaw($distanceSql.' <= ?', [...$bindings, $radiusMeters])
            ->orderBy('distance_meters')
            ->orderBy('driver_profile_id')
            ->paginate(perPage: $perPage);

        $candidates = $rows->through(fn (object $row): DriverCandidate => new DriverCandidate(
            driverProfileId: (int) $row->driver_profile_id,
            userId: (int) $row->user_id,
            name: (string) $row->name,
            vehicleModel: (string) $row->vehicle_model,
            vehiclePlate: (string) $row->vehicle_plate,
            rating: (float) $row->rating,
            distanceMeters: (int) round((float) $row->distance_meters),
            latitude: (float) $row->latitude,
            longitude: (float) $row->longitude,
        ));

        /** @var LengthAwarePaginator<int, DriverCandidate> $candidates */
        return $candidates;
    }

    /**
     * Haversine distance in meters, written with functions that exist in
     * SQLite, MySQL and PostgreSQL alike.
     */
    private function distanceSql(): string
    {
        return sprintf(
            '(%d * 2 * asin(sqrt(power(sin(radians(driver_locations.latitude - ?) / 2), 2)'
            .' + cos(radians(?)) * cos(radians(driver_locations.latitude))'
            .' * power(sin(radians(driver_locations.longitude - ?) / 2), 2))))',
            self::EARTH_RADIUS_METERS,
        );
    }
}
