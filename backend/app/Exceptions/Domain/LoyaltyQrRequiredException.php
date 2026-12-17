<?php

declare(strict_types=1);

namespace App\Exceptions\Domain;

/** A reward is only redeemed with the card's QR, never with the printed card number (decision 2026-12-17). */
final class LoyaltyQrRequiredException extends DomainException
{
    public function errorCode(): string
    {
        return 'LOYALTY_QR_REQUIRED';
    }

    public function status(): int
    {
        return 422;
    }

    protected function defaultMessage(): string
    {
        return 'Rewards are redeemed only by scanning the QR on the guest\'s card, not with the card number.';
    }
}
