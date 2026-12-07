<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\PaymentWebhookRequest;
use App\Services\Payments\PaymentWebhookService;
use Illuminate\Http\JsonResponse;

final class PaymentWebhookController extends Controller
{
    public function __invoke(PaymentWebhookRequest $request, PaymentWebhookService $payments): JsonResponse
    {
        /** @var array<string, mixed> $payload */
        $payload = $request->validated();

        $event = $payments->handle('acme_pay', $payload);

        return response()->json([
            'data' => [
                'event_id' => $event->event_id,
                'type' => $event->type,
                'status' => $event->status,
                'trip_id' => $event->trip_id,
                'processed_at' => $event->processed_at?->toIso8601String(),
            ],
        ], 202);
    }
}
