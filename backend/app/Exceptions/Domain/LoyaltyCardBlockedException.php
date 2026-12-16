<?php

declare(strict_types=1);

namespace App\Exceptions\Domain;

final class LoyaltyCardBlockedException extends DomainException
{
    public function errorCode(): string
    {
        return 'LOYALTY_CARD_BLOCKED';
    }

    public function status(): int
    {
        return 422;
    }

    protected function defaultMessage(): string
    {
        return 'This loyalty card is blocked.';
    }
}
