<?php

declare(strict_types=1);

namespace App\Services\Wallet;

use App\Jobs\PushAppleWalletUpdate;
use App\Jobs\UpdateGoogleWalletObjects;
use App\Models\LoyaltyCard;
use App\Models\WalletRegistration;
use Illuminate\Support\Carbon;

/**
 * Keeps passes in Apple and Google Wallet current: a card whose balance, visits or status changed, or a program
 * whose name, colour, rule or rewards changed, is sent to the phones holding it once the transaction has committed.
 * Apple: a push makes the iPhone fetch the new pass. Google: we write the new object, Google updates the phone.
 */
final class WalletUpdates
{
    public static function cardChanged(LoyaltyCard $card): void
    {
        if (app(AppleWalletCredentials::class)->configured()) {
            PushAppleWalletUpdate::dispatch([(string) $card->getKey()])->afterCommit();
        }
        if ($card->google_wallet_at !== null && app(GoogleWalletCredentials::class)->configured()) {
            UpdateGoogleWalletObjects::dispatch([(string) $card->getKey()])->afterCommit();
        }
    }

    /**
     * Cards that got a new message from the restaurant (a bulk update: their updated_at is already new). Apple shows
     * it through the pass field's changeMessage, Google through a message with a notification.
     *
     * @param  list<string>  $cardIds
     */
    public static function messageSent(array $cardIds): void
    {
        if ($cardIds === []) {
            return;
        }
        if (app(AppleWalletCredentials::class)->configured()) {
            foreach (array_chunk($cardIds, 200) as $chunk) {
                PushAppleWalletUpdate::dispatch($chunk)->afterCommit();
            }
        }
        if (app(GoogleWalletCredentials::class)->configured()) {
            /** @var list<string> $google */
            $google = LoyaltyCard::query()->withoutGlobalScopes()->whereIn('id', $cardIds)->whereNotNull('google_wallet_at')
                ->pluck('id')->map(static fn (mixed $id): string => (string) $id)->values()->all();
            foreach (array_chunk($google, 200) as $chunk) {
                UpdateGoogleWalletObjects::dispatch($chunk, null, true)->afterCommit();
            }
        }
    }

    public static function programChanged(string $programId): void
    {
        if (app(AppleWalletCredentials::class)->configured()) {
            self::apple($programId);
        }
        if (app(GoogleWalletCredentials::class)->configured()) {
            /** @var list<string> $cards */
            $cards = LoyaltyCard::query()->withoutGlobalScopes()->where('program_id', $programId)->whereNotNull('google_wallet_at')
                ->pluck('id')->map(static fn (mixed $id): string => (string) $id)->values()->all();
            // Nobody holds it in Google Wallet yet: the class goes along with the first save link. Otherwise the
            // first job also writes the program's class (name, colour, logo).
            foreach (array_chunk($cards, 200) as $i => $chunk) {
                UpdateGoogleWalletObjects::dispatch($chunk, $i === 0 ? $programId : null)->afterCommit();
            }
        }
    }

    private static function apple(string $programId): void
    {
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
