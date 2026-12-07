<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Trip;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Trip
 */
final class TripResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'status' => $this->status->value,
            'zone_id' => $this->zone_id,
            'rider_id' => $this->rider_id,
            'driver_id' => $this->driver_id,
            'driver' => $this->whenLoaded('driver', fn () => $this->driver === null ? null : new UserResource($this->driver)),
            'pickup' => [
                'latitude' => $this->pickup_latitude,
                'longitude' => $this->pickup_longitude,
            ],
            'dropoff' => [
                'latitude' => $this->dropoff_latitude,
                'longitude' => $this->dropoff_longitude,
            ],
            'distance_meters' => $this->distance_meters,
            'estimated_duration_minutes' => $this->estimated_duration_minutes,
            'fare' => [
                'quoted_minor' => $this->quoted_fare_minor,
                'final_minor' => $this->fare_minor,
                'commission_minor' => $this->commission_minor,
                'driver_earnings_minor' => $this->driver_earnings_minor,
                'currency' => $this->currency,
            ],
            'timeline' => [
                'requested_at' => $this->requested_at?->toIso8601String(),
                'accepted_at' => $this->accepted_at?->toIso8601String(),
                'started_at' => $this->started_at?->toIso8601String(),
                'completed_at' => $this->completed_at?->toIso8601String(),
                'cancelled_at' => $this->cancelled_at?->toIso8601String(),
                'paid_at' => $this->paid_at?->toIso8601String(),
            ],
            'cancellation_reason' => $this->cancellation_reason,
        ];
    }
}
