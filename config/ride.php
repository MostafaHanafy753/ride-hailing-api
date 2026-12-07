<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Currency
    |--------------------------------------------------------------------------
    |
    | Every monetary value in the API is stored and returned as an integer in
    | the currency's minor unit (cents/fils). Floats never touch money.
    |
    */

    'currency' => env('RIDE_CURRENCY', 'USD'),

    /*
    |--------------------------------------------------------------------------
    | Platform commission
    |--------------------------------------------------------------------------
    |
    | Basis points taken from the final fare. 2000 = 20%.
    |
    */

    'commission_bp' => (int) env('RIDE_COMMISSION_BP', 2000),

    /*
    |--------------------------------------------------------------------------
    | Driver matching
    |--------------------------------------------------------------------------
    */

    'matching' => [
        'default_radius_meters' => (int) env('RIDE_DEFAULT_RADIUS_METERS', 5000),
        'max_radius_meters' => (int) env('RIDE_MAX_RADIUS_METERS', 20000),
        'default_per_page' => 15,
        'max_per_page' => 50,
    ],

    /*
    |--------------------------------------------------------------------------
    | Pricing
    |--------------------------------------------------------------------------
    |
    | A quote is a function of distance, an assumed average speed (to estimate
    | duration) and the zone tariff. It is deterministic: the same inputs
    | always produce the same quote, which is what makes it testable.
    |
    */

    'pricing' => [
        'average_speed_kmh' => (float) env('RIDE_AVERAGE_SPEED_KMH', 28.0),
        'minimum_fare_minor' => (int) env('RIDE_MINIMUM_FARE_MINOR', 500),
    ],

    /*
    |--------------------------------------------------------------------------
    | Payment webhooks
    |--------------------------------------------------------------------------
    |
    | The provider signs each webhook body with HMAC-SHA256 over
    | "{timestamp}.{body}". Requests outside the tolerance window are rejected
    | so a captured payload cannot be replayed forever.
    |
    */

    'payments' => [
        'webhook_secret' => env('RIDE_PAYMENT_WEBHOOK_SECRET', ''),
        'tolerance_seconds' => (int) env('RIDE_PAYMENT_WEBHOOK_TOLERANCE', 300),
    ],

];
