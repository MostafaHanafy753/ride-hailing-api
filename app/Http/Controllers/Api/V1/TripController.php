<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\UnauthorizedTripActionException;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreTripRequest;
use App\Http\Resources\TripResource;
use App\Models\Trip;
use App\Models\User;
use App\Services\Trips\TripService;
use App\Support\Coordinates;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final class TripController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        /** @var User $user */
        $user = $request->user();

        $trips = Trip::query()
            ->with('driver')
            ->when(
                $user->isDriver(),
                fn ($query) => $query->where('driver_id', $user->id),
                fn ($query) => $query->where('rider_id', $user->id),
            )
            ->latest('id')
            ->paginate(perPage: 15);

        return TripResource::collection($trips);
    }

    public function store(StoreTripRequest $request, TripService $trips): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        if (! $user->isRider()) {
            throw UnauthorizedTripActionException::notARider();
        }

        $trip = $trips->request(
            $user,
            new Coordinates($request->float('pickup_latitude'), $request->float('pickup_longitude')),
            new Coordinates($request->float('dropoff_latitude'), $request->float('dropoff_longitude')),
        );

        return response()->json(['data' => new TripResource($trip)], 201);
    }

    public function show(Request $request, Trip $trip): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        if ($trip->rider_id !== $user->id && $trip->driver_id !== $user->id) {
            throw UnauthorizedTripActionException::notTheRider();
        }

        return response()->json(['data' => new TripResource($trip->load('driver'))]);
    }
}
