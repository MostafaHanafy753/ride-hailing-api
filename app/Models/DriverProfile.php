<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\DriverStatus;
use Database\Factories\DriverProfileFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable(['user_id', 'vehicle_model', 'vehicle_plate', 'status', 'rating', 'completed_trips'])]
class DriverProfile extends Model
{
    /** @use HasFactory<DriverProfileFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => DriverStatus::class,
            'rating' => 'float',
            'completed_trips' => 'integer',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasOne<DriverLocation, $this> */
    public function location(): HasOne
    {
        return $this->hasOne(DriverLocation::class);
    }

    public function isAvailable(): bool
    {
        return $this->status->canAcceptTrips();
    }
}
