<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\CancelTripRequest;
use App\Http\Resources\TripResource;
use App\Models\Trip;
use App\Models\User;
use App\Services\Trips\TripService;
use Illuminate\Http\JsonResponse;

final class CancelTripController extends Controller
{
    public function __invoke(CancelTripRequest $request, Trip $trip, TripService $trips): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $cancelled = $trips->cancel($trip, $actor, $request->string('reason')->toString() ?: null);

        return response()->json(['data' => new TripResource($cancelled)]);
    }
}
