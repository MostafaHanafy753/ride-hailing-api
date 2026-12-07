<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Zone;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Zone>
 */
class ZoneFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->unique()->city();

        return [
            'name' => $name,
            'slug' => Str::slug($name).'-'.fake()->unique()->numerify('###'),
            'center_latitude' => 30.0444,
            'center_longitude' => 31.2357,
            'radius_meters' => 15000,
            'base_fare_minor' => 500,
            'per_kilometer_minor' => 250,
            'per_minute_minor' => 50,
            'multiplier_bp' => 10000,
            'currency' => 'USD',
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn () => ['is_active' => false]);
    }

    public function withSurge(int $basisPoints): static
    {
        return $this->state(fn () => ['multiplier_bp' => $basisPoints]);
    }
}
