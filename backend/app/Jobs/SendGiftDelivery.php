<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Services\Vouchers\GiftDeliveryService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Sends one gift e-mail. The gift link stays encrypted in the database; the job carries only the delivery's id. */
final class SendGiftDelivery implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [30, 120, 600, 1800];

    public int $uniqueFor = 43200;

    public function __construct(public readonly string $deliveryId)
    {
        $this->onQueue('notifications');
        $this->afterCommit();
    }

    public function uniqueId(): string
    {
        return $this->deliveryId;
    }

    public function handle(GiftDeliveryService $deliveries): void
    {
        $deliveries->send($this->deliveryId);
    }
}
