<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\TripStatus;
use App\Support\Coordinates;
use Database\Factories\TripFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'rider_id', 'driver_id', 'zone_id', 'status',
    'pickup_latitude', 'pickup_longitude', 'dropoff_latitude', 'dropoff_longitude',
    'distance_meters', 'estimated_duration_minutes',
    'quoted_fare_minor', 'fare_minor', 'commission_minor', 'driver_earnings_minor', 'currency',
    'requested_at', 'accepted_at', 'started_at', 'completed_at', 'cancelled_at', 'paid_at',
    'cancellation_reason',
])]
class Trip extends Model
{
    /** @use HasFactory<TripFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => TripStatus::class,
            'pickup_latitude' => 'float',
            'pickup_longitude' => 'float',
            'dropoff_latitude' => 'float',
            'dropoff_longitude' => 'float',
            'distance_meters' => 'integer',
            'estimated_duration_minutes' => 'integer',
            'quoted_fare_minor' => 'integer',
            'fare_minor' => 'integer',
            'commission_minor' => 'integer',
            'driver_earnings_minor' => 'integer',
            'requested_at' => 'datetime',
            'accepted_at' => 'datetime',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'paid_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function rider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'rider_id');
    }

    /** @return BelongsTo<User, $this> */
    public function driver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'driver_id');
    }

    /** @return BelongsTo<Zone, $this> */
    public function zone(): BelongsTo
    {
        return $this->belongsTo(Zone::class);
    }

    public function pickup(): Coordinates
    {
        return new Coordinates($this->pickup_latitude, $this->pickup_longitude);
    }

    public function dropoff(): Coordinates
    {
        return new Coordinates($this->dropoff_latitude, $this->dropoff_longitude);
    }

    public function isPaid(): bool
    {
        return $this->paid_at !== null;
    }
}
