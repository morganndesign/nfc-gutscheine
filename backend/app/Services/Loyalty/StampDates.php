<?php

declare(strict_types=1);

namespace App\Services\Loyalty;

use App\Enums\LoyaltyEventType;
use App\Models\LoyaltyCard;
use App\Models\LoyaltyEvent;
use Illuminate\Support\Carbon;

/**
 * The day each stamp now on a card was given (idea from the person, 2026-12-20: a date under every stamp). A reward
 * takes the oldest stamps off the card, so the stamps on it are the newest ones given: walking the history from the
 * newest entry, every stamp that was added counts until the card's balance is reached.
 */
final class StampDates
{
    /** History entries read at most; a card with more only shows dates for the newest stamps. */
    private const MAX_EVENTS = 300;

    /**
     * Oldest first, one date per stamp, in the restaurant's time zone: the $count oldest stamps on the card, the ones
     * the next reward takes (a card can hold more stamps than one card row shows).
     *
     * @return list<Carbon>
     */
    public static function for(LoyaltyCard $card, int $count, string $timezone = 'Europe/Vienna'): array
    {
        $count = max(0, min($count, $card->balance));
        $balance = min($card->balance, 1000);
        if ($count === 0) {
            return [];
        }
        $events = LoyaltyEvent::query()->withoutGlobalScopes()
            ->where('card_id', $card->getKey())
            ->where('amount', '>', 0)
            ->whereIn('type', [LoyaltyEventType::Welcome->value, LoyaltyEventType::Earn->value, LoyaltyEventType::Adjust->value])
            ->orderByDesc('created_at')->orderByDesc('chain_seq')
            ->limit(self::MAX_EVENTS)
            ->get(['amount', 'created_at']);

        $dates = [];
        foreach ($events as $event) {
            /** @var LoyaltyEvent $event */
            $day = $event->created_at->copy()->setTimezone($timezone);
            for ($i = 0; $i < $event->amount && count($dates) < $balance; $i++) {
                $dates[] = $day;
            }
            if (count($dates) >= $balance) {
                break;
            }
        }

        return array_slice(array_reverse($dates), 0, $count);
    }

    /**
     * The dates as short labels for the stamp row ("12.12."), oldest first.
     *
     * @return list<string>
     */
    public static function labels(LoyaltyCard $card, int $count, string $timezone = 'Europe/Vienna'): array
    {
        return array_map(static fn (Carbon $d): string => $d->format('j.n.'), self::for($card, $count, $timezone));
    }
}
