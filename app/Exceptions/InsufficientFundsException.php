<?php

declare(strict_types=1);

namespace App\Exceptions;

final class InsufficientFundsException extends DomainException
{
    public static function forAmount(int $amountMinor, int $balanceMinor): self
    {
        return new self(
            sprintf('Insufficient wallet balance: tried to debit %d, balance is %d.', $amountMinor, $balanceMinor),
            422,
            'insufficient_funds',
        );
    }
}
