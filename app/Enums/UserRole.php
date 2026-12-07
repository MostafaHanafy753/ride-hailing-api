<?php

declare(strict_types=1);

namespace App\Enums;

enum UserRole: string
{
    case Rider = 'rider';
    case Driver = 'driver';

    public function isDriver(): bool
    {
        return $this === self::Driver;
    }

    public function isRider(): bool
    {
        return $this === self::Rider;
    }
}
