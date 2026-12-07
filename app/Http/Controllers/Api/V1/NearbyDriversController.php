<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\NearbyDriversRequest;
use App\Http\Resources\DriverResource;
use App\Services\Matching\DriverMatchingService;
use App\Support\Coordinates;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final class NearbyDriversController extends Controller
{
    public function __invoke(NearbyDriversRequest $request, DriverMatchingService $matching): AnonymousResourceCollection
    {
        $drivers = $matching->nearby(
            new Coordinates($request->float('latitude'), $request->float('longitude')),
            $request->integer('radius_meters', (int) config('ride.matching.default_radius_meters')),
            $request->integer('per_page', (int) config('ride.matching.default_per_page')),
        );

        return DriverResource::collection($drivers);
    }
}
