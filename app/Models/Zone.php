<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Coordinates;
use Database\Factories\ZoneFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'name', 'slug', 'center_latitude', 'center_longitude', 'radius_meters',
    'base_fare_minor', 'per_kilometer_minor', 'per_minute_minor',
    'multiplier_bp', 'currency', 'is_active',
])]
class Zone extends Model
{
    /** @use HasFactory<ZoneFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'center_latitude' => 'float',
            'center_longitude' => 'float',
            'radius_meters' => 'integer',
            'base_fare_minor' => 'integer',
            'per_kilometer_minor' => 'integer',
            'per_minute_minor' => 'integer',
            'multiplier_bp' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /** @return HasMany<Trip, $this> */
    public function trips(): HasMany
    {
        return $this->hasMany(Trip::class);
    }

    public function center(): Coordinates
    {
        return new Coordinates($this->center_latitude, $this->center_longitude);
    }

    public function covers(Coordinates $point): bool
    {
        return $this->center()->distanceInMetersTo($point) <= $this->radius_meters;
    }

    /**
     * Surge multiplier as a factor, e.g. 10000 basis points = 1.0.
     */
    public function multiplier(): float
    {
        return $this->multiplier_bp / 10000;
    }
}
