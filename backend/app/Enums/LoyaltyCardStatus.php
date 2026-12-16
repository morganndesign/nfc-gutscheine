<?php

declare(strict_types=1);

namespace App\Enums;

enum LoyaltyCardStatus: string
{
    case Active = 'active';
    case Blocked = 'blocked';
}
