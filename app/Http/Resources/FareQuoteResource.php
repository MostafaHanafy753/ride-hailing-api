<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Services\Pricing\FareQuote;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin FareQuote
 */
final class FareQuoteResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var FareQuote $quote */
        $quote = $this->resource;

        return [
            'zone_id' => $quote->zoneId,
            'distance_meters' => $quote->distanceMeters,
            'estimated_duration_minutes' => $quote->durationMinutes,
            'fare_minor' => $quote->fareMinor,
            'currency' => $quote->currency,
            'breakdown' => $quote->breakdown,
        ];
    }
}
