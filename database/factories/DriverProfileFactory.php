<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\DriverStatus;
use App\Models\DriverProfile;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DriverProfile>
 */
class DriverProfileFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory()->driver(),
            'vehicle_model' => fake()->randomElement(['Toyota Corolla', 'Hyundai Elantra', 'Kia Cerato']),
            'vehicle_plate' => strtoupper(fake()->bothify('???-####')),
            'status' => DriverStatus::Available,
            'rating' => 4.85,
            'completed_trips' => 0,
        ];
    }

    public function offline(): static
    {
        return $this->state(fn () => ['status' => DriverStatus::Offline]);
    }

    public function onTrip(): static
    {
        return $this->state(fn () => ['status' => DriverStatus::OnTrip]);
    }
}
