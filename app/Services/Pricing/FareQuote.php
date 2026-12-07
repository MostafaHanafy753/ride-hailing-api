<?php

declare(strict_types=1);

namespace App\Services\Pricing;

/**
 * The result of pricing a trip. Immutable on purpose: a quote is a fact the
 * trip stores, not something that can drift while the request is in flight.
 */
final readonly class FareQuote
{
    /**
     * @param  array<string, int>  $breakdown
     */
    public function __construct(
        public int $zoneId,
        public int $distanceMeters,
        public int $durationMinutes,
        public int $fareMinor,
        public string $currency,
        public array $breakdown,
    ) {}
}
