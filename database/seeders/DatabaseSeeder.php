<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\DriverStatus;
use App\Enums\UserRole;
use App\Models\DriverLocation;
use App\Models\DriverProfile;
use App\Models\User;
use App\Models\Zone;
use Illuminate\Database\Seeder;

/**
 * Enough data to exercise the API by hand: two tariff zones, a rider and a
 * handful of drivers standing at different distances from the city centre.
 *
 * All demo accounts use the password "password".
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $cairo = Zone::query()->updateOrCreate(['slug' => 'cairo'], [
            'name' => 'Cairo',
            'center_latitude' => 30.0444,
            'center_longitude' => 31.2357,
            'radius_meters' => 15000,
            'base_fare_minor' => 500,
            'per_kilometer_minor' => 250,
            'per_minute_minor' => 50,
            'multiplier_bp' => 10000,
            'currency' => 'USD',
            'is_active' => true,
        ]);

        Zone::query()->updateOrCreate(['slug' => 'new-cairo'], [
            'name' => 'New Cairo',
            'center_latitude' => 30.0300,
            'center_longitude' => 31.4700,
            'radius_meters' => 12000,
            'base_fare_minor' => 700,
            'per_kilometer_minor' => 300,
            'per_minute_minor' => 60,
            'multiplier_bp' => 12000,
            'currency' => 'USD',
            'is_active' => true,
        ]);

        User::query()->updateOrCreate(['email' => 'rider@example.com'], [
            'name' => 'Demo Rider',
            'phone' => '+201000000001',
            'password' => 'password',
            'role' => UserRole::Rider,
        ]);

        $drivers = [
            ['name' => 'Ahmed Driver', 'email' => 'ahmed@example.com', 'vehicle' => 'Toyota Corolla', 'plate' => 'CAI-1001', 'meters' => 600, 'status' => DriverStatus::Available],
            ['name' => 'Mona Driver', 'email' => 'mona@example.com', 'vehicle' => 'Hyundai Elantra', 'plate' => 'CAI-1002', 'meters' => 1800, 'status' => DriverStatus::Available],
            ['name' => 'Youssef Driver', 'email' => 'youssef@example.com', 'vehicle' => 'Kia Cerato', 'plate' => 'CAI-1003', 'meters' => 4200, 'status' => DriverStatus::Available],
            ['name' => 'Salma Driver', 'email' => 'salma@example.com', 'vehicle' => 'Nissan Sunny', 'plate' => 'CAI-1004', 'meters' => 900, 'status' => DriverStatus::Offline],
        ];

        foreach ($drivers as $driver) {
            $user = User::query()->updateOrCreate(['email' => $driver['email']], [
                'name' => $driver['name'],
                'phone' => '+2010000000'.substr((string) crc32($driver['email']), -2),
                'password' => 'password',
                'role' => UserRole::Driver,
            ]);

            /** @var DriverProfile $profile */
            $profile = DriverProfile::query()->updateOrCreate(['user_id' => $user->id], [
                'vehicle_model' => $driver['vehicle'],
                'vehicle_plate' => $driver['plate'],
                'status' => $driver['status'],
                'rating' => 4.85,
            ]);

            DriverLocation::query()->updateOrCreate(['driver_profile_id' => $profile->id], [
                'latitude' => $cairo->center_latitude + ($driver['meters'] / 111320),
                'longitude' => $cairo->center_longitude,
                'recorded_at' => now(),
            ]);
        }

        $this->command?->info('Seeded 2 zones, 1 rider (rider@example.com) and 4 drivers. Password: password');
    }
}
