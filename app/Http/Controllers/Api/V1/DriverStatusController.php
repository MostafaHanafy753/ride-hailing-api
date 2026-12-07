<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Enums\DriverStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateDriverStatusRequest;
use App\Models\User;
use App\Services\Drivers\DriverPresenceService;
use Illuminate\Http\JsonResponse;

final class DriverStatusController extends Controller
{
    public function __invoke(UpdateDriverStatusRequest $request, DriverPresenceService $presence): JsonResponse
    {
        /** @var User $driver */
        $driver = $request->user();

        $profile = $presence->setStatus($driver, DriverStatus::from($request->string('status')->toString()));

        return response()->json([
            'data' => [
                'driver_profile_id' => $profile->id,
                'status' => $profile->status->value,
            ],
        ]);
    }
}
