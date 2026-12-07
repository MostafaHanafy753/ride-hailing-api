<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Exceptions\InvalidWebhookSignatureException;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Authenticates a payment provider webhook.
 *
 * The provider sends X-Payment-Timestamp and X-Payment-Signature, where the
 * signature is hex(HMAC-SHA256(timestamp + "." + rawBody, secret)). Hashing the
 * timestamp together with the body stops a captured payload being replayed
 * later, and the tolerance window bounds how far the clock may drift.
 */
final class VerifyPaymentSignature
{
    public function handle(Request $request, Closure $next): Response
    {
        $secret = (string) config('ride.payments.webhook_secret');
        $timestamp = $request->header('X-Payment-Timestamp');
        $signature = $request->header('X-Payment-Signature');

        if ($secret === '' || ! is_string($timestamp) || ! is_string($signature)) {
            throw InvalidWebhookSignatureException::missingHeaders();
        }

        $tolerance = (int) config('ride.payments.tolerance_seconds');
        if ($tolerance > 0 && abs(now()->getTimestamp() - (int) $timestamp) > $tolerance) {
            throw InvalidWebhookSignatureException::staleTimestamp($tolerance);
        }

        $expected = hash_hmac('sha256', $timestamp.'.'.$request->getContent(), $secret);
        if (! hash_equals($expected, $signature)) {
            throw InvalidWebhookSignatureException::mismatch();
        }

        return $next($request);
    }
}
