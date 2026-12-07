<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateDriverLocationRequest;
use App\Models\User;
use App\Services\Drivers\DriverPresenceService;
use App\Support\Coordinates;
use Illuminate\Http\JsonResponse;

final class DriverLocationController extends Controller
{
    public function __invoke(UpdateDriverLocationRequest $request, DriverPresenceService $presence): JsonResponse
    {
        /** @var User $driver */
        $driver = $request->user();

        $location = $presence->report(
            $driver,
            new Coordinates($request->float('latitude'), $request->float('longitude')),
        );

        return response()->json([
            'data' => [
                'latitude' => $location->latitude,
                'longitude' => $location->longitude,
                'recorded_at' => $location->recorded_at?->toIso8601String(),
            ],
        ]);
    }
}
