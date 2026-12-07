<?php

declare(strict_types=1);

namespace App\Exceptions;

final class InvalidWebhookSignatureException extends DomainException
{
    public static function missingHeaders(): self
    {
        return new self('The webhook is missing its signature headers.', 401, 'invalid_signature');
    }

    public static function mismatch(): self
    {
        return new self('The webhook signature does not match the payload.', 401, 'invalid_signature');
    }

    public static function staleTimestamp(int $tolerance): self
    {
        return new self(
            sprintf('The webhook timestamp is outside the %d second tolerance.', $tolerance),
            401,
            'stale_webhook',
        );
    }
}
