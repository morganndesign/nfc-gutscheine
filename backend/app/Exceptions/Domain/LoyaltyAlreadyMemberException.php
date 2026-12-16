<?php

declare(strict_types=1);

namespace App\Exceptions\Domain;

final class LoyaltyAlreadyMemberException extends DomainException
{
    public function errorCode(): string
    {
        return 'LOYALTY_ALREADY_MEMBER';
    }

    public function status(): int
    {
        return 409;
    }

    protected function defaultMessage(): string
    {
        return 'This guest already has a card in this program.';
    }
}
