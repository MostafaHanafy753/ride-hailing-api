<?php

declare(strict_types=1);

namespace App\Services\Zones;

use App\Exceptions\ZoneNotServedException;
use App\Models\Zone;
use App\Support\Coordinates;
use Illuminate\Support\Collection;

/**
 * Resolves which service zone covers a point.
 *
 * Zones are circles today. When they become polygons only this class changes:
 * every caller asks for "the zone for this point" and never does geometry.
 */
final class ZoneResolver
{
    /** @var Collection<int, Zone>|null */
    private ?Collection $zones = null;

    public function forPoint(Coordinates $point): Zone
    {
        $zone = $this->nearestWithin($point);

        if ($zone === null) {
            throw ZoneNotServedException::forPoint($point->latitude, $point->longitude);
        }

        return $zone;
    }

    /**
     * The smallest covering zone wins, so a small inner-city zone with its own
     * tariff beats the large regional zone that also contains the point.
     */
    public function nearestWithin(Coordinates $point): ?Zone
    {
        return $this->activeZones()
            ->filter(fn (Zone $zone): bool => $zone->covers($point))
            ->sortBy(fn (Zone $zone): int => $zone->radius_meters)
            ->first();
    }

    /**
     * @return Collection<int, Zone>
     */
    private function activeZones(): Collection
    {
        return $this->zones ??= Zone::query()
            ->where('is_active', true)
            ->orderBy('radius_meters')
            ->get();
    }
}
