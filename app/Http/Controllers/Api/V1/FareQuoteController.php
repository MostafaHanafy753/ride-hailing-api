<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\FareQuoteRequest;
use App\Http\Resources\FareQuoteResource;
use App\Services\Trips\TripService;
use App\Support\Coordinates;
use Illuminate\Http\JsonResponse;

final class FareQuoteController extends Controller
{
    public function __invoke(FareQuoteRequest $request, TripService $trips): JsonResponse
    {
        $quote = $trips->quote(
            new Coordinates($request->float('pickup_latitude'), $request->float('pickup_longitude')),
            new Coordinates($request->float('dropoff_latitude'), $request->float('dropoff_longitude')),
        );

        return response()->json(['data' => new FareQuoteResource($quote)]);
    }
}
