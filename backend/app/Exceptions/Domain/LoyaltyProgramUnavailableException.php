<?php

declare(strict_types=1);

namespace App\Exceptions\Domain;

final class LoyaltyProgramUnavailableException extends DomainException
{
    public function errorCode(): string
    {
        return 'LOYALTY_PROGRAM_UNAVAILABLE';
    }

    public function status(): int
    {
        return 422;
    }

    protected function defaultMessage(): string
    {
        return 'This loyalty program is not open.';
    }
}
