<?php

declare(strict_types=1);

namespace App\Exceptions\Domain;

final class LoyaltyCardNotRecognizedException extends DomainException
{
    public function errorCode(): string
    {
        return 'LOYALTY_CARD_NOT_RECOGNIZED';
    }

    public function status(): int
    {
        return 422;
    }

    protected function defaultMessage(): string
    {
        return 'The scanned code is not a loyalty card of this restaurant.';
    }
}
