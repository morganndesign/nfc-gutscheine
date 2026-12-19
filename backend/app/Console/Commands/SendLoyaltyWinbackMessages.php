<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Loyalty\LoyaltyMessageService;
use Illuminate\Console\Command;

final class SendLoyaltyWinbackMessages extends Command
{
    protected $signature = 'loyalty:winback-messages';

    protected $description = 'Put the program\'s "we miss you" message on the Wallet pass of every member who has not been in for a while (once per absence).';

    public function handle(LoyaltyMessageService $messages): int
    {
        $count = $messages->sendWinbackMessages();
        $this->info("Sent {$count} we-miss-you message(s).");

        return self::SUCCESS;
    }
}
