<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin User
 */
final class UserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'phone' => $this->phone,
            'role' => $this->role->value,
            'driver_profile' => $this->whenLoaded('driverProfile', fn () => [
                'id' => $this->driverProfile->id,
                'vehicle_model' => $this->driverProfile->vehicle_model,
                'vehicle_plate' => $this->driverProfile->vehicle_plate,
                'status' => $this->driverProfile->status->value,
                'rating' => $this->driverProfile->rating,
                'completed_trips' => $this->driverProfile->completed_trips,
            ]),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
