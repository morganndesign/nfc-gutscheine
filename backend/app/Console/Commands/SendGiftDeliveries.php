<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Vouchers\GiftDeliveryService;
use Illuminate\Console\Command;

/**
 * Gifts for the recipient's e-mail whose day has come (decision 2026-12-20): queued every morning, and again later
 * in the day for any that failed to go out.
 */
final class SendGiftDeliveries extends Command
{
    protected $signature = 'gifts:send';

    protected $description = 'Queue the gift e-mails due today';

    public function handle(GiftDeliveryService $deliveries): int
    {
        $count = $deliveries->queueDue();
        $this->info("{$count} gift e-mails queued.");

        return self::SUCCESS;
    }
}
