<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Events\VoucherIssued;
use App\Events\VoucherRedeemed;
use App\Events\VoucherRefunded;
use App\Events\VoucherReloaded;
use App\Services\Wallet\WalletUpdates;

/**
 * One card for everything: a voucher carried by a guest's Wallet card changed its balance, so the card shows the new
 * money. Vouchers on paper or on an NFC card are not on any Wallet card: nothing happens for them.
 */
final class RefreshWalletCardsOnVoucherChange
{
    public function handleIssued(VoucherIssued $event): void
    {
        WalletUpdates::voucherChanged($event->voucher);
    }

    public function handleRedeemed(VoucherRedeemed $event): void
    {
        WalletUpdates::voucherChanged($event->voucher);
    }

    public function handleReloaded(VoucherReloaded $event): void
    {
        WalletUpdates::voucherChanged($event->voucher);
    }

    public function handleRefunded(VoucherRefunded $event): void
    {
        WalletUpdates::voucherChanged($event->voucher);
    }
}
