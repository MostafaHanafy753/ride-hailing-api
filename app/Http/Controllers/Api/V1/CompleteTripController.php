<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\TripResource;
use App\Models\Trip;
use App\Models\User;
use App\Services\Trips\TripService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class CompleteTripController extends Controller
{
    public function __invoke(Request $request, Trip $trip, TripService $trips): JsonResponse
    {
        /** @var User $driver */
        $driver = $request->user();

        return response()->json(['data' => new TripResource($trips->complete($trip, $driver))]);
    }
}
