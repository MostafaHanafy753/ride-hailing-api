<?php

declare(strict_types=1);

namespace App\Enums;

enum TripStatus: string
{
    case Requested = 'requested';
    case Accepted = 'accepted';
    case Started = 'started';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    /**
     * The lifecycle is deliberately a closed graph: a trip can only move along
     * these edges, which keeps invalid transitions out of the service layer.
     *
     * @return array<int, self>
     */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Requested => [self::Accepted, self::Cancelled],
            self::Accepted => [self::Started, self::Cancelled],
            self::Started => [self::Completed, self::Cancelled],
            self::Completed, self::Cancelled => [],
        };
    }

    public function canTransitionTo(self $next): bool
    {
        return in_array($next, $this->allowedTransitions(), true);
    }

    public function isOpen(): bool
    {
        return in_array($this, [self::Requested, self::Accepted, self::Started], true);
    }
}
