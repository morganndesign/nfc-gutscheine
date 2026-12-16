<?php

declare(strict_types=1);

namespace App\Exceptions\Domain;

final class LoyaltyBalanceInsufficientException extends DomainException
{
    public function errorCode(): string
    {
        return 'LOYALTY_BALANCE_INSUFFICIENT';
    }

    public function status(): int
    {
        return 422;
    }

    protected function defaultMessage(): string
    {
        return 'The card does not have enough stamps or points for this reward.';
    }
}
