<?php

declare(strict_types=1);

namespace App\Services\Wallet;

use App\Jobs\PushAppleWalletUpdate;
use App\Models\LoyaltyCard;
use App\Models\WalletRegistration;
use Illuminate\Support\Carbon;

/**
 * Keeps passes in Apple Wallet current: a card whose balance, visits or status changed, or a program whose name,
 * colour, rule or rewards changed, is pushed to the iPhones holding it once the transaction has committed.
 */
final class WalletUpdates
{
    public static function cardChanged(LoyaltyCard $card): void
    {
        if (! app(AppleWalletCredentials::class)->configured()) {
            return;
        }
        PushAppleWalletUpdate::dispatch([(string) $card->getKey()])->afterCommit();
    }

    /**
     * Cards whose pass changed through a bulk update (a message): their updated_at must already be new.
     *
     * @param  list<string>  $cardIds
     */
    public static function cardsChanged(array $cardIds): void
    {
        if ($cardIds === [] || ! app(AppleWalletCredentials::class)->configured()) {
            return;
        }
        foreach (array_chunk($cardIds, 200) as $chunk) {
            PushAppleWalletUpdate::dispatch($chunk)->afterCommit();
        }
    }

    public static function programChanged(string $programId): void
    {
        if (! app(AppleWalletCredentials::class)->configured()) {
            return;
        }
        /** @var list<string> $cards */
        $cards = WalletRegistration::query()
            ->whereIn('card_id', LoyaltyCard::query()->withoutGlobalScopes()->where('program_id', $programId)->select('id'))
            ->distinct()->pluck('card_id')->map(static fn (mixed $id): string => (string) $id)->values()->all();
        if ($cards === []) {
            return;
        }
        // Wallet asks "what changed since …" by the cards' updated_at.
        LoyaltyCard::query()->withoutGlobalScopes()->whereIn('id', $cards)->update(['updated_at' => Carbon::now()]);
        foreach (array_chunk($cards, 200) as $chunk) {
            PushAppleWalletUpdate::dispatch($chunk)->afterCommit();
        }
    }
}
