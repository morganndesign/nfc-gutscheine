<?php

declare(strict_types=1);

namespace App\Services\Presentments;

use App\Enums\LoyaltyCardStatus;
use App\Enums\MediumStatus;
use App\Enums\MediumType;
use App\Enums\PresentmentMethod;
use App\Enums\PresentmentPurpose;
use App\Models\LoyaltyCard;
use App\Models\Medium;
use App\Models\Restaurant;
use App\Services\Loyalty\LoyaltyQr;
use App\Services\Loyalty\OneCard;
use SensitiveParameter;

/**
 * One card for everything (decision 2026-12-18): the QR of the guest's loyalty card pays with a voucher the card
 * carries. A1 bearer proof, like a printed QR. The credential is the scanned card QR and the voucher it pays with,
 * "GCPL1.…|<voucher id>": the card may carry several vouchers and the till takes them one after the other.
 */
final class WalletQrVerifier implements PresentmentVerifier
{
    public function method(): PresentmentMethod
    {
        return PresentmentMethod::WalletQr;
    }

    public function supports(PresentmentPurpose $purpose): bool
    {
        return $purpose === PresentmentPurpose::Spend;
    }

    public function resolve(#[SensitiveParameter] string $credential, Restaurant $restaurant): ?Medium
    {
        $parts = explode('|', trim($credential), 2);
        if (count($parts) !== 2 || preg_match('/^[0-9a-f-]{36}$/', $parts[1]) !== 1) {
            return null;
        }
        $hash = LoyaltyQr::hashOf($parts[0]);
        if ($hash === null || ! OneCard::enabled($restaurant)) {
            return null;
        }
        /** @var LoyaltyCard|null $card */
        $card = LoyaltyCard::query()->withoutGlobalScopes()
            ->where('restaurant_id', $restaurant->getKey())
            ->where('qr_hash', $hash)
            ->first();
        if ($card === null || $card->status !== LoyaltyCardStatus::Active) {
            return null;
        }

        /** @var Medium|null */
        return Medium::query()
            ->forRestaurant($restaurant)
            ->where('type', MediumType::Wallet->value)
            ->where('status', MediumStatus::Active->value)
            ->where('voucher_id', $parts[1])
            ->whereIn('loyalty_card_id', OneCard::siblingIds($card))
            ->first();
    }
}
