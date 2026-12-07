<?php

declare(strict_types=1);

namespace App\Exceptions;

use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Base class for errors the domain raises on purpose. Each one carries the HTTP
 * status and a stable machine-readable code so clients never parse messages.
 */
abstract class DomainException extends Exception
{
    public function __construct(
        string $message,
        public readonly int $status = 409,
        public readonly string $error = 'domain_error',
    ) {
        parent::__construct($message);
    }

    public function render(Request $request): JsonResponse
    {
        return response()->json([
            'message' => $this->getMessage(),
            'error' => $this->error,
        ], $this->status);
    }
}
