<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\LoyaltyCard;

/**
 * One card for everything, for staff: every program of the guest (each as a {@see LoyaltyCardResource}) and the
 * money on the card. Null when the restaurant has it off.
 */
final class OneCardResource
{
    /**
     * @param  array<string, mixed>|null  $view  {@see \App\Services\Loyalty\OneCardService::staffView()}
     * @return array<string, mixed>|null
     */
    public static function view(?array $view): ?array
    {
        if ($view === null) {
            return null;
        }
        /** @var iterable<LoyaltyCard> $cards */
        $cards = $view['cards'];
        $list = [];
        foreach ($cards as $card) {
            $list[] = LoyaltyCardResource::make($card)->resolve();
        }

        return ['cards' => $list, 'money' => $view['money']];
    }
}
