<?php

declare(strict_types=1);

namespace App\Exceptions\Domain;

/** "I already have a card" on a gift link, but the address has no card at this restaurant: the guest joins instead. */
final class GiftNotAMemberException extends DomainException
{
    public function errorCode(): string
    {
        return 'GIFT_NOT_A_MEMBER';
    }

    public function status(): int
    {
        return 422;
    }

    protected function defaultMessage(): string
    {
        return 'There is no card with this e-mail address yet.';
    }
}
