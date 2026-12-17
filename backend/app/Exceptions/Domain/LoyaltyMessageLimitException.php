<?php

declare(strict_types=1);

namespace App\Exceptions\Domain;

/** A program sends at most a few messages a day: guests who get too many delete the pass. */
final class LoyaltyMessageLimitException extends DomainException
{
    public function errorCode(): string
    {
        return 'LOYALTY_MESSAGE_LIMIT';
    }

    public function status(): int
    {
        return 429;
    }

    protected function defaultMessage(): string
    {
        return 'This program has already sent the most messages allowed today. Please try again tomorrow.';
    }
}
