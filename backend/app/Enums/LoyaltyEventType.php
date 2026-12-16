<?php

declare(strict_types=1);

namespace App\Enums;

/** One entry of a loyalty card's history (append-only). Amounts are stamps or points, signed. */
enum LoyaltyEventType: string
{
    /** The program's welcome bonus when the card is created. */
    case Welcome = 'welcome';
    /** Stamps or points for a visit (the guest's card was scanned). */
    case Earn = 'earn';
    /** A reward was given; its cost is taken off the card. */
    case Redeem = 'redeem';
    /** A manual correction by a manager, with a reason. */
    case Adjust = 'adjust';
}
