<?php

declare(strict_types=1);

namespace App\Enums;

/** Stamp card (one stamp per visit, a reward when it is full) or points card (points per amount spent). */
enum LoyaltyProgramType: string
{
    case Stamps = 'stamps';
    case Points = 'points';
}
